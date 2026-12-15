<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GmailSignature;
use App\Services\GoogleWorkspaceClient;
use App\Services\GoogleWorkspaceDirectory;
use Google\Client;
use Google\Service\Directory;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class GmailSignatureTest extends TestCase
{
    use RefreshDatabase;

    private const PROFILE = [
        'template' => 'socrate',
        'first_name' => 'Jean',
        'last_name' => 'Dupont',
        'role' => 'Direction',
        'phone' => '+33 6 42 00 57 81',
        'address' => '52 rue Montmartre - 75002 Paris',
    ];

    public function test_preview_injects_and_escapes_the_collaborator_details(): void
    {
        $user = User::factory()->create(['email' => 'jean@example.com']);
        $response = $this->actingAs($user)->postJson(route('gmail-signatures.preview'), [
            'template' => 'socrate',
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'role' => '<Direction>',
            'email' => 'autre@example.com',
        ] + self::PROFILE);

        $response->assertOk()->assertJsonStructure(['html']);
        $this->assertStringContainsString('Jean Dupont', $response->json('html'));
        $this->assertStringContainsString('&lt;Direction&gt;', $response->json('html'));
        $this->assertStringContainsString($user->email, $response->json('html'));
        $this->assertStringNotContainsString('autre@example.com', $response->json('html'));
    }

    public function test_preview_rejects_views_outside_the_template_directory(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('gmail-signatures.preview'), ['template' => '../welcome'] + self::PROFILE)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('template');
    }

    public function test_guests_cannot_deploy_signatures(): void
    {
        $this->postJson(route('gmail-signatures.deploy'))->assertUnauthorized();
        $this->postJson(route('gmail-signatures.profile'))->assertUnauthorized();
    }

    public function test_google_redirect_uses_the_account_picker_without_a_conflicting_approval_prompt(): void
    {
        config([
            'services.google_workspace.domain' => 'example.com',
            'services.google_workspace.oauth_client_id' => 'test.apps.googleusercontent.com',
            'services.google_workspace.oauth_client_secret' => 'test-only',
        ]);

        $response = $this->get(route('google.redirect'))->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $parameters);

        $this->assertSame('select_account', $parameters['prompt']);
        $this->assertArrayNotHasKey('approval_prompt', $parameters);
        $response->assertSessionHas('google_login.state', $parameters['state']);
        $response->assertSessionHas('google_login.nonce', $parameters['nonce']);
    }

    public function test_google_callback_rejects_an_invalid_state(): void
    {
        $this->withSession(['google_login' => ['state' => 'expected', 'nonce' => 'nonce', 'expires' => time() + 60]])
            ->get(route('google.callback', ['state' => 'incorrect', 'code' => 'code']))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
    }

    public function test_profile_is_saved_without_changing_the_account_email(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('gmail-signatures.profile'), [
            'phone' => '0600000000',
        ] + self::PROFILE)->assertUnprocessable()->assertJsonValidationErrors('phone');

        foreach (['profile', 'preview', 'deploy'] as $action) {
            $this->postJson(route('gmail-signatures.'.$action))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(array_keys(self::PROFILE));
        }

        $this->actingAs($user)->postJson(route('gmail-signatures.profile'), [
            'email' => 'autre@example.com',
            'first_name' => 'Jean',
            'template' => 'socrate',
        ] + self::PROFILE)->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
            'first_name' => 'Jean',
            'signature_template' => 'socrate',
            'phone' => '+33 6 42 00 57 81',
        ]);
    }

    public function test_placeholder_phone_numbers_are_rejected_for_all_signature_actions(): void
    {
        $user = User::factory()->create(['phone' => self::PROFILE['phone']]);
        $this->actingAs($user);
        $this->mock(GmailSignature::class, fn (MockInterface $mock) => $mock->shouldNotReceive('deploy'));

        foreach (['+33 7 00 00 00 00', '+33 6 12 34 56 78', '+33 1 98 76 54 32'] as $phone) {
            foreach (['profile', 'preview', 'deploy'] as $action) {
                $this->postJson(route('gmail-signatures.'.$action), ['phone' => $phone] + self::PROFILE)
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors(['phone' => config('gmail-signatures.blocked_phone_message')]);
            }
        }

        $this->assertSame(self::PROFILE['phone'], $user->refresh()->phone);
    }

    public function test_a_well_formatted_number_with_an_invalid_french_prefix_is_rejected(): void
    {
        $user = User::factory()->create(['phone' => self::PROFILE['phone']]);

        $this->actingAs($user)->postJson(route('gmail-signatures.profile'), [
            'phone' => '+33 7 00 12 34 56',
        ] + self::PROFILE)->assertUnprocessable()->assertJsonValidationErrors([
            'phone' => 'Ce numéro ne correspond pas au plan de numérotation français.',
        ]);
        $this->assertSame(self::PROFILE['phone'], $user->refresh()->phone);

        $this->postJson(route('gmail-signatures.profile'), [
            'phone' => '+33 1 43 50 17 26',
        ] + self::PROFILE)->assertOk();
        $this->assertSame('+33 1 43 50 17 26', $user->refresh()->phone);
    }

    public function test_deployment_uses_the_connected_email_and_verifies_the_html_returned_by_gmail(): void
    {
        $email = 'jean@example.com';

        $this->mock(GoogleWorkspaceDirectory::class, fn (MockInterface $mock) => $mock->shouldReceive('update')->once()->andReturn(false));

        $this->mock(GmailSignature::class, function (MockInterface $mock) use ($email): void {
            $mock->shouldReceive('deploy')->once()
                ->with($email, Mockery::on(fn (string $html): bool => str_contains($html, $email)))
                ->andReturn('HTML Gmail');
            $mock->shouldReceive('verify')->once()->with($email, 'HTML Gmail')->andReturn(true);
        });

        $this->actingAs(User::factory()->create(['email' => $email]))
            ->postJson(route('gmail-signatures.deploy'), ['email' => 'autre@example.com'] + self::PROFILE)
            ->assertOk()
            ->assertJsonPath('verified', true);
    }

    public function test_deployment_updates_only_supplied_directory_fields_and_keeps_other_contact_entries(): void
    {
        $email = 'jean@example.com';
        $admin = 'admin@example.com';
        $history = [];
        $profile = [
            'id' => 'user-123',
            'primaryEmail' => $email,
            'name' => ['givenName' => 'Jean', 'familyName' => 'Dupont'],
            'phones' => [
                ['type' => 'home', 'value' => '0123456789'],
                ['type' => 'work_mobile', 'value' => '0600000000', 'primary' => true],
            ],
        ];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($profile, JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], '{}'),
        ]));
        $handler->push(Middleware::history($history));
        $client = new Client;
        $client->setHttpClient(new HttpClient(['handler' => $handler]));
        $client->setAccessToken(['access_token' => 'test-only', 'created' => time(), 'expires_in' => 3600]);
        config(['services.google_workspace.directory_admin' => $admin]);

        $this->mock(GoogleWorkspaceClient::class, function (MockInterface $mock) use ($email, $admin, $client): void {
            $mock->shouldReceive('validateTarget')->once()->with($email);
            $mock->shouldReceive('forSubject')->once()->with($admin, Directory::ADMIN_DIRECTORY_USER)->andReturn($client);
        });
        $this->mock(GmailSignature::class, function (MockInterface $mock) use ($email): void {
            $mock->shouldReceive('deploy')->once()->andReturn('HTML Gmail');
            $mock->shouldReceive('verify')->once()->with($email, 'HTML Gmail')->andReturn(true);
        });

        $this->actingAs(User::factory()->create(['email' => $email]))->postJson(route('gmail-signatures.deploy'), [
            'template' => 'socrate',
            'email' => $email,
            'first_name' => 'Jean-Pierre',
            'phone' => '+33 6 48 32 59 74',
        ] + self::PROFILE)->assertOk()->assertJsonPath('directory_updated', true);

        $this->assertCount(2, $history);
        $request = $history[1]['request'];
        $this->assertSame('PUT', $request->getMethod());
        $this->assertStringEndsWith('/users/user-123', $request->getUri()->getPath());
        $this->assertEquals([
            'name' => ['givenName' => 'Jean-Pierre', 'familyName' => 'Dupont'],
            'organizations' => [['type' => 'work', 'title' => 'Direction']],
            'addresses' => [['type' => 'work', 'formatted' => '52 rue Montmartre - 75002 Paris']],
            'phones' => [
                ['type' => 'home', 'value' => '0123456789'],
                ['type' => 'work_mobile', 'value' => '+33 6 48 32 59 74', 'primary' => true],
            ],
        ], json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }
}
