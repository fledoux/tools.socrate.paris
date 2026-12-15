<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\User;
use App\Services\ApplicationAudit;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GroupController extends Controller
{
    public function index(Request $request, ?Group $group = null): View
    {
        abort_if($group && ! $group->knowledge_only, 404);
        $customGroups = Group::knowledge()->withCount('users')->orderBy('name')->get();
        $users = User::query()->with(['groups' => fn (BelongsToMany $query): BelongsToMany => $query->where('knowledge_only', true)->select('groups.id', 'name', 'slug')])
            ->orderBy('name')->orderBy('email')->get(['id', 'name', 'email']);
        $everyone = Group::query()->where('slug', Group::USER)->firstOrFail();
        $everyone->name = 'Tous';
        $everyone->users_count = $users->count();
        $groups = collect([$everyone])->concat($customGroups);
        $selected = $group ?? ($request->routeIs('groups.create') ? new Group : $everyone);
        $members = $selected === $everyone ? $users->modelKeys()
            : $users->filter(fn (User $user): bool => $user->groups->contains($selected))->modelKeys();

        return view('groups.index', compact('groups', 'selected', 'users', 'members', 'customGroups'));
    }

    public function save(Request $request, ?Group $group = null): RedirectResponse
    {
        abort_if($group && ! $group->knowledge_only, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('groups')->where('knowledge_only', true)->ignore($group?->id)],
            'members' => 'sometimes|array',
            'members.*' => 'integer|distinct|exists:users,id',
        ], [
            'name.required' => 'Indiquez le nom du groupe.',
            'name.unique' => 'Ce nom de groupe est déjà utilisé.',
            'members.*.exists' => 'Ce compte est introuvable. Actualisez la liste des collaborateurs.',
        ]);
        $slug = Str::slug($data['name']);
        if ($slug === '' || in_array($slug, [Group::ADMIN, Group::USER, 'tous'], true)) {
            throw ValidationException::withMessages(['name' => 'Choisissez un nom de groupe distinct des groupes système.']);
        }

        $slug = 'connaissances-'.$slug;
        $entry = DB::transaction(function () use ($data, $group, $slug): Group {
            $entry = $group ? Group::query()->lockForUpdate()->findOrFail($group->id) : new Group;
            if (! $group) {
                if (Group::where('slug', $slug)->exists()) {
                    throw ValidationException::withMessages(['name' => 'Un groupe utilise déjà cet identifiant. Choisissez un autre nom.']);
                }
                $entry->slug = $slug;
                $entry->knowledge_only = true;
            }
            $entry->name = $data['name'];
            $entry->save();
            $entry->users()->sync($data['members'] ?? []);
            ApplicationAudit::record('groups', $entry->id, $group ? 'update' : 'create');

            return $entry;
        });

        return to_route('groups.edit', $entry)->with('status', 'Groupe et membres enregistrés.');
    }

    public function memberships(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'groups' => 'sometimes|array',
            'groups.*' => ['integer', 'distinct', Rule::exists('groups', 'id')->where('knowledge_only', true)],
        ], ['groups.*.exists' => 'Choisissez uniquement des groupes personnalisés.']);

        DB::transaction(function () use ($user, $data): void {
            $custom = Group::knowledge()->orderBy('id')->lockForUpdate()->pluck('id');
            $ids = $data['groups'] ?? [];
            abort_if(array_diff($ids, $custom->all()), 409);
            $user->groups()->detach($custom->diff($ids)->all());
            $user->groups()->syncWithoutDetaching($ids);
            ApplicationAudit::record('users', $user->id, 'groups.update');
        }, 3);

        return to_route('groups.index')->with('status', 'Groupes de '.$user->name.' mis à jour.');
    }

    public function destroy(Group $group): RedirectResponse
    {
        abort_unless($group->knowledge_only, 403);
        DB::transaction(function () use ($group): void {
            $entry = Group::query()->lockForUpdate()->findOrFail($group->id);
            if (DB::table('article_group')->where('group_id', $entry->id)->exists()
                || DB::table('article_draft_group')->where('group_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['group' => 'Un article ou un brouillon utilise ce groupe. Modifiez son audience avant de supprimer le groupe.']);
            }
            ApplicationAudit::record('groups', $entry->id, 'delete');
            $entry->delete();
        });

        return to_route('groups.index')->with('status', 'Groupe supprimé. Les comptes ont été conservés.');
    }
}
