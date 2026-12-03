<?php

namespace App\Features\Users\Actions;

use App\Models\Team;
use App\Models\User;

class SyncUserMembershipsAction
{
    /**
     * Synchronize the user's team memberships and keep current_team_id consistent.
     *
     * @param  array<int, array{team_id: int, role: string}>  $memberships
     */
    public function handle(User $user, array $memberships): void
    {
        $syncData = [];

        foreach ($memberships as $membership) {
            $syncData[(int) $membership['team_id']] = [
                'role' => $membership['role'],
            ];
        }

        $user->teams()->sync($syncData);

        $teamIds = array_keys($syncData);

        if (! $user->is_admin) {
            if ($user->current_team_id === null || ! in_array($user->current_team_id, $teamIds, true)) {
                $nextTeamId = $this->resolvePreferredTeamId($teamIds);
                $user->forceFill(['current_team_id' => $nextTeamId])->save();
            }

            return;
        }

        if ($user->current_team_id === null && $teamIds !== []) {
            $nextTeamId = $this->resolvePreferredTeamId($teamIds);
            $user->forceFill(['current_team_id' => $nextTeamId])->save();
        }
    }

    /**
     * @param  array<int, int>  $teamIds
     */
    private function resolvePreferredTeamId(array $teamIds): ?int
    {
        if ($teamIds === []) {
            return null;
        }

        $activeTeamId = Team::query()
            ->whereIn('id', $teamIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->value('id');

        if ($activeTeamId !== null) {
            return (int) $activeTeamId;
        }

        return (int) $teamIds[0];
    }
}
