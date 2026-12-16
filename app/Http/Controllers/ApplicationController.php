<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveApplicationRequest;
use App\Models\Application;
use App\Models\Article;
use App\Models\Group;
use App\Services\ApplicationAudit;
use App\Services\SiteIcon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $apps = Application::visibleTo($user)->orderBy('position')->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $favorites = Application::favoriteIds($user)->intersect($apps->keys());

        return view('applications.index', [
            'sections' => ['favorites' => $favorites->map(fn (int $id): Application => $apps[$id]), 'group' => $apps->where('visibility', 'group'), 'agency' => $apps->where('visibility', 'agency'), 'personal' => $apps->where('visibility', 'personal')],
            'favorites' => $favorites,
            'guides' => Article::available() ? Article::visibleTo($user)
                ->join('application_article', 'articles.id', '=', 'application_article.article_id')
                ->whereIn('application_id', $apps->keys())->orderBy('title')
                ->get(['articles.id', 'title', 'application_id'])->groupBy('application_id') : collect(),
            'categories' => DB::table('application_categories')->orderBy('name')->pluck('name', 'id'),
            'agencies' => DB::table('agencies')->whereIn('id', Application::agencyIds($user))->pluck('name', 'id'),
            'decisions' => DB::table('application_decisions')->where('user_id', $user->id)->latest('id')->get(),
        ]);
    }

    public function icon(Request $request, SiteIcon $icons): Response
    {
        $site = $request->query('site');
        $icon = is_string($site) && strlen($site) <= 270 ? $icons->find($site) : null;
        if (! $icon) {
            return response('', 404);
        }

        return response($icon['body'], 200, [
            'Content-Type' => $icon['type'],
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function open(Application $application): RedirectResponse
    {
        return redirect()->away($application->url, 302, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function form(Request $request, ?Application $application = null): View
    {
        $shared = $application ? $application->visibility !== 'personal' : $request->routeIs('applications.admin.*');

        return view('applications.form', [
            'application' => $application ?? new Application,
            'shared' => $shared,
            'supportsForcedFavorites' => $shared && Application::supportsForcedFavorites(),
            'categories' => DB::table('application_categories')->orderBy('name')->pluck('name', 'id'),
            'agencies' => $shared ? DB::table('agencies')->orderBy('name')->pluck('name', 'id') : [],
            'groups' => $shared ? Group::query()->where('knowledge_only', false)->orderBy('name')->pluck('name', 'id') : [],
            'selectedAgencies' => $shared ? DB::table('agency_application')->where('application_id', $application?->id)->pluck('agency_id')->all() : [],
            'selectedGroups' => $shared ? DB::table('application_group')->where('application_id', $application?->id)->pluck('group_id')->all() : [],
        ]);
    }

    public function save(SaveApplicationRequest $request, ?Application $application = null): RedirectResponse
    {
        DB::transaction(function () use ($request, $application): void {
            $entry = $application ? Application::query()->lockForUpdate()->findOrFail($application->id) : new Application;
            if ($application) {
                abort_if($entry->status !== $application->status, 409);
            } else {
                $entry->user_id = $request->user()->id;
            }
            $previous = $entry->status;
            $entry->forceFill($request->safe()->only(['name', 'description', 'details', 'url', 'documentation', 'category_id', 'visibility', 'status', 'position']));
            $entry->favicon = $request->boolean('favicon');
            if ($request->boolean('remove_logo')) {
                $entry->logo = null;
            }
            if ($logo = $request->file('logo')) {
                $entry->logo = 'data:'.$logo->getMimeType().';base64,'.base64_encode($logo->get());
            }
            if ($request->shared()) {
                $entry->active = $request->boolean('active');
                if (Application::supportsForcedFavorites()) {
                    $entry->forced_favorite = $request->boolean('forced_favorite');
                }
            }
            $entry->save();
            if (! $request->shared()) {
                return;
            }
            foreach (['agencies' => ['agency_application', 'agency_id'], 'groups' => ['application_group', 'group_id']] as $field => [$table,$column]) {
                DB::table($table)->where('application_id', $entry->id)->delete();
                if ($field === 'agencies' && $entry->visibility !== 'agency') {
                    continue;
                }
                foreach ($request->validated($field, []) as $id) {
                    DB::table($table)->insert(['application_id' => $entry->id, $column => $id]);
                }
            }
            if (in_array($previous, ['pending', 'rejected'], true) && in_array($entry->status, ['published', 'rejected'], true) && $previous !== $entry->status) {
                DB::table('application_decisions')->insert(['user_id' => $entry->user_id, 'name' => $entry->name, 'action' => $entry->status, 'reason' => $entry->status === 'rejected' ? $request->validated('reason') : null, 'created_at' => now()]);
            }
            if ($entry->wasChanged('forced_favorite') || ($entry->wasRecentlyCreated && $entry->forced_favorite)) {
                ApplicationAudit::record('applications', $entry->id, $entry->forced_favorite ? 'pin' : 'unpin');
            }
            ApplicationAudit::record('applications', $entry->id, ($application ? 'update' : 'create').'.'.$entry->status.($entry->active ? '.active' : '.inactive'));
        });

        return to_route($request->shared() ? 'applications.admin.index' : 'applications.index')->with('status', 'Application enregistrée.');
    }

    public function destroy(Application $application): RedirectResponse
    {
        $shared = $application->visibility !== 'personal';
        DB::transaction(function () use ($shared, $application): void {
            abort_if($application->status === 'pending', 409, 'Traitez la proposition avant de la supprimer.');
            if ($shared) {
                ApplicationAudit::record('applications', $application->id, 'delete');
            }
            $application->delete();
        });

        return to_route($shared ? 'applications.admin.index' : 'applications.index')->with('status', 'Application supprimée.');
    }

    public function propose(Request $request, Application $application): RedirectResponse
    {
        abort_unless($application->visibility === 'personal', 403);
        $target = $request->validate(['target' => ['required', 'string', Rule::in(['group', ...Application::agencyIds($request->user())])]])['target'];
        DB::transaction(function () use ($application, $target): void {
            $copy = $application->replicate();
            $copy->visibility = $target === 'group' ? 'group' : 'agency';
            $copy->status = 'pending';
            $copy->save();
            if ($target !== 'group') {
                DB::table('agency_application')->insert(['application_id' => $copy->id, 'agency_id' => $target]);
            }
        });

        return back()->with('status', 'Proposition transmise pour validation.');
    }
}
