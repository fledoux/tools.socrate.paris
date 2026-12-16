<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApplicationControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->groups()->attach(Group::where('slug', Group::ADMIN)->firstOrFail());

        return $user;
    }

    private function fields(): array
    {
        return ['name' => 'Mon outil', 'description' => 'Une description', 'url' => 'https://example.org', 'category_id' => DB::table('application_categories')->value('id')];
    }

    public function test_the_catalog_requires_login_and_private_links_are_only_available_to_the_owner(): void
    {
        $this->get(route('applications.index'))->assertRedirect(route('dashboard'));
        $owner = User::factory()->create();
        $this->actingAs($owner)->get(route('applications.index'))->assertOk()->assertSeeText('Vault52')->assertDontSeeText('Furious');
        $this->get(route('applications.admin.index'))->assertForbidden();
        $this->get(route('applications.create'))->assertOk();
        $this->post(route('applications.store'), $this->fields() + ['visibility' => 'group', 'status' => 'pending'])->assertSessionHasNoErrors();
        $app = Application::where('name', 'Mon outil')->firstOrFail();
        $this->assertSame('personal', $app->visibility);
        $this->get(route('applications.index'))->assertSeeText('Mon outil');
        $this->get(route('applications.edit', $app))->assertOk();
        $this->actingAs($this->admin())->get(route('applications.index'))->assertDontSeeText('Mon outil');
        $this->get(route('applications.admin.index'))->assertOk()->assertDontSeeText('Mon outil')->assertSeeText('Furious');
        $this->get(route('applications.edit', $app))->assertForbidden();
        $this->delete(route('applications.destroy', $app))->assertForbidden();
        $this->post(route('applications.favorite', $app))->assertForbidden();
        $this->actingAs($owner)->put(route('applications.update', $app), ['name' => 'Renommée'] + $this->fields())->assertSessionHasNoErrors();
        $this->assertSame('Renommée', $app->refresh()->name);
        $this->delete(route('applications.destroy', $app))->assertRedirect();
        $this->assertModelMissing($app);
    }

    public function test_google_search_opens_in_a_new_tab_separately_from_catalog_filters(): void
    {
        $this->actingAs(User::factory()->create())->get(route('applications.index'))->assertOk()
            ->assertSeeInOrder([
                'action="https://www.google.com/search"', 'method="get"', 'target="_blank"',
                'type="search" name="q"', 'type="submit"', '</form>', 'id="filters"', 'id="search"',
            ], false);
        $this->get(route('dashboard'))->assertDontSee('https://www.google.com/search');
    }

    public function test_agency_and_group_permissions_are_cumulative_even_for_favorites(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $this->actingAs($admin)->post(route('applications.admin.directory', 'agencies'), ['name' => 'Paris', 'members' => [$user->id]])->assertSessionHasNoErrors();
        $id = DB::table('agencies')->value('id');
        $this->get(route('applications.admin.index'))->assertOk()->assertSee('value="Paris"', false);
        $this->get(route('applications.admin.create'))->assertOk();
        $group = Group::factory()->create();
        $this->post(route('applications.admin.store'), $this->fields() + ['active' => 1, 'position' => 1, 'visibility' => 'agency', 'agencies' => [$id], 'groups' => [$group->id], 'status' => 'published'])->assertSessionHasNoErrors();
        $app = Application::where('name', 'Mon outil')->firstOrFail();
        $this->actingAs($user)->get(route('applications.index'))->assertDontSeeText('Mon outil');
        $user->groups()->attach($group);
        $this->get(route('applications.index'))->assertSeeText('Mon outil');
        $this->post(route('applications.favorite', $app))->assertRedirect();
        $this->put(route('applications.update', $app), $this->fields())->assertForbidden();
        $this->delete(route('applications.destroy', $app))->assertForbidden();
        $this->actingAs($admin)->post(route('applications.admin.directory', ['agencies', $id]), ['name' => 'Paris'])->assertSessionHasNoErrors();
        $this->actingAs($user)->get(route('applications.index'))->assertDontSeeText('Mon outil');
        $this->post(route('applications.favorite', $app))->assertForbidden();
        $this->postJson(route('applications.order'), ['ids' => [$app->id]])->assertUnprocessable();
    }

    public function test_proposals_are_independent_and_decisions_are_reported_to_the_author(): void
    {
        $owner = User::factory()->create();
        $app = Application::factory()->create(['user_id' => $owner->id]);
        $admin = $this->admin();
        $this->actingAs($owner)->post(route('applications.propose', $app), ['target' => 987])->assertSessionHasErrors('target');
        foreach (['rejected', 'published'] as $status) {
            $this->actingAs($owner)->post(route('applications.propose', $app), ['target' => 'group'])->assertRedirect();
            $copy = Application::where('status', 'pending')->firstOrFail();
            $this->actingAs($admin)->get(route('applications.index'))->assertDontSeeText($app->name);
            $this->get(route('applications.edit', $copy))->assertOk();
            $this->put(route('applications.update', $copy), $this->fields() + ['active' => 1, 'position' => 0, 'visibility' => 'group', 'status' => $status, 'reason' => 'Déjà disponible'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('application_audits', ['target_id' => $copy->id, 'action' => 'update.'.$status.'.active']);
            $this->actingAs($owner)->get(route('applications.index'))->assertSeeText('Déjà disponible')->assertSeeText(Application::STATES[$status]);
            $this->assertSame('personal', $app->refresh()->visibility);
        }
        $this->actingAs(User::factory()->create())->get(route('applications.index'))->assertSeeText('Mon outil')->assertDontSeeText('Déjà disponible');
    }

    public function test_favorite_order_is_personal_and_requires_the_complete_set(): void
    {
        $ids = Application::where('status', 'published')->limit(2)->pluck('id')->all();
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach ($ids as $id) {
            $this->post(route('applications.favorite', $id))->assertRedirect();
        }
        $this->postJson(route('applications.order'), ['ids' => [$ids[0]]])->assertUnprocessable();
        $this->postJson(route('applications.order'), ['ids' => array_reverse($ids)])->assertNoContent();
        $this->get(route('applications.index'))->assertOk()->assertViewHas('favorites', fn ($favorites): bool => $favorites->values()->all() === array_reverse($ids));
        $this->actingAs(User::factory()->create())->postJson(route('applications.order'), ['ids' => $ids])->assertUnprocessable();
        $this->actingAs($user)->post(route('applications.favorite', $ids[0]))->assertRedirect();
        $this->assertDatabaseCount('application_favorites', 1);
    }

    public function test_unsafe_urls_and_misleading_uploads_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('applications.store'), ['url' => 'javascript:alert(1)', 'documentation' => 'https://user:pass@example.org', 'logo' => UploadedFile::fake()->createWithContent('fake.png', '<script>')] + $this->fields())->assertSessionHasErrors(['url', 'documentation', 'logo']);
        $this->assertDatabaseMissing('applications', ['name' => 'Mon outil']);
    }

    public function test_agency_proposals_require_review_and_a_reason_for_refusal(): void
    {
        $owner = User::factory()->create();
        $app = Application::factory()->create(['user_id' => $owner->id]);
        $agency = DB::table('agencies')->insertGetId(['name' => 'Agence A']);
        DB::table('agency_user')->insert(['agency_id' => $agency, 'user_id' => $owner->id]);
        $this->actingAs($owner)->post(route('applications.propose', $app), ['target' => (string) $agency])->assertSessionHasNoErrors();
        $copy = Application::where('status', 'pending')->firstOrFail();
        $this->assertDatabaseHas('agency_application', ['application_id' => $copy->id, 'agency_id' => $agency]);
        $this->actingAs($this->admin())->put(route('applications.update', $copy), $this->fields() + ['visibility' => 'agency', 'position' => 1, 'status' => 'rejected'])->assertSessionHasErrors(['reason', 'agencies']);
        $this->assertSame('pending', $copy->refresh()->status);
        $this->assertDatabaseCount('application_decisions', 0);
    }

    public function test_administrators_can_publish_disable_archive_and_remove_a_draft(): void
    {
        $this->actingAs($this->admin());
        $draft = Application::where('name', 'Furious')->firstOrFail();
        $fields = ['name' => 'Furious', 'visibility' => 'group', 'position' => 42] + $this->fields();
        $this->put(route('applications.update', $draft), ['url' => null, 'status' => 'published'] + $fields)->assertSessionHasErrors('url');
        $this->put(route('applications.update', $draft), ['active' => 1, 'status' => 'published'] + $fields)->assertSessionHasNoErrors();
        $this->get(route('applications.index'))->assertSeeText('Furious');
        $this->assertSame(42, $draft->refresh()->position);
        $this->put(route('applications.update', $draft), ['status' => 'published'] + $fields)->assertSessionHasNoErrors();
        $this->get(route('applications.index'))->assertDontSeeText('Furious');
        $this->put(route('applications.update', $draft), ['active' => 1, 'status' => 'archived'] + $fields)->assertSessionHasNoErrors();
        $this->get(route('applications.index'))->assertDontSeeText('Furious');
        $this->delete(route('applications.destroy', $draft))->assertRedirect();
        $this->assertModelMissing($draft);
    }

    public function test_search_and_navigation_is_available_in_application_forms_and_filters(): void
    {
        $this->actingAs($this->admin());
        foreach (['applications.create', 'applications.admin.create', 'applications.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('>Recherche et navigation</option>', false);
        }
    }

    public function test_only_unused_categories_can_be_removed(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('applications.admin.directory', 'application_categories'), ['name' => 'Formation'])->assertSessionHasNoErrors();
        $id = DB::table('application_categories')->where('name', 'Formation')->value('id');
        $route = route('applications.admin.directory', ['application_categories', $id]);
        $this->post($route, ['name' => 'Tutoriels'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('application_categories', ['name' => 'Tutoriels']);
        $this->post($route, ['delete' => 1])->assertRedirect();
        $this->assertDatabaseMissing('application_categories', ['id' => $id]);
        $used = Application::firstOrFail()->category_id;
        $this->post(route('applications.admin.directory', ['application_categories', $used]), ['delete' => 1])->assertSessionHasErrors('name');
        $this->assertDatabaseHas('application_categories', ['id' => $used]);
    }

    public function test_initial_shortcuts_use_distinct_local_icons_unless_overridden(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get(route('applications.index'))->assertOk()->assertDontSee('google.com/s2/favicons');
        foreach (['gmail', 'drive', 'calendar', 'meet', 'docs', 'sheets', 'slides', 'vault52'] as $icon) {
            $path = "assets/img/applications/{$icon}.svg";
            $this->assertFileExists(public_path($path));
            $response->assertSee(asset($path), false);
        }

        $gmail = Application::where('name', 'Gmail')->firstOrFail();
        $gmail->logo = 'data:image/png;base64,custom';
        $this->assertSame($gmail->logo, $gmail->icon());
        $gmail->logo = null;
        $gmail->favicon = false;
        $this->assertSame(route('applications.icon', ['site' => 'https://mail.google.com']), $gmail->icon());
        $gmail->url = null;
        $this->assertNull($gmail->icon());
    }

    public function test_google_search_uses_the_site_icon_without_an_upload_or_opt_in(): void
    {
        $fields = ['name' => 'Recherche Google', 'url' => 'https://www.google.com/search?q=exemple#resultats'] + $this->fields();
        $this->actingAs(User::factory()->create())->post(route('applications.store'), $fields)->assertSessionHasNoErrors();
        $app = Application::where('name', 'Recherche Google')->firstOrFail();
        $icon = route('applications.icon', ['site' => 'https://www.google.com']);
        $this->assertSame($icon, $app->icon());
        $this->post(route('applications.favorite', $app))->assertRedirect();
        foreach (['applications.index', 'dashboard'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('src="'.$icon.'"', false);
        }

        $app->favicon = true;
        $this->assertSame($icon, $app->icon());
    }

    public function test_removing_an_uploaded_logo_restores_the_site_icon(): void
    {
        $fields = ['url' => 'https://example.org:8443/app'] + $this->fields();
        $this->actingAs(User::factory()->create())->post(route('applications.store'), [
            'logo' => UploadedFile::fake()->image('logo.png', 32, 32),
        ] + $fields)->assertSessionHasNoErrors();
        $app = Application::where('name', 'Mon outil')->firstOrFail();
        $this->assertStringStartsWith('data:image/png;base64,', $app->icon());
        $icon = route('applications.icon', ['site' => 'https://example.org:8443']);
        $this->get(route('applications.index'))->assertDontSee($icon);

        $this->put(route('applications.update', $app), ['remove_logo' => 1] + $fields)->assertSessionHasNoErrors();
        $this->assertSame($icon, $app->refresh()->icon());
    }

    public function test_dashboard_shows_only_accessible_favorites_in_the_users_order(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSeeText('Mes favoris');
        $drive = Application::where('name', 'Google Drive')->firstOrFail();
        $vault = Application::where('name', 'Vault52')->firstOrFail();
        $private = Application::factory()->create(['user_id' => $user->id, 'name' => 'Mon espace privé']);
        foreach ([$vault, $private, $drive] as $app) {
            $this->post(route('applications.favorite', $app))->assertRedirect();
        }
        $this->postJson(route('applications.order'), ['ids' => [$drive->id, $private->id, $vault->id]])->assertNoContent();
        $this->get(route('dashboard'))->assertOk()
            ->assertSeeTextInOrder(['Mes favoris', 'Google Drive', 'Mon espace privé', 'Vault52'])
            ->assertSee('href="https://drive.google.com" target="_blank"', false)
            ->assertSee('assets/img/applications/drive.svg');
        $drive->active = false;
        $drive->save();
        $this->get(route('dashboard'))->assertDontSee('https://drive.google.com')->assertSeeText('Mon espace privé');
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
            ->assertDontSeeText('Mes favoris')->assertDontSeeText('Mon espace privé');
    }

    public function test_admin_pins_are_locked_and_personal_order_survives_unpinning(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $gmail = Application::where('name', 'Gmail')->firstOrFail();
        $drive = Application::where('name', 'Google Drive')->firstOrFail();
        $vault = Application::where('name', 'Vault52')->firstOrFail();
        $this->actingAs($user);
        foreach ([$drive, $gmail, $vault] as $app) {
            $this->post(route('applications.favorite', $app))->assertRedirect();
        }
        $fields = ['name' => 'Gmail', 'url' => $gmail->url, 'visibility' => 'group', 'status' => 'published', 'active' => 1, 'position' => 1] + $this->fields();
        $this->actingAs($admin)->get(route('applications.edit', $gmail))->assertSeeText('Forcer l’ajout aux favoris');
        $this->put(route('applications.update', $gmail), $fields + ['forced_favorite' => 1])->assertSessionHasNoErrors();
        $this->get(route('applications.admin.index'))->assertSeeText('Favori imposé');
        $this->assertDatabaseHas('application_audits', ['target_id' => $gmail->id, 'action' => 'pin']);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertSeeInOrder(['https://mail.google.com', route('applications.icon', ['site' => 'https://mail.google.com']), 'fa-lock', 'Gmail', 'fa-arrow-up-right-from-square'], false);
        $this->actingAs($user)->get(route('applications.index'))->assertDontSee(route('applications.favorite', $gmail), false)
            ->assertViewHas('favorites', fn ($ids): bool => $ids->values()->all() === [$gmail->id, $drive->id, $vault->id]);
        $this->get(route('dashboard'))->assertSeeInOrder(['https://mail.google.com', 'https://drive.google.com', 'https://vault52.socrate.paris'], false);
        $this->post(route('applications.favorite', $gmail))->assertForbidden();
        $this->postJson(route('applications.order'), ['ids' => [$vault->id, $gmail->id, $drive->id]])->assertUnprocessable();
        $this->postJson(route('applications.order'), ['ids' => [$vault->id, $drive->id]])->assertNoContent();
        $this->actingAs($admin)->put(route('applications.update', $gmail), $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('application_audits', ['target_id' => $gmail->id, 'action' => 'unpin']);
        $this->actingAs($user)->get(route('applications.index'))->assertViewHas('favorites', fn ($ids): bool => $ids->values()->all() === [$vault->id, $gmail->id, $drive->id]);
    }

    public function test_pins_respect_agency_access_and_cannot_be_set_on_personal_apps(): void
    {
        $user = User::factory()->create();
        $agency = DB::table('agencies')->insertGetId(['name' => 'Agence A']);
        $app = Application::factory()->create(['visibility' => 'agency', 'forced_favorite' => true, 'url' => 'https://agency.example.org']);
        DB::table('agency_application')->insert(['agency_id' => $agency, 'application_id' => $app->id]);
        $this->actingAs($user)->get(route('dashboard'))->assertDontSee($app->url);
        $this->get(route('applications.index'))->assertDontSee($app->url);
        DB::table('agency_user')->insert(['agency_id' => $agency, 'user_id' => $user->id]);
        $this->get(route('dashboard'))->assertSee($app->url);
        $this->post(route('applications.store'), $this->fields() + ['forced_favorite' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('applications', ['name' => 'Mon outil', 'forced_favorite' => false]);
    }

    public function test_personal_favorites_and_administration_work_before_the_pin_migration(): void
    {
        Schema::table('applications', function (Blueprint $table): void {
            $table->renameColumn('forced_favorite', 'pending_migration');
        });

        $gmail = Application::where('name', 'Gmail')->firstOrFail();
        $this->actingAs($this->admin())->get(route('applications.index'))->assertOk()->assertSeeText('Gmail');
        $this->post(route('applications.favorite', $gmail))->assertRedirect();
        $this->postJson(route('applications.order'), ['ids' => [$gmail->id]])->assertNoContent();
        $this->get(route('dashboard'))->assertOk()->assertSee('https://mail.google.com');
        $this->get(route('applications.admin.index'))->assertOk()->assertSeeText('Gmail');
        $this->get(route('applications.edit', $gmail))->assertOk()->assertDontSee('name="forced_favorite"', false);
        $this->put(route('applications.update', $gmail), $this->fields() + ['visibility' => 'group', 'status' => 'published', 'active' => 1, 'position' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Mon outil', $gmail->refresh()->name);
    }
}
