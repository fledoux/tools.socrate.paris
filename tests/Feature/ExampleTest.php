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

    public function test_the_homepage_redirects_a_guest_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
