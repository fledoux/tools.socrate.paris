<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_homepage_displays_the_dashboard_for_a_connected_user(): void
    {
        $this->actingAs(User::factory()->create(['first_name' => 'Camille']))
            ->get('/')
            ->assertOk()
            ->assertViewIs('dashboard')
            ->assertSeeInOrder(['id="dashboard-grid"', 'Signature Gmail', 'Mes outils', 'build/dashboard.js'], false)
            ->assertSeeText(config('app.name').' — Camille');
    }

    public function test_the_homepage_displays_the_admin_suffix_for_an_administrator(): void
    {
        $user = User::factory()->create();
        $user->groups()->attach(Group::query()->where('slug', Group::ADMIN)->firstOrFail());

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSeeText(config('app.name').' — Admin');
    }

    public function test_the_homepage_displays_google_login_for_a_guest(): void
    {
        $this->get('/')->assertOk()->assertViewIs('auth.login')->assertSee(route('google.redirect'));
    }

    public function test_the_old_login_address_redirects_to_the_homepage(): void
    {
        $this->get('/connexion')->assertStatus(301)->assertRedirect('/');
    }

    public function test_logout_returns_to_the_public_homepage(): void
    {
        $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
        $this->get('/')->assertOk()->assertViewIs('auth.login');
    }
}
