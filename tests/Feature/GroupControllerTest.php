<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class GroupControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->groups()->attach(Group::where('slug', Group::ADMIN)->firstOrFail());

        return $admin;
    }

    public function test_only_administrators_can_view_and_manage_groups(): void
    {
        $group = Group::factory()->create(['knowledge_only' => true]);
        $this->get(route('groups.index'))->assertRedirect(route('dashboard'));
        $this->actingAs(User::factory()->create())->get(route('knowledge.index'))->assertDontSee(route('groups.index'), false);
        $this->get(route('groups.index'))->assertForbidden();
        $this->get(route('groups.edit', $group))->assertForbidden();
        $this->post(route('groups.store'), ['name' => 'Équipe'])->assertForbidden();
        $this->put(route('groups.update', $group), ['name' => 'Équipe'])->assertForbidden();
        $this->delete(route('groups.destroy', $group))->assertForbidden();
        $this->assertModelExists($group);
    }

    public function test_everyone_includes_new_accounts_and_system_groups_are_protected(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create();
        $this->actingAs($admin)->get(route('knowledge.index'))->assertSee(route('groups.index'), false);
        $this->get(route('groups.index'))->assertOk()->assertSeeText('Tous')->assertSeeText($admin->email)->assertSeeText($member->email);
        foreach (Group::whereIn('slug', [Group::ADMIN, Group::USER])->get() as $group) {
            $this->put(route('groups.update', $group), ['name' => 'Autre', 'members' => [$member->id]])->assertForbidden();
            $this->delete(route('groups.destroy', $group))->assertForbidden();
        }
        $this->assertTrue($member->belongsToGroup(Group::USER));
        $this->assertFalse($member->belongsToGroup(Group::ADMIN));
        $this->post(route('groups.store'), ['name' => 'TOUS'])->assertSessionHasErrors('name');
        $this->post(route('groups.store'), ['name' => 'Admin'])->assertSessionHasErrors('name');
    }

    public function test_an_administrator_can_manage_members_of_multiple_groups_independently(): void
    {
        $admin = $this->admin();
        [$first, $second] = User::factory()->count(2)->create();
        $other = Group::factory()->create(['knowledge_only' => true]);
        $first->groups()->attach($other);
        $this->actingAs($admin)->get(route('groups.create'))->assertOk()->assertSeeText($first->email);
        $this->post(route('groups.store'), ['name' => 'Création', 'members' => [$first->id], 'slug' => 'admin'])->assertSessionHasNoErrors();
        $group = Group::where('slug', 'connaissances-creation')->firstOrFail();
        $this->get(route('groups.edit', $group))->assertOk()->assertSeeText($other->name);
        $this->assertTrue($first->belongsToGroup($group->slug));
        $this->assertFalse($first->belongsToGroup(Group::ADMIN));
        $this->put(route('groups.update', $group), ['name' => 'Studio', 'members' => [$second->id]])->assertRedirect(route('groups.edit', $group));
        $this->assertSame('Studio', $group->refresh()->name);
        $this->assertFalse($first->belongsToGroup($group->slug));
        $this->assertTrue($first->belongsToGroup($other->slug));
        $this->assertTrue($second->belongsToGroup($group->slug));
        $this->delete(route('groups.destroy', $group))->assertRedirect(route('groups.index'));
        $this->assertModelMissing($group);
        $this->assertTrue($second->belongsToGroup(Group::USER));
    }

    public function test_editing_one_person_preserves_system_memberships_and_cannot_grant_admin_access(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create();
        [$first, $second] = Group::factory()->count(2)->create(['knowledge_only' => true]);
        $url = route('groups.memberships', $member);
        $this->actingAs($member)->put($url, ['groups' => [$first->id]])->assertForbidden();
        $this->actingAs($admin)->get(route('groups.index'))->assertOk()->assertSee($url, false);
        $this->put($url, ['groups' => [$first->id, $second->id]])->assertRedirect(route('groups.index'));
        $this->assertEqualsCanonicalizing([Group::USER, $first->slug, $second->slug], $member->groups()->pluck('slug')->all());
        $this->put($url, ['groups' => [Group::where('slug', Group::ADMIN)->firstOrFail()->id]])->assertSessionHasErrors('groups.0');
        $this->assertFalse($member->belongsToGroup(Group::ADMIN));
        $this->put($url, ['groups' => [$second->id]])->assertSessionHasNoErrors();
        $this->assertFalse($member->belongsToGroup($first->slug));
        $this->assertTrue($member->belongsToGroup($second->slug));
        $this->put(route('groups.memberships', $admin))->assertSessionHasNoErrors();
        $this->assertTrue($admin->belongsToGroup(Group::ADMIN));
        $this->assertTrue($admin->belongsToGroup(Group::USER));
    }

    public function test_removing_a_member_revokes_access_and_a_used_group_cannot_be_deleted(): void
    {
        $member = User::factory()->create();
        $group = Group::factory()->create(['name' => 'Finance', 'knowledge_only' => true]);
        $group->users()->attach($member);
        $article = Article::factory()->create(['shared' => true]);
        $article->groups()->attach($group);
        $this->actingAs($member)->get(route('knowledge.show', $article))->assertOk();
        $this->actingAs($this->admin())->delete(route('groups.destroy', $group))->assertSessionHasErrors('group');
        $this->put(route('groups.update', $group), ['name' => 'Finance', 'members' => [999999]])->assertSessionHasErrors('members.0');
        $this->assertTrue($member->belongsToGroup($group->slug));
        $this->put(route('groups.update', $group), ['name' => 'Finance'])->assertSessionHasNoErrors();
        $this->actingAs($member)->get(route('knowledge.show', $article))->assertNotFound();
    }

    public function test_knowledge_groups_are_separate_from_existing_application_permissions(): void
    {
        $member = User::factory()->create();
        $applicationGroup = Group::factory()->create(['name' => 'Groupe existant']);
        $applicationGroup->users()->attach($member);
        $readers = Group::factory()->create(['knowledge_only' => true, 'name' => 'Équipe de lecture']);
        $this->actingAs($this->admin())->get(route('groups.index'))->assertSeeText($readers->name)->assertDontSeeText($applicationGroup->name);
        $this->get(route('applications.admin.create'))->assertSeeText($applicationGroup->name)->assertDontSeeText($readers->name);
        $this->post(route('applications.admin.store'), ['groups' => [$readers->id]])->assertSessionHasErrors('groups.0');
        $this->put(route('groups.memberships', $member), ['groups' => [$readers->id]])->assertSessionHasNoErrors();
        $this->assertTrue($member->belongsToGroup($applicationGroup->slug));
        $this->put(route('groups.update', $applicationGroup), ['name' => 'Test'])->assertForbidden();
        $this->delete(route('groups.destroy', $applicationGroup))->assertForbidden();
        $this->assertTrue($member->belongsToGroup($applicationGroup->slug));
    }
}
