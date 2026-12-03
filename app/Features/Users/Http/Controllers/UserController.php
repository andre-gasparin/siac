<?php

namespace App\Features\Users\Http\Controllers;

use App\Features\Teams\Enums\TeamRole;
use App\Features\Users\Actions\SyncUserMembershipsAction;
use App\Features\Users\Http\Requests\StoreUserRequest;
use App\Features\Users\Http\Requests\UpdateUserRequest;
use App\Features\Users\Services\UserListService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request, UserListService $userList): Response
    {
        abort_unless((bool) $request->user()?->is_admin, 403);

        $filters = $userList->filters($request);

        return Inertia::render('users/Index', [
            'users' => $userList->users($filters),
            'teams' => $userList->teams(),
            'filters' => $filters,
            'summary' => $userList->summary(),
            'availableRoles' => collect(TeamRole::cases())
                ->map(fn (TeamRole $role): array => [
                    'value' => $role->value,
                    'label' => $role->label(),
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(
        StoreUserRequest $request,
        SyncUserMembershipsAction $syncMemberships,
    ): RedirectResponse {
        $validated = $request->validated();

        /** @var array<int, array{team_id: int, role: string}> $memberships */
        $memberships = $validated['memberships'] ?? [];

        DB::transaction(function () use ($validated, $memberships, $syncMemberships): void {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'is_admin' => (bool) ($validated['is_admin'] ?? false),
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            $syncMemberships->handle($user, $memberships);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuário criado com sucesso.',
        ]);

        return back();
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        SyncUserMembershipsAction $syncMemberships,
    ): RedirectResponse {
        $validated = $request->validated();

        /** @var array<int, array{team_id: int, role: string}> $memberships */
        $memberships = $validated['memberships'] ?? [];

        DB::transaction(function () use ($user, $validated, $memberships, $syncMemberships): void {
            $data = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'is_admin' => (bool) ($validated['is_admin'] ?? false),
            ];

            if (! empty($validated['password'])) {
                $data['password'] = $validated['password'];
            }

            $user->update($data);

            $syncMemberships->handle($user, $memberships);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuário atualizado com sucesso.',
        ]);

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless((bool) $request->user()?->is_admin, 403);

        if ($request->user()->id === $user->id) {
            return back()->withErrors([
                'user' => 'Você não pode excluir a própria conta.',
            ]);
        }

        $user->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuário removido com sucesso.',
        ]);

        return back();
    }
}
