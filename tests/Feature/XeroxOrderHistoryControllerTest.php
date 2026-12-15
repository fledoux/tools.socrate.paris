<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use App\Models\XeroxOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XeroxOrderHistoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_connected_user_can_see_all_orders_and_their_requesters_but_cannot_delete_them(): void
    {
        $user = User::factory()->create();
        $ownOrder = XeroxOrder::factory()->create([
            'user_id' => $user->id,
            'lines' => [['reference' => 'REF-PERSO', 'name' => 'Toner jaune', 'quantity' => 2]],
        ]);
        $otherUser = User::factory()->create(['name' => 'Camille Martin', 'email' => 'camille@example.com']);
        $otherOrder = XeroxOrder::factory()->create([
            'user_id' => $otherUser->id,
            'requester_email' => $otherUser->email,
            'lines' => [['reference' => 'REF-AUTRE', 'name' => 'Toner magenta', 'quantity' => 1]],
        ]);

        $this->get(route('xerox-order.history'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('xerox-order.history'))->assertOk()
            ->assertSeeText('REF-PERSO')
            ->assertSeeText('REF-AUTRE')
            ->assertSeeText('Camille Martin (camille@example.com)')
            ->assertDontSeeText('Supprimer');
        $this->delete(route('xerox-order.history.destroy', $ownOrder))->assertForbidden();
        $this->delete(route('xerox-order.history.destroy', $otherOrder))->assertForbidden();
        $this->assertNotSoftDeleted($ownOrder);
        $this->assertNotSoftDeleted($otherOrder);
    }

    public function test_an_administrator_can_see_and_delete_orders_from_other_users(): void
    {
        $admin = User::factory()->create();
        $admin->groups()->attach(Group::query()->where('slug', Group::ADMIN)->firstOrFail());
        $order = XeroxOrder::factory()->create([
            'requester_email' => 'commande@example.com',
            'lines' => [['reference' => 'REF-CLIENT', 'name' => 'Toner cyan', 'quantity' => 3]],
        ]);

        $this->actingAs($admin)->get(route('xerox-order.history'))->assertOk()
            ->assertSeeText('commande@example.com')
            ->assertSeeText('REF-CLIENT')
            ->assertSeeText('Supprimer');
        $this->delete(route('xerox-order.history.destroy', $order))
            ->assertRedirect(route('xerox-order.history'));
        $this->assertSoftDeleted($order);
        $this->get(route('xerox-order.history'))->assertDontSeeText('REF-CLIENT');
    }
}
