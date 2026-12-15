<?php

namespace App\Http\Controllers;

use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ApplicationFavoriteController extends Controller
{
    public function toggle(Request $request, Application $application): RedirectResponse
    {
        abort_if($application->forced_favorite, 403);
        $user = $request->user();
        $favorites = DB::table('application_favorites')->where('user_id', $user->id);
        if (! (clone $favorites)->where('application_id', $application->id)->delete()) {
            $favorites->insert(['user_id' => $user->id, 'application_id' => $application->id, 'position' => $favorites->max('position') + 1]);
        }

        return back();
    }

    public function order(Request $request): Response
    {
        $ids = $request->validate(['ids' => 'required|array|list', 'ids.*' => 'integer|distinct'])['ids'];
        $user = $request->user();
        $favorites = DB::table('application_favorites')->where('user_id', $user->id);
        $visible = Application::visibleTo($user)->when(Application::supportsForcedFavorites(), function (Builder $query): void {
            $query->where('forced_favorite', false);
        })->whereIn('id', (clone $favorites)->select('application_id'))->pluck('id');
        abort_unless(count($ids) === $visible->count() && $visible->diff($ids)->isEmpty(), 422);
        DB::transaction(function () use ($ids, $favorites): void {
            $positions = (clone $favorites)->whereIn('application_id', $ids)->orderBy('position')->pluck('position');
            foreach ($ids as $index => $id) {
                $position = $positions[$index];
                (clone $favorites)->where('application_id', $id)->update(compact('position'));
            }
        });

        return response()->noContent();
    }
}
