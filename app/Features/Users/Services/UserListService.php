<?php

namespace App\Features\Users\Services;

use App\Features\Teams\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class UserListService
{
    /**
     * Normalize filter parameters from the incoming request.
     *
     * @return array{search: string, team: string, type: 'all'|'admin'|'user'}
     */
    public function filters(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $rawTeam = trim((string) $request->query('team', 'all'));
        $team = ($rawTeam === 'all' || $rawTeam === 'none' || ctype_digit($rawTeam))
            ? $rawTeam
            : 'all';

        $rawType = (string) $request->query('type', 'all');
        $type = in_array($rawType, ['all', 'admin', 'user'], true) ? $rawType : 'all';

        return [
            'search' => $search,
            'team' => $team,
            'type' => $type,
        ];
    }

    /**
     * Retrieve all teams (companies/units) in the system with their member counts.
     *
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     slug: string,
     *     isActive: bool,
     *     isPersonal: bool,
     *     membersCount: int
     * }>
     */
    public function teams(): array
    {
        return Team::query()
            ->withCount('members')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Team $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'slug' => $team->slug,
                'isActive' => (bool) $team->is_active,
                'isPersonal' => (bool) $team->is_personal,
                'membersCount' => (int) $team->members_count,
            ])
            ->values()
            ->all();
    }

    /**
     * Retrieve filtered users along with their team memberships and roles.
     *
     * @param  array{search: string, team: string, type: 'all'|'admin'|'user'}  $filters
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     isAdmin: bool,
     *     createdAt: string|null,
     *     memberships: array<int, array{
     *         teamId: int,
     *         teamName: string,
     *         teamSlug: string,
     *         teamIsActive: bool,
     *         role: string,
     *         roleLabel: string
     *     }>
     * }>
     */
    public function users(array $filters): array
    {
        $query = User::query()
            ->with([
                'teams' => fn ($relation) => $relation
                    ->orderByDesc('teams.is_active')
                    ->orderBy('teams.name'),
            ]);

        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $query->where(function (Builder $builder) use ($term): void {
                $builder
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($filters['team'] === 'none') {
            $query->whereDoesntHave('teams');
        } elseif ($filters['team'] !== 'all' && ctype_digit($filters['team'])) {
            $teamId = (int) $filters['team'];
            $query->whereHas('teams', fn (Builder $builder) => $builder->where('teams.id', $teamId));
        }

        if ($filters['type'] === 'admin') {
            $query->where('is_admin', true);
        } elseif ($filters['type'] === 'user') {
            $query->where('is_admin', false);
        }

        return $query
            ->orderByDesc('is_admin')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'isAdmin' => (bool) $user->is_admin,
                'createdAt' => $user->created_at?->toISOString(),
                'memberships' => $user->teams
                    ->map(function (Team $team): array {
                        $pivot = $team->getRelation('pivot');
                        $rawRole = $pivot->role ?? TeamRole::Member;
                        $role = $rawRole instanceof TeamRole
                            ? $rawRole
                            : TeamRole::from((string) $rawRole);

                        return [
                            'teamId' => $team->id,
                            'teamName' => $team->name,
                            'teamSlug' => $team->slug,
                            'teamIsActive' => (bool) $team->is_active,
                            'role' => $role->value,
                            'roleLabel' => $role->label(),
                        ];
                    })
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Summary counts for the admin users header.
     *
     * @return array{totalUsers: int, adminUsers: int, withoutTeamUsers: int, totalTeams: int}
     */
    public function summary(): array
    {
        return [
            'totalUsers' => User::query()->count(),
            'adminUsers' => User::query()->where('is_admin', true)->count(),
            'withoutTeamUsers' => User::query()->whereDoesntHave('teams')->count(),
            'totalTeams' => Team::query()->count(),
        ];
    }
}
