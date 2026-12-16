<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Application extends Model
{
    use HasFactory;

    public const SCOPES = ['group' => 'Groupe', 'agency' => 'Agence', 'personal' => 'Personnel'];

    public const STATES = ['draft' => 'Brouillon', 'pending' => 'En attente de validation', 'published' => 'Publiée', 'rejected' => 'Refusée', 'archived' => 'Archivée'];

    public static function agencyIds(User $user): array
    {
        return DB::table('agency_user')->where('user_id', $user->id)->pluck('agency_id')->all();
    }

    public static function supportsForcedFavorites(): bool
    {
        return once(fn (): bool => Schema::hasColumn('applications', 'forced_favorite'));
    }

    /** @return Collection<int, int> */
    public static function favoriteIds(User $user): Collection
    {
        $personal = DB::table('application_favorites')
            ->where('user_id', $user->id)
            ->orderBy('position')
            ->orderBy('application_id')
            ->pluck('application_id');

        if (! self::supportsForcedFavorites()) {
            return $personal;
        }

        $forced = self::query()->where('forced_favorite', true)
            ->orderBy('position')->orderBy('name')->orderBy('id')->pluck('id');

        return $forced->concat($personal)->unique()->values();
    }

    public static function visibleTo(User $user): Builder
    {
        $agencies = self::agencyIds($user);
        $groups = $user->groups()->pluck('groups.id');

        return self::query()->where('active', true)->where('status', 'published')->whereNotNull('url')
            ->where(function (Builder $query) use ($user, $agencies, $groups): void {
                $query->where(['visibility' => 'personal', 'user_id' => $user->id])
                    ->orWhere(function (Builder $shared) use ($agencies, $groups): void {
                        $shared->where(function (Builder $scope) use ($agencies): void {
                            $scope->where('visibility', 'group')->orWhere(function (Builder $agency) use ($agencies): void {
                                $agency->where('visibility', 'agency')->whereIn('id', DB::table('agency_application')->select('application_id')->whereIn('agency_id', $agencies));
                            });
                        })->where(function (Builder $access) use ($groups): void {
                            $access->whereNotIn('id', DB::table('application_group')->select('application_id'))
                                ->orWhereIn('id', DB::table('application_group')->select('application_id')->whereIn('group_id', $groups));
                        });
                    });
            });
    }

    public static function localIcons(): array
    {
        return [
            'vault52.socrate.paris' => asset('assets/img/applications/vault52.svg'),
            'mail.google.com' => asset('assets/img/applications/gmail.svg'),
            'drive.google.com' => asset('assets/img/applications/drive.svg'),
            'calendar.google.com' => asset('assets/img/applications/calendar.svg'),
            'meet.google.com' => asset('assets/img/applications/meet.svg'),
            'docs.google.com' => asset('assets/img/applications/docs.svg'),
            'sheets.google.com' => asset('assets/img/applications/sheets.svg'),
            'slides.google.com' => asset('assets/img/applications/slides.svg'),
        ];
    }

    public function icon(): ?string
    {
        if ($this->logo) {
            return $this->logo;
        }

        $url = parse_url($this->url ?? '');
        $scheme = strtolower($url['scheme'] ?? '');
        $host = strtolower($url['host'] ?? '');
        if ($host === '' || ! in_array($scheme, ['http', 'https'], true) || isset($url['user'])) {
            return null;
        }

        if ($this->favicon && ($local = self::localIcons()[$host] ?? null)) {
            return $local;
        }

        $port = isset($url['port']) ? ':'.$url['port'] : '';

        return route('applications.icon', ['site' => "{$scheme}://{$host}{$port}"]);
    }
}
