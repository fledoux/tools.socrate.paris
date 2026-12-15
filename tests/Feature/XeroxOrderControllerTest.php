<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use App\Models\XeroxOrder;
use App\Models\XeroxProduct;
use App\Services\XeroxSupplies;
use Aws\Command;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\Ses\SesClient;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class XeroxOrderControllerTest extends TestCase
{
    use RefreshDatabase;

    private MockHandler $sesHandler;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'xerox.orders_enabled' => true,
            'xerox.to' => 'commercial@example.com',
            'xerox.cc' => 'copie@example.com',
            'xerox.reply_to' => 'it@agencesocrate.com',
            'xerox.equipment_serial' => 'SERIE-TEST-123',
            'mail.from.address' => 'tools@socrate.paris',
            'mail.from.name' => 'Groupe Socrate',
        ]);

        $this->sesHandler = new MockHandler;
        $this->app->instance(SesClient::class, new SesClient([
            'version' => '2010-12-01',
            'region' => 'eu-west-3',
            'credentials' => false,
            'retries' => 0,
            'handler' => $this->sesHandler,
        ]));
    }

    public function test_each_request_reads_both_black_cartridges_separately(): void
    {
        $this->get(route('xerox-order.levels'))->assertRedirect(route('dashboard'));
        $this->app->instance(XeroxSupplies::class, new class extends XeroxSupplies
        {
            private int $remaining = 52;

            protected function readTable(): array
            {
                $this->remaining -= 2;

                return [
                    '6.1.1' => 'Noir', '6.1.2' => 'Noir', '6.1.3' => 'Cyan',
                    '8.1.1' => 200, '8.1.2' => 100, '8.1.3' => 100,
                    '9.1.2' => 80, '9.1.1' => $this->remaining, '9.1.3' => -2,
                    '6.1.4' => 'Jaune', '8.1.4' => '100', '9.1.4' => '0',
                    '6.1.5' => 'Magenta', '8.1.5' => 100, '9.1.5' => 'N/A',
                    '6.1.6' => 'Tambour', '8.1.6' => '100?', '9.1.6' => 50,
                ];
            }
        });

        $this->actingAs(User::factory()->create());
        $this->getJson(route('xerox-order.levels'))->assertOk()->assertExactJson([
            ['name' => 'Noir', 'index' => '1.1', 'percent' => 25],
            ['name' => 'Noir', 'index' => '1.2', 'percent' => 80],
            ['name' => 'Cyan', 'index' => '1.3', 'percent' => null],
            ['name' => 'Jaune', 'index' => '1.4', 'percent' => 0],
            ['name' => 'Magenta', 'index' => '1.5', 'percent' => null],
            ['name' => 'Tambour', 'index' => '1.6', 'percent' => null],
        ]);
        $this->getJson(route('xerox-order.levels'))->assertJsonPath('0.percent', 24);
    }

    public function test_a_temporary_snmp_failure_is_retried_before_returning_levels(): void
    {
        $this->app->instance(XeroxSupplies::class, new class extends XeroxSupplies
        {
            private int $attempts = 0;

            protected function walk(string $oid): array
            {
                if (++$this->attempts === 1) {
                    throw new \ErrorException('Connection failed');
                }

                return ['6.1.1' => 'Cyan', '8.1.1' => 100, '9.1.1' => 30];
            }
        });

        $this->actingAs(User::factory()->create());
        $this->getJson(route('xerox-order.levels'))->assertOk()->assertJsonPath('0.percent', 30);
    }

    public function test_supply_levels_remain_available_when_the_alert_connection_fails(): void
    {
        $this->app->instance(XeroxSupplies::class, new class extends XeroxSupplies
        {
            public bool $attemptedAlerts = false;

            protected function walk(string $oid): array
            {
                if ($oid === '.1.3.6.1.2.1.43.18.1.1') {
                    $this->attemptedAlerts = true;

                    throw new \ErrorException('SNMP::walk(): Could not open snmp connection');
                }

                return [
                    '6.1.1' => 'Cyan Toner Cartridge', '8.1.1' => 100, '9.1.1' => 10,
                    '6.1.2' => 'Waste Cartridge', '9.1.2' => -2,
                    '6.1.3' => 'Black Drum Cartridge', '8.1.3' => 100, '9.1.3' => 43,
                ];
            }
        });

        $this->actingAs(User::factory()->create());
        $this->getJson(route('xerox-order.levels'))->assertOk()
            ->assertJsonPath('0.percent', 10)
            ->assertJsonPath('1.wasteStatus', 'État non communiqué')
            ->assertJsonPath('2.percent', 43);
        $this->assertTrue($this->app->make(XeroxSupplies::class)->attemptedAlerts);
    }

    public function test_waste_toner_alerts_match_the_device_and_supply(): void
    {
        $this->app->instance(XeroxSupplies::class, new class extends XeroxSupplies
        {
            protected function readTable(): array
            {
                return [
                    '6.1.1' => 'Waste Cartridge', '9.1.1' => -2,
                    '6.1.2' => 'Waste Cartridge', '9.1.2' => -3,
                    '6.1.3' => 'Waste Cartridge', '9.1.3' => 0,
                    '6.1.4' => 'Waste Cartridge', '9.1.4' => -3,
                    '6.1.5' => 'Collecteur', '5.1.5' => 4,
                ] + $this->supplyAlerts([
                    '4.2.1' => 11, '5.2.1' => 1, '7.2.1' => 15,
                    '4.1.2' => 8, '5.1.2' => 1, '7.1.2' => 15,
                    '4.1.3' => 11, '5.1.3' => 4, '7.1.3' => 14,
                    '4.1.4' => 11, '5.1.4' => 5, '7.1.4' => 15,
                ]);
            }
        });

        $this->actingAs(User::factory()->create());
        $this->getJson(route('xerox-order.levels'))->assertOk()
            ->assertJsonPath('0.wasteStatus', 'État non communiqué')
            ->assertJsonPath('1.wasteStatus', 'Capacité disponible')
            ->assertJsonPath('2.wasteStatus', 'Plein')
            ->assertJsonPath('3.wasteStatus', 'Presque plein')
            ->assertJsonPath('4.wasteStatus', 'Plein');
    }

    public function test_disabled_ordering_blocks_even_administrators_without_hiding_supply_levels_or_history(): void
    {
        config(['xerox.orders_enabled' => false, 'xerox.snmp_host' => 'printer.test', 'xerox.snmp_community' => 'test']);
        $this->actingAs($this->createAdministrator());
        $this->get(route('dashboard'))->assertOk()->assertSeeText('Consommables Xerox')->assertDontSeeText('Commander');
        $this->get(route('xerox-order.history'))->assertOk()->assertDontSeeText('Retour aux consommables');
        $this->get(route('xerox-catalog.index'))->assertOk()->assertDontSeeText('Voir le formulaire de commande');
        $this->get(route('knowledge.create'))->assertOk()->assertDontSeeText('Commander des consommables Xerox');
        $this->get(route('xerox-order'))->assertForbidden();
        $this->post(route('xerox-order.cart.add'))->assertForbidden();
        $this->post(route('xerox-order.cart.update'))->assertForbidden();
        $this->post(route('xerox-order.store'))->assertForbidden();
        $this->assertDatabaseCount('xerox_orders', 0);
    }

    public function test_a_guest_cannot_access_or_submit_the_form(): void
    {
        $this->get(route('xerox-order'))->assertRedirect(route('dashboard'));
        $this->post(route('xerox-order.cart.add'))->assertRedirect(route('dashboard'));
        $this->post(route('xerox-order.store'))->assertRedirect(route('dashboard'));
    }

    public function test_regular_users_cannot_open_the_order_form_change_the_cart_or_submit_an_order(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('dashboard'))->assertOk()->assertDontSeeText('Commander');
        $this->get(route('xerox-order.history'))->assertOk()->assertDontSeeText('Retour aux consommables');
        $this->get(route('xerox-order'))->assertForbidden();
        $this->post(route('xerox-order.cart.add'))->assertForbidden();
        $this->post(route('xerox-order.cart.update'))->assertForbidden();
        $this->post(route('xerox-order.store'))->assertForbidden();
    }

    public function test_order_actions_require_admin_rights_even_without_route_authorization(): void
    {
        $product = XeroxProduct::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->withoutMiddleware(Authorize::class);

        $this->get(route('xerox-order'))->assertForbidden()->assertSessionMissing('xerox_order_token');
        $this->post(route('xerox-order.cart.add'), ['product_id' => $product->id])
            ->assertForbidden()->assertSessionMissing('xerox_cart');

        $cart = [$product->id => 1];
        $this->withSession(['xerox_cart' => $cart, 'xerox_order_token' => 'previous-token']);
        $this->post(route('xerox-order.cart.update'), ['remove' => $product->id])
            ->assertForbidden()->assertSessionHas('xerox_cart', $cart);
        $this->post(route('xerox-order.store'), ['order_token' => 'previous-token', 'quantities' => $cart])
            ->assertForbidden();
        $this->assertDatabaseCount('xerox_orders', 0);
    }

    private function createAdministrator(): User
    {
        $user = User::factory()->create();
        $user->groups()->attach(Group::query()->where('slug', Group::ADMIN)->firstOrFail());

        return $user;
    }

    public function test_checkout_sends_the_cart_once_and_copies_the_requester_and_owner(): void
    {
        $this->sesHandler->append(new Result(['MessageId' => 'message-xerox']));

        $user = User::factory()->create([
            'email' => 'commande@example.com',
            'first_name' => 'Frédéric',
            'last_name' => 'Ledoux',
        ]);
        $user->groups()->attach(Group::query()->where('slug', Group::ADMIN)->firstOrFail());
        $black = XeroxProduct::factory()->create(['reference' => 'REF-A', 'name' => 'Toner noir']);
        $cyan = XeroxProduct::factory()->create(['reference' => 'REF-B', 'name' => 'Toner cyan']);
        $yellow = XeroxProduct::factory()->create(['reference' => 'REF-C', 'name' => 'Toner jaune']);
        $this->actingAs($user);
        $this->get(route('xerox-order'))->assertOk()
            ->assertSee('name="product_id"', false)
            ->assertSeeText('REF-A — Toner noir');
        $this->post(route('xerox-order.cart.add'), ['product_id' => $black->id])->assertRedirect(route('xerox-order'));
        $this->post(route('xerox-order.cart.add'), ['product_id' => $cyan->id])->assertSessionHas('xerox_cart', [$black->id => 1, $cyan->id => 1]);
        $this->post(route('xerox-order.cart.add'), ['product_id' => $cyan->id])->assertSessionHas('xerox_cart', [$black->id => 1, $cyan->id => 2]);
        $this->post(route('xerox-order.cart.add'), ['product_id' => $yellow->id]);
        $this->post(route('xerox-order.cart.update'), ['remove' => $yellow->id])
            ->assertSessionHas('xerox_cart', [$black->id => 1, $cyan->id => 2]);

        $token = $this->get(route('xerox-order'))->assertOk()
            ->assertSeeText('Toner noir')->assertSeeText('Gérer le catalogue')->viewData('orderToken');

        $payload = ['order_token' => $token, 'quantities' => [$black->id => '1', $cyan->id => '3'], 'email' => 'usurpe@example.com'];

        $this->post(route('xerox-order.store'), $payload)
            ->assertRedirect(route('xerox-order'))
            ->assertSessionHas('status', 'Votre commande Xerox a été envoyée.')
            ->assertSessionMissing('xerox_cart');

        $this->from(route('xerox-order'))->post(route('xerox-order.store'), $payload)
            ->assertSessionHasErrors('order_token');

        $command = $this->sesHandler->getLastCommand();
        $this->assertSame('SendRawEmail', $command->getName());
        $this->assertSame('tools@socrate.paris', $command['Source']);
        $this->assertSame(['commercial@example.com', 'copie@example.com', 'commande@example.com'], $command['Destinations']);
        $request = $this->sesHandler->getLastRequest();
        $this->assertSame('email.eu-west-3.amazonaws.com', $request->getUri()->getHost());
        parse_str((string) $request->getBody(), $payload);
        $this->assertSame($command['RawMessage']['Data'], base64_decode($payload['RawMessage_Data'], true));

        [$headers, $body] = explode("\r\n\r\n", $command['RawMessage']['Data'], 2);
        $this->assertMatchesRegularExpression('~From: "?Groupe Socrate"? <tools@socrate\.paris>\r\n~', $headers);
        $this->assertStringContainsString("Reply-To: it@agencesocrate.com\r\n", $headers);
        $this->assertStringContainsString("To: commercial@example.com\r\n", $headers);
        $this->assertStringContainsString("Cc: copie@example.com, commande@example.com\r\n", $headers);
        $this->assertStringContainsString('content-type: text/html; charset=utf-8', strtolower($headers));
        $body = quoted_printable_decode($body);
        $this->assertStringContainsString('Informations sur la commande', $body);
        $this->assertStringContainsString('Numéro de série de l’équipement</strong> SERIE-TEST-123', $body);
        $this->assertMatchesRegularExpression('~>Quantité</th>\s*<th[^>]+>Produit</th>\s*<th[^>]+>Référence</th>~', $body);
        $this->assertMatchesRegularExpression('~<strong>1</strong></td>\s*<td[^>]+>Toner noir</td>\s*<td[^>]+>REF-A</td>~', $body);
        $this->assertMatchesRegularExpression('~<strong>3</strong></td>\s*<td[^>]+>Toner cyan</td>\s*<td[^>]+>REF-B</td>~', $body);
        $this->assertStringNotContainsString('REF-C', $body);
        $this->assertStringContainsString('Commande passée par Frédéric LEDOUX', $body);
        $this->assertStringNotContainsString('commande@example.com', $body);
        $this->assertMatchesRegularExpression('~Groupe Socrate<br>\s*52 rue Montmartre<br>\s*75002 Paris<br>\s*France~', $body);
        $this->assertStringContainsString('délai de livraison prévisionnel.', $body);
        $this->assertStringContainsString('Cordialement,<br>Le service informatique<br>Groupe Socrate', $body);
        $this->assertStringNotContainsString('usurpe@example.com', $headers.$body);

        $order = XeroxOrder::query()->sole();
        $this->assertSame($user->id, $order->user_id);
        $this->assertSame($user->email, $order->requester_email);
        $this->assertNotNull($order->sent_at);
        $this->assertSame([
            ['reference' => 'REF-A', 'name' => 'Toner noir', 'quantity' => 1],
            ['reference' => 'REF-B', 'name' => 'Toner cyan', 'quantity' => 3],
        ], $order->lines);
        $black->delete();
        $this->get(route('xerox-order.history'))->assertSeeText('Toner noir')->assertSeeText('REF-A');
    }

    public function test_an_empty_order_or_invalid_quantity_or_reference_is_rejected(): void
    {
        $first = XeroxProduct::factory()->create();
        $second = XeroxProduct::factory()->create();
        $removed = XeroxProduct::factory()->create();
        $token = $this->actingAs($this->createAdministrator())->get(route('xerox-order'))->viewData('orderToken');

        $this->from(route('xerox-order'))->post(route('xerox-order.store'), [
            'order_token' => $token, 'quantities' => [$first->id => '1'],
        ])->assertSessionHasErrors(['quantities' => 'Votre panier est vide.']);

        $this->post(route('xerox-order.cart.add'), ['product_id' => $first->id]);
        $this->post(route('xerox-order.cart.add'), ['product_id' => $second->id]);

        $this->post(route('xerox-order.store'), [
            'order_token' => $token, 'quantities' => [$first->id => '-1', $second->id => '1.5'],
        ])->assertSessionHasErrors([
            'quantities.'.$first->id => 'La quantité doit être au moins égale à 1.',
            'quantities.'.$second->id => 'Saisissez des quantités entières.',
        ]);

        $this->post(route('xerox-order.store'), [
            'order_token' => $token, 'quantities' => [$first->id => '2', $removed->id => '2'],
        ])->assertSessionHasErrors(['quantities' => 'Votre panier a changé. Vérifiez les consommables avant de valider.']);

        $this->post(route('xerox-order.cart.update'), ['quantities' => [$first->id => '2', $second->id => '4']])
            ->assertSessionHas('xerox_cart', [$first->id => 2, $second->id => 4]);
        $second->delete();
        $this->post(route('xerox-order.store'), [
            'order_token' => $token, 'quantities' => [$first->id => '2', $second->id => '4'],
        ])->assertSessionHasErrors(['quantities' => 'Un consommable n’est plus disponible. Vérifiez votre panier avant de valider.']);
        $this->get(route('xerox-order'))->assertSessionHas('xerox_cart', [$first->id => 2]);

        $this->post(route('xerox-order.cart.add'), ['product_id' => $second->id])
            ->assertSessionHasErrors(['product_id' => 'Ce consommable n’est plus disponible.'])
            ->assertSessionHas('xerox_cart', [$first->id => 2]);

        $this->assertNull($this->sesHandler->getLastCommand());
    }

    public function test_the_order_cannot_be_submitted_without_a_copy_address(): void
    {
        config(['xerox.cc' => null]);

        $product = XeroxProduct::factory()->create();
        $this->actingAs($this->createAdministrator())->post(route('xerox-order.cart.add'), ['product_id' => $product->id]);
        $token = $this->get(route('xerox-order'))
            ->assertSeeText('L’envoi sera disponible après la configuration des destinataires.')
            ->viewData('orderToken');

        $this->post(route('xerox-order.store'), [
            'order_token' => $token, 'quantities' => [$product->id => '1'],
        ])->assertSessionHasErrors('order');

        $this->assertNull($this->sesHandler->getLastCommand());
    }

    #[DataProvider('sesRejections')]
    public function test_a_ses_rejection_keeps_the_cart_and_order_token(string $awsMessage, string $displayedMessage): void
    {
        $this->sesHandler->append(new AwsException('Email rejected', new Command('SendRawEmail'), [
            'code' => 'MessageRejected',
            'message' => $awsMessage,
        ]));
        $product = XeroxProduct::factory()->create();
        $this->actingAs($this->createAdministrator())->post(route('xerox-order.cart.add'), ['product_id' => $product->id]);
        $token = $this->get(route('xerox-order'))->viewData('orderToken');

        $this->from(route('xerox-order'))->post(route('xerox-order.store'), [
            'order_token' => $token, 'quantities' => [$product->id => '2'],
        ])->assertRedirect(route('xerox-order'))
            ->assertSessionHasErrors(['order' => $displayedMessage])
            ->assertSessionHas('xerox_cart', [$product->id => 2])
            ->assertSessionHas('xerox_order_token', $token)
            ->assertSessionMissing('status');

        $this->assertDatabaseEmpty('xerox_orders');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sesRejections(): array
    {
        return [
            'unverified address' => [
                'Email address is not verified. The following identities failed the check: destinataire@example.com',
                'Amazon SES a refusé la commande car une adresse doit être vérifiée. Votre panier a été conservé.',
            ],
            'other rejection' => [
                'Email rejected',
                'Amazon SES a refusé votre commande. Votre panier a été conservé.',
            ],
        ];
    }

    public function test_an_uncertain_ses_response_is_recorded_without_resending_the_same_order(): void
    {
        $this->sesHandler->append(new AwsException('Connection interrupted', new Command('SendRawEmail'), [
            'connection_error' => true,
        ]));
        $product = XeroxProduct::factory()->create();
        $this->actingAs($this->createAdministrator())->post(route('xerox-order.cart.add'), ['product_id' => $product->id]);
        $token = $this->get(route('xerox-order'))->viewData('orderToken');
        $orderData = ['order_token' => $token, 'quantities' => [$product->id => '1']];

        $this->from(route('xerox-order'))->post(route('xerox-order.store'), $orderData)
            ->assertSessionHasErrors(['order' => 'L’envoi de la commande Xerox n’a pas pu être confirmé.']);
        $this->assertNull(XeroxOrder::query()->sole()->sent_at);

        $this->post(route('xerox-order.store'), $orderData)
            ->assertSessionHasErrors(['order' => 'L’envoi de cette commande est à confirmer. Vérifiez l’historique avant de repasser commande.']);
        $this->get(route('xerox-order.history'))->assertSeeText('Envoi à confirmer');
    }
}
