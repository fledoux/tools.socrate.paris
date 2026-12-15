<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\XeroxOrder;
use App\Models\XeroxProduct;
use Aws\Command;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\Ses\SesClient;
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

    public function test_a_guest_cannot_access_or_submit_the_form(): void
    {
        $this->get(route('xerox-order'))->assertRedirect(route('login'));
        $this->post(route('xerox-order.cart.add'))->assertRedirect(route('login'));
        $this->post(route('xerox-order.store'))->assertRedirect(route('login'));
    }

    public function test_checkout_sends_the_cart_once_and_copies_the_requester_and_owner(): void
    {
        $this->sesHandler->append(new Result(['MessageId' => 'message-xerox']));

        $user = User::factory()->create([
            'email' => 'commande@example.com',
            'first_name' => 'Frédéric',
            'last_name' => 'Ledoux',
        ]);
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
            ->assertSeeText('Toner noir')->assertDontSeeText('Gérer le catalogue')->viewData('orderToken');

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
        $token = $this->actingAs(User::factory()->create())->get(route('xerox-order'))->viewData('orderToken');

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
        $this->actingAs(User::factory()->create())->post(route('xerox-order.cart.add'), ['product_id' => $product->id]);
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
        $this->actingAs(User::factory()->create())->post(route('xerox-order.cart.add'), ['product_id' => $product->id]);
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
        $this->actingAs(User::factory()->create())->post(route('xerox-order.cart.add'), ['product_id' => $product->id]);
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
