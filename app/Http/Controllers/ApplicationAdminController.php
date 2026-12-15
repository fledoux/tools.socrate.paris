<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\User;
use App\Services\ApplicationAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ApplicationAdminController extends Controller
{
    public function index(): View
    {
        return view('applications.admin', [
            'applications' => Application::query()->where('visibility', '!=', 'personal')->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderBy('position')->orderBy('name')->get(['id', 'name', 'status', 'visibility', 'position', 'active', 'user_id', ...(Application::supportsForcedFavorites() ? ['forced_favorite'] : [])]),
            'application_categories' => DB::table('application_categories')->orderBy('name')->get(),
            'agencies' => DB::table('agencies')->orderBy('name')->get(),
            'members' => DB::table('agency_user')->get()->groupBy('agency_id'),
            'users' => User::query()->orderBy('name')->pluck('email', 'id'),
        ]);
    }

    public function directory(Request $request, string $directory, ?int $id = null): RedirectResponse
    {
        DB::transaction(function () use ($request, $directory, $id): void {
            $record = DB::table($directory)->where('id', $id);
            if ($id) {
                abort_unless($record->lockForUpdate()->first(), 404);
            }
            if ($id && $request->boolean('delete')) {
                $used = $directory === 'agencies' ? DB::table('agency_application')->where('agency_id', $id) : DB::table('applications')->where('category_id', $id);
                if ($used->exists()) {
                    throw ValidationException::withMessages(['name' => 'Cet élément est encore utilisé par une application.']);
                }
                $record->delete();
                ApplicationAudit::record($directory, $id, 'delete');

                return;
            }
            $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique($directory)->ignore($id)], 'members' => 'sometimes|array', 'members.*' => 'integer|distinct|exists:users,id']);
            $name = $data['name'];
            $action = $id ? 'update' : 'create';
            if ($id) {
                $record->update(compact('name'));
            } else {
                $id = DB::table($directory)->insertGetId(compact('name'));
            }
            if ($directory === 'agencies') {
                DB::table('agency_user')->where('agency_id', $id)->delete();
                foreach ($data['members'] ?? [] as $member) {
                    DB::table('agency_user')->insert(['agency_id' => $id, 'user_id' => $member]);
                }
            }
            ApplicationAudit::record($directory, $id, $action);
        });

        return back()->with('status', 'Référentiel mis à jour.');
    }
}
