<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use App\Models\XeroxProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XeroxCatalogControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_manage_the_products_available_to_order(): void
    {
        $admin = User::factory()->create();
        $admin->groups()->attach(Group::query()->where('slug', Group::ADMIN)->firstOrFail());

        $this->actingAs($admin)->get(route('xerox-order'))->assertSeeText('Gérer le catalogue');
        $this->get(route('xerox-catalog.index'))->assertOk()->assertSeeText('Le catalogue est vide.');

        $this->post(route('xerox-catalog.store'), ['reference' => '106R00000', 'name' => 'Toner noir'])
            ->assertRedirect(route('xerox-catalog.index'));
        $product = XeroxProduct::query()->where('reference', '106R00000')->firstOrFail();

        $this->get(route('xerox-catalog.index'))->assertSeeText('Toner noir');
        $this->get(route('xerox-catalog.edit', $product))->assertOk()->assertSee('value="Toner noir"', false);
        $this->put(route('xerox-catalog.update', $product), ['reference' => '106R00000', 'name' => 'Cartouche noire'])
            ->assertRedirect(route('xerox-catalog.index'));
        $this->assertSame('Cartouche noire', $product->refresh()->name);

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('xerox-order'))->assertSeeText('Cartouche noire');

        $this->actingAs($admin)->delete(route('xerox-catalog.destroy', $product))
            ->assertRedirect(route('xerox-catalog.index'));
        $this->assertModelMissing($product);
        $this->actingAs($user)->get(route('xerox-order'))->assertSeeText('Le catalogue Xerox est vide.');
    }

    public function test_a_regular_user_cannot_access_or_change_the_catalog(): void
    {
        $product = XeroxProduct::factory()->create();
        $data = ['reference' => 'REF-NEW', 'name' => 'Nouveau toner'];

        $this->get(route('xerox-catalog.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());

        $this->get(route('xerox-catalog.index'))->assertForbidden();
        $this->post(route('xerox-catalog.store'), $data)->assertForbidden();
        $this->get(route('xerox-catalog.edit', $product))->assertForbidden();
        $this->put(route('xerox-catalog.update', $product), $data)->assertForbidden();
        $this->delete(route('xerox-catalog.destroy', $product))->assertForbidden();
        $this->assertModelExists($product);
        $this->assertDatabaseMissing('xerox_products', $data);
    }

    public function test_the_catalog_rejects_a_duplicate_reference(): void
    {
        $admin = User::factory()->create();
        $admin->groups()->attach(Group::query()->where('slug', Group::ADMIN)->firstOrFail());
        $existing = XeroxProduct::factory()->create();

        $this->actingAs($admin)->from(route('xerox-catalog.index'))
            ->post(route('xerox-catalog.store'), ['reference' => $existing->reference, 'name' => 'Doublon'])
            ->assertSessionHasErrors(['reference' => 'Cette référence existe déjà dans le catalogue.']);
        $this->assertDatabaseCount('xerox_products', 1);
    }
}
