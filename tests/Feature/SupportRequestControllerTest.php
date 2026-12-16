<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SupportRequestControllerTest extends TestCase
{
    use RefreshDatabase;

    private const TICKETS_URL = 'https://odoo.example.com/json/2/helpdesk.ticket/create';

    private const TICKET_HISTORY_URL = 'https://odoo.example.com/json/2/helpdesk.ticket/search_read';

    private const TICKET_SEARCH_URL = 'https://odoo.example.com/json/2/helpdesk.ticket/search';

    private const TICKET_WRITE_URL = 'https://odoo.example.com/json/2/helpdesk.ticket/write';

    private const STAGE_SEARCH_URL = 'https://odoo.example.com/json/2/helpdesk.stage/search';

    private const PORTAL_URL = 'https://odoo.example.com/json/2/helpdesk.ticket/get_portal_url';

    private const ATTACHMENTS_URL = 'https://odoo.example.com/json/2/ir.attachment/create';

    private const TEAMS_URL = 'https://odoo.example.com/json/2/helpdesk.team/search_read';

    private const PARTNERS_URL = 'https://odoo.example.com/json/2/res.partner/search_read';

    private const CREATE_PARTNER_URL = 'https://odoo.example.com/json/2/res.partner/create';

    private const VERIFIED_TEAM = [['id' => 7, 'name' => 'Groupe Socrate']];

    private const EXISTING_PARTNER = [['id' => 72, 'active' => true]];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.odoo_helpdesk.url' => 'https://odoo.example.com',
            'services.odoo_helpdesk.api_key' => 'odoo-test-key',
            'services.odoo_helpdesk.database' => 'socrate',
            'services.odoo_helpdesk.team_name' => 'Groupe Socrate',
            'services.odoo_helpdesk.team_id' => '7',
        ]);
        Http::preventStrayRequests();
    }

    public function test_a_guest_cannot_open_or_submit_a_support_request(): void
    {
        $this->get(route('support-request'))->assertRedirect(route('dashboard'));
        $this->get(route('support-request.history'))->assertRedirect(route('dashboard'));
        $this->post(route('support-request.portal', ['ticket' => 81]))->assertRedirect(route('dashboard'));
        $this->post(route('support-request.resolve', ['ticket' => 81]))->assertRedirect(route('dashboard'));
        $this->post(route('support-request.store'))->assertRedirect(route('dashboard'));
        Http::assertNothingSent();
    }

    public function test_article_support_sends_the_question_and_internal_link_and_returns_to_the_form(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::response([38]),
        ]);
        $article = Article::factory()->create(['shared' => true, 'title' => 'Arrivée & matériel']);
        $url = route('knowledge.show', $article);
        $action = route('support-request.store', ['article' => $article->id]);
        $this->actingAs(User::factory()->create())->get($url)->assertOk()
            ->assertSee('action="'.$action.'"', false)->assertSee('value="Arrivée &amp; matériel"', false)
            ->assertSeeText('Votre question')->assertSee('name="attachments[]"', false);
        Http::assertNothingSent();
        $payload = [
            'request_token' => session('article_support_tokens.'.$article->id),
            'subject' => $article->title,
            'description' => 'Quel délai pour un Mac ?',
        ];
        $this->post($action, $payload)->assertRedirect($url.'#article-support')->assertSessionHas('support_ticket_id', 38);
        $this->get($url)->assertOk()->assertSeeText('Votre question a été transmise au support.')->assertSeeText('Ticket Odoo n° 38.');
        $ticket = Http::recorded()[2][0]->data()['vals_list'][0];
        $this->assertSame($article->title, $ticket['name']);
        $this->assertSame($payload['description']."<br>\n<br>\nDocumentation : ".$url, $ticket['description']);
        $this->post($action, $payload)->assertSessionHasErrors('request_token');
        Http::assertSentCount(3);
    }

    public function test_article_support_preserves_input_on_validation_errors_and_rechecks_access_before_sending(): void
    {
        $article = Article::factory()->create(['shared' => true]);
        $url = route('knowledge.show', $article);
        $action = route('support-request.store', ['article' => $article->id]);
        $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertSee($action);
        $payload = ['request_token' => session('article_support_tokens.'.$article->id), 'subject' => 'Objet modifié'];
        $this->post($action, $payload)->assertRedirect($url.'#article-support')->assertSessionHasErrors('description');
        $this->withCookie(config('session.cookie'), session()->getId())->get($url)->assertOk()
            ->assertSee('value="Objet modifié"', false)->assertSeeText('Saisissez votre question.');
        $article->archived = true;
        $article->save();
        $this->post($action, $payload + ['description' => 'Besoin de précisions'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_the_request_creates_an_odoo_ticket_with_the_signed_in_identity_and_attaches_the_files(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::response([38]),
            self::ATTACHMENTS_URL => Http::response([90]),
        ]);

        $user = User::factory()->create(['name' => 'Camille Martin', 'email' => 'camille@example.com']);
        $payload = $this->requestPayload($user) + [
            'partner_email' => 'autre@example.com',
            'partner_name' => 'Autre personne',
            'partner_id' => 999,
            'team_id' => 999,
            'kanban_state' => 'normal',
            'attachments' => [UploadedFile::fake()->createWithContent('diagnostic.txt', 'Journal de connexion')],
        ];

        $this->post(route('support-request.store'), $payload)
            ->assertRedirect(route('support-request'))
            ->assertSessionHas('support_ticket_id', 38)
            ->assertSessionMissing('support_attachment_warning');

        $this->get(route('support-request'))->assertOk()->assertSeeText('Ticket Odoo n° 38.');
        $this->post(route('support-request.store'), $payload)->assertSessionHasErrors('request_token');

        Http::assertSentCount(4);
        $teamRequest = Http::recorded()[0][0];
        $this->assertSame(self::TEAMS_URL, $teamRequest->url());
        $this->assertSame([
            'domain' => [['name', '=', 'Groupe Socrate'], ['active', '=', true], ['id', '=', 7]],
            'fields' => ['id', 'name'],
            'limit' => 2,
        ], $teamRequest->data());

        $partnerRequest = Http::recorded()[1][0];
        $this->assertSame(self::PARTNERS_URL, $partnerRequest->url());
        $this->assertSame([['email_normalized', '=', 'camille@example.com']], $partnerRequest->data()['domain']);
        $this->assertSame(['active_test' => false], $partnerRequest->data()['context']);
        $this->assertSame(72, $user->refresh()->odoo_partner_id);

        $ticketRequest = Http::recorded()[2][0];
        $this->assertSame(self::TICKETS_URL, $ticketRequest->url());
        $this->assertTrue($ticketRequest->hasHeader('Authorization', 'Bearer odoo-test-key'));
        $this->assertTrue($ticketRequest->hasHeader('X-Odoo-Database', 'socrate'));
        $this->assertSame(['vals_list' => [[
            'name' => 'Messagerie indisponible',
            'description' => "Erreur &lt;503&gt;<br>\nLa messagerie ne s’ouvre plus.",
            'partner_id' => 72,
            'team_id' => 7,
            'kanban_state' => 'blocked',
        ]]], $ticketRequest->data());

        $attachmentRequest = Http::recorded()[3][0];
        $this->assertSame(self::ATTACHMENTS_URL, $attachmentRequest->url());
        $this->assertSame(['vals_list' => [[
            'name' => 'diagnostic.txt',
            'type' => 'binary',
            'datas' => base64_encode('Journal de connexion'),
            'res_model' => 'helpdesk.ticket',
            'res_id' => 38,
            'public' => false,
        ]]], $attachmentRequest->data());
    }

    public function test_a_request_without_attachments_does_not_call_attachment_creation(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::response([39]),
        ]);
        config(['services.odoo_helpdesk.database' => null]);

        $this->post(route('support-request.store'), $this->requestPayload(User::factory()->create()))
            ->assertSessionHas('support_ticket_id', 39);

        Http::assertSentCount(3);
        $this->assertFalse(Http::recorded()[2][0]->hasHeader('X-Odoo-Database'));
    }

    public function test_the_team_can_be_resolved_by_its_exact_name_when_no_id_is_configured(): void
    {
        config(['services.odoo_helpdesk.team_id' => null, 'services.odoo_helpdesk.team_name' => 'Groupe Socrate']);
        Http::fake([
            self::TEAMS_URL => Http::response([['id' => 28, 'name' => 'Groupe Socrate']]),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::response([41]),
        ]);

        $this->post(route('support-request.store'), $this->requestPayload(User::factory()->create()))
            ->assertSessionHas('support_ticket_id', 41);

        Http::assertSentCount(3);
        $this->assertSame(self::TEAMS_URL, Http::recorded()[0][0]->url());
        $this->assertSame([
            'domain' => [['name', '=', 'Groupe Socrate'], ['active', '=', true]],
            'fields' => ['id', 'name'],
            'limit' => 2,
        ], Http::recorded()[0][0]->data());
        $this->assertSame(28, Http::recorded()[2][0]->data()['vals_list'][0]['team_id']);
    }

    public function test_a_configured_team_id_that_does_not_match_the_team_name_does_not_create_a_ticket(): void
    {
        Http::fake([self::TEAMS_URL => Http::response([])]);

        $this->post(route('support-request.store'), $this->requestPayload(User::factory()->create()))
            ->assertSessionHasErrors('support')
            ->assertSessionMissing('support_ticket_id');

        Http::assertSentCount(1);
    }

    public function test_an_ambiguous_team_name_does_not_create_a_ticket(): void
    {
        config(['services.odoo_helpdesk.team_id' => null, 'services.odoo_helpdesk.team_name' => 'Groupe Socrate']);
        Http::fake([self::TEAMS_URL => Http::response([['id' => 28], ['id' => 29]])]);

        $this->post(route('support-request.store'), $this->requestPayload(User::factory()->create()))
            ->assertSessionHasErrors('support')
            ->assertSessionMissing('support_ticket_id');

        Http::assertSentCount(1);
    }

    public function test_an_attachment_failure_keeps_the_ticket_confirmation_and_displays_a_warning(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::response([40]),
            self::ATTACHMENTS_URL => Http::response(['message' => 'Access denied'], 403),
        ]);

        $this->post(route('support-request.store'), $this->requestPayload(User::factory()->create()) + [
            'attachments' => [UploadedFile::fake()->createWithContent('diagnostic.txt', 'Journal de connexion')],
        ])->assertSessionHas('support_ticket_id', 40)->assertSessionHas('support_attachment_warning');

        $this->get(route('support-request'))->assertOk()
            ->assertSeeText('Ticket Odoo n° 40.')
            ->assertSeeText('l’ajout des pièces jointes n’a pas pu être confirmé');
        Http::assertSentCount(4);
    }

    public function test_an_unconfirmed_ticket_does_not_send_attachments_or_display_success(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::failedConnection(),
        ]);

        $this->post(route('support-request.store'), $this->requestPayload(User::factory()->create()) + [
            'attachments' => [UploadedFile::fake()->createWithContent('diagnostic.txt', 'Journal de connexion')],
        ])->assertRedirect(route('support-request'))
            ->assertSessionHasErrors('support')
            ->assertSessionMissing('support_ticket_id')
            ->assertSessionHasInput('subject', 'Messagerie indisponible');
    }

    public function test_missing_fields_and_unsupported_attachments_are_rejected_before_contacting_odoo(): void
    {
        $user = User::factory()->create();
        $payload = array_replace($this->requestPayload($user), [
            'subject' => '',
            'description' => '',
            'attachments' => [UploadedFile::fake()->createWithContent('script.php', '<?php echo "test";')],
        ]);

        $this->from(route('support-request'))->followingRedirects()->post(route('support-request.store'), $payload)
            ->assertOk()
            ->assertSeeText('Renseignez l’objet de la demande.')
            ->assertSeeText('Décrivez votre problème.')
            ->assertSeeText('Le format d’une pièce jointe n’est pas pris en charge.');
        Http::assertNothingSent();
    }

    public function test_the_form_stays_accessible_when_odoo_is_not_configured(): void
    {
        config(['services.odoo_helpdesk.api_key' => null]);

        $payload = $this->requestPayload(User::factory()->create());
        $this->get(route('support-request'))->assertSeeText('L’envoi au support informatique est temporairement indisponible.');
        $this->post(route('support-request.store'), $payload)->assertSessionHasErrors('support');
        Http::assertNothingSent();
    }

    public function test_a_valid_stored_contact_is_used_directly_for_the_ticket(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TICKETS_URL => Http::response([42]),
        ]);
        $user = User::factory()->create(['email' => 'camille@example.com', 'odoo_partner_id' => 72]);

        $this->post(route('support-request.store'), $this->requestPayload($user))
            ->assertSessionHas('support_ticket_id', 42);

        Http::assertSentCount(3);
        $this->assertSame([
            ['email_normalized', '=', 'camille@example.com'],
            ['id', '=', 72],
            ['active', '=', true],
        ], Http::recorded()[1][0]->data()['domain']);
        $this->assertSame(72, Http::recorded()[2][0]->data()['vals_list'][0]['partner_id']);
    }

    public function test_a_missing_stored_contact_is_replaced_by_the_active_contact_for_the_sso_email(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::sequence()->push([])->push([
                ['id' => 73, 'active' => true],
                ['id' => 71, 'active' => false],
            ]),
            self::TICKETS_URL => Http::response([43]),
        ]);
        $user = User::factory()->create(['email' => 'camille@example.com', 'odoo_partner_id' => 71]);

        $this->post(route('support-request.store'), $this->requestPayload($user))
            ->assertSessionHas('support_ticket_id', 43);

        Http::assertSentCount(4);
        $this->assertSame([['email_normalized', '=', 'camille@example.com']], Http::recorded()[2][0]->data()['domain']);
        $this->assertSame(73, $user->refresh()->odoo_partner_id);
        $this->assertSame(73, Http::recorded()[3][0]->data()['vals_list'][0]['partner_id']);
    }

    public function test_a_partner_is_created_only_after_the_email_lookup_finds_no_contact(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response([]),
            self::CREATE_PARTNER_URL => Http::response([74]),
            self::TICKETS_URL => Http::response([44]),
        ]);
        $user = User::factory()->create(['name' => 'Camille Martin', 'email' => 'Camille@example.com']);

        $this->post(route('support-request.store'), $this->requestPayload($user))
            ->assertSessionHas('support_ticket_id', 44);

        Http::assertSentCount(4);
        $this->assertSame(self::PARTNERS_URL, Http::recorded()[1][0]->url());
        $this->assertSame(self::CREATE_PARTNER_URL, Http::recorded()[2][0]->url());
        $this->assertSame(['vals_list' => [[
            'name' => 'Camille Martin',
            'email' => 'camille@example.com',
            'type' => 'contact',
        ]]], Http::recorded()[2][0]->data());
        $this->assertSame(74, $user->refresh()->odoo_partner_id);
        $this->assertSame(74, Http::recorded()[3][0]->data()['vals_list'][0]['partner_id']);
    }

    public function test_multiple_active_contacts_stop_the_request_without_creating_a_contact_or_ticket(): void
    {
        Http::fake([
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::PARTNERS_URL => Http::response([
                ['id' => 72, 'active' => true],
                ['id' => 73, 'active' => true],
            ]),
        ]);
        $user = User::factory()->create();

        $this->post(route('support-request.store'), $this->requestPayload($user))
            ->assertSessionHasErrors([
                'support' => 'Plusieurs contacts Odoo correspondent à votre adresse SSO. Demandez au support de vérifier ces contacts.',
            ])
            ->assertSessionMissing('support_ticket_id');

        $this->assertNull($user->refresh()->odoo_partner_id);
        Http::assertSentCount(2);
    }

    public function test_history_shows_open_and_recently_closed_tickets_for_the_signed_in_contact_only(): void
    {
        $user = User::factory()->create(['email' => 'camille@example.com', 'odoo_partner_id' => 72]);
        $open = [
            'id' => 81,
            'ticket_ref' => '#6179',
            'name' => 'En cours de traitement',
            'stage_id' => [1, 'En cours'],
            'create_date' => '2026-12-14 08:15:00',
            'close_date' => false,
            'partner_id' => [72, 'Camille Martin'],
            'team_id' => [7, 'Groupe Socrate'],
        ];
        $closed = array_replace($open, [
            'id' => 76,
            'ticket_ref' => '6100',
            'name' => 'Incident résolu',
            'stage_id' => [5, 'Terminé'],
            'close_date' => '2026-12-13 09:00:00',
        ]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_HISTORY_URL => Http::sequence()
                ->push([$open])
                ->push([$closed])
                ->push([array_replace($open, ['stage_id' => [4, 'Attente']])])
                ->push([$closed]),
        ]);

        $this->actingAs($user)->get(route('support-request.history', ['partner_id' => 999, 'team_id' => 999]))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee(route('support-request.portal', ['ticket' => 81]))
            ->assertSee(route('support-request.portal', ['ticket' => 76]))
            ->assertSee(route('support-request.resolve', ['ticket' => 81]))
            ->assertDontSee(route('support-request.resolve', ['ticket' => 76]))
            ->assertSee('<button class="btn btn-sm btn-outline-success" type="button" disabled>', false)
            ->assertSee('scope="col"', false)
            ->assertSeeTextInOrder([
                'Référence', 'Objet', 'Statut', 'Date',
                '#6179', 'En cours de traitement', 'En cours', '14/12/2026 à 09:15',
                '#6100', 'Incident résolu', 'Terminé', '13/12/2026 à 10:00',
            ]);

        Http::assertSentCount(4);
        $openQuery = Http::recorded()[2][0]->data();
        $closedQuery = Http::recorded()[3][0]->data();
        $this->assertSame([['team_id', '=', 7], ['partner_id', '=', 72], ['stage_id.fold', '=', false]], $openQuery['domain']);
        $this->assertContains('stage_id', $openQuery['fields']);
        $this->assertSame('fr_FR', $openQuery['context']['lang']);
        $this->assertArrayNotHasKey('limit', $openQuery);
        $this->assertSame([['team_id', '=', 7], ['partner_id', '=', 72], ['stage_id.fold', '=', true]], $closedQuery['domain']);
        $this->assertSame('close_date desc nulls last, id desc', $closedQuery['order']);
        $this->assertSame(5, $closedQuery['limit']);

        $this->get(route('support-request.history'))
            ->assertOk()
            ->assertSeeTextInOrder(['#6179', 'En cours de traitement', 'Attente', '14/12/2026 à 09:15']);

        Http::assertSentCount(8);
    }

    public function test_viewing_history_for_a_user_without_a_contact_does_not_create_one(): void
    {
        Http::fake([self::PARTNERS_URL => Http::response([])]);

        $this->actingAs(User::factory()->create())->get(route('support-request.history'))
            ->assertOk()
            ->assertSeeText('Vous n’avez aucune demande d’assistance.');

        Http::assertSentCount(1);
    }

    public function test_opening_a_ticket_checks_ownership_and_redirects_to_the_odoo_portal(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        $path = '/my/ticket/81?access_token=example-odoo-token';
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::response([81]),
            self::PORTAL_URL => Http::response(json_encode($path)),
        ]);

        $this->actingAs($user)->post(route('support-request.portal', ['ticket' => 81]), ['partner_id' => 999, 'team_id' => 999])
            ->assertStatus(303)
            ->assertRedirect('https://odoo.example.com'.$path)
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        Http::assertSentCount(4);
        $this->assertSame([
            'domain' => [['id', '=', 81], ['team_id', '=', 7], ['partner_id', '=', 72]],
            'context' => ['active_test' => false],
        ], Http::recorded()[2][0]->data());
        $this->assertSame(['ids' => [81]], Http::recorded()[3][0]->data());
    }

    public function test_a_ticket_outside_the_signed_in_contacts_scope_has_no_portal_link(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::response([]),
        ]);

        $this->actingAs($user)->post(route('support-request.portal', ['ticket' => 81]))
            ->assertNotFound();

        Http::assertSentCount(3);
    }

    public function test_a_portal_url_outside_the_configured_odoo_host_is_rejected(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::response([81]),
            self::PORTAL_URL => Http::response(json_encode('https://other.example.com/my/ticket/81?access_token=example-token')),
        ]);

        $this->actingAs($user)->post(route('support-request.portal', ['ticket' => 81]))
            ->assertRedirect(route('support-request.history'))
            ->assertSessionHasErrors('support_portal');

        Http::assertSentCount(4);
    }

    public function test_resolving_an_open_ticket_moves_it_to_the_teams_closing_stage_once(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::sequence()->push([81])->push([])->push([81]),
            self::STAGE_SEARCH_URL => Http::response([15]),
            self::TICKET_WRITE_URL => Http::response('true'),
        ]);

        $route = route('support-request.resolve', ['ticket' => 81]);
        $this->actingAs($user)->post($route, ['partner_id' => 999, 'stage_id' => 999])
            ->assertStatus(303)
            ->assertRedirect(route('support-request.history'))
            ->assertSessionHas('support_resolved');

        Http::assertSentCount(5);
        $this->assertSame([
            'domain' => [['id', '=', 81], ['team_id', '=', 7], ['partner_id', '=', 72], ['stage_id.fold', '=', false]],
            'context' => ['active_test' => true],
        ], Http::recorded()[2][0]->data());
        $this->assertSame([
            'domain' => [['team_ids', 'in', [7]], ['fold', '=', true]],
            'order' => 'sequence asc, id asc',
            'limit' => 1,
        ], Http::recorded()[3][0]->data());
        $this->assertSame(['ids' => [81], 'vals' => ['stage_id' => 15]], Http::recorded()[4][0]->data());

        $this->post($route)->assertRedirect(route('support-request.history'))->assertSessionHas('support_resolved');

        Http::assertSentCount(9);
    }

    public function test_resolving_a_ticket_outside_the_signed_in_contacts_scope_returns_not_found(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::response([]),
        ]);

        $this->actingAs($user)->post(route('support-request.resolve', ['ticket' => 81]))
            ->assertNotFound();

        Http::assertSentCount(4);
    }

    public function test_resolving_a_ticket_without_a_configured_closing_stage_displays_an_error(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::response([81]),
            self::STAGE_SEARCH_URL => Http::response([]),
        ]);

        $this->actingAs($user)->post(route('support-request.resolve', ['ticket' => 81]))
            ->assertRedirect(route('support-request.history'))
            ->assertSessionHasErrors(['support_resolve' => 'Aucune étape de clôture n’est configurée pour cette équipe dans Odoo.'])
            ->assertSessionMissing('support_resolved');

        Http::assertSentCount(4);
    }

    public function test_an_unconfirmed_ticket_resolution_displays_an_error_without_confirming_success(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_SEARCH_URL => Http::response([81]),
            self::STAGE_SEARCH_URL => Http::response([15]),
            self::TICKET_WRITE_URL => Http::response('false'),
        ]);

        $this->actingAs($user)->post(route('support-request.resolve', ['ticket' => 81]))
            ->assertRedirect(route('support-request.history'))
            ->assertSessionHasErrors('support_resolve')
            ->assertSessionMissing('support_resolved');

        Http::assertSentCount(5);
    }

    public function test_an_unexpected_ticket_for_another_contact_is_not_displayed(): void
    {
        $user = User::factory()->create(['odoo_partner_id' => 72]);
        Http::fake([
            self::PARTNERS_URL => Http::response(self::EXISTING_PARTNER),
            self::TEAMS_URL => Http::response(self::VERIFIED_TEAM),
            self::TICKET_HISTORY_URL => Http::response([[
                'name' => 'Demande privée d’un autre collaborateur',
                'partner_id' => [999, 'Autre contact'],
                'team_id' => [7, 'Groupe Socrate'],
            ]]),
        ]);

        $this->actingAs($user)->get(route('support-request.history'))
            ->assertOk()
            ->assertSeeText('Vos demandes n’ont pas pu être chargées.')
            ->assertDontSeeText('Demande privée d’un autre collaborateur');
    }

    /** @return array{request_token: string, subject: string, description: string} */
    private function requestPayload(User $user): array
    {
        $token = $this->actingAs($user)->get(route('support-request'))->assertOk()->viewData('requestToken');

        return [
            'request_token' => $token,
            'subject' => 'Messagerie indisponible',
            'description' => "Erreur <503>\nLa messagerie ne s’ouvre plus.",
        ];
    }
}
