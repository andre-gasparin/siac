<?php

namespace App\Features\Teams\Http\Controllers;

use App\Features\Teams\Enums\TeamRole;
use App\Features\Teams\Http\Requests\CompleteTeamInvitationRequest;
use App\Features\Teams\Http\Requests\CreateTeamInvitationRequest;
use App\Features\Teams\Http\Requests\RespondToTeamInvitationRequest;
use App\Features\Teams\Notifications\TeamInvitation as TeamInvitationNotification;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class TeamInvitationController extends Controller
{
    /**
     * Display the invitation acceptance screen.
     */
    public function show(Request $request, string $invitation): Response|RedirectResponse
    {
        $teamInvitation = TeamInvitation::query()
            ->with(['team:id,name,slug', 'inviter:id,name'])
            ->where('code', $invitation)
            ->first();

        if (! $teamInvitation || ! $teamInvitation->isPending()) {
            return Inertia::render('auth/AcceptInvitation', [
                'invitation' => null,
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
            ]);
        }

        $existingUser = User::query()
            ->where('email', $teamInvitation->email)
            ->first();

        if ($existingUser) {
            if ($request->user() && strcasecmp($request->user()->email, $teamInvitation->email) === 0) {
                return to_route('invitations.accept', $teamInvitation);
            }

            return to_route('login', ['invitation' => $teamInvitation->code]);
        }

        return Inertia::render('auth/AcceptInvitation', [
            'invitation' => [
                'code' => $teamInvitation->code,
                'email' => $teamInvitation->email,
                'teamName' => $teamInvitation->team->name,
                'roleLabel' => $teamInvitation->role->label(),
                'inviterName' => $teamInvitation->inviter->name,
            ],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Complete a pending invitation by setting the user's password and logging them in.
     */
    public function complete(CompleteTeamInvitationRequest $request, string $invitation): RedirectResponse
    {
        $teamInvitation = TeamInvitation::query()
            ->with('team')
            ->where('code', $invitation)
            ->first();

        if (! $teamInvitation || ! $teamInvitation->isPending()) {
            return to_route('invitations.show', ['invitation' => $invitation]);
        }

        if (User::query()->where('email', $teamInvitation->email)->exists()) {
            return to_route('login', ['invitation' => $teamInvitation->code]);
        }

        $user = DB::transaction(function () use ($request, $teamInvitation): User {
            $user = User::create([
                'name' => $request->validated('name'),
                'email' => $teamInvitation->email,
                'password' => $request->validated('password'),
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            $team = $teamInvitation->team;

            $team->memberships()->firstOrCreate(
                ['user_id' => $user->id],
                ['role' => $teamInvitation->role],
            );

            $teamInvitation->update(['accepted_at' => now()]);

            $user->switchTeam($team);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Senha definida com sucesso! Bem-vindo(a).',
        ]);

        return to_route('dashboard', ['current_team' => $teamInvitation->team->slug]);
    }

    /**
     * Store a newly created invitation.
     */
    public function store(CreateTeamInvitationRequest $request, Team $team): RedirectResponse
    {
        Gate::authorize('inviteMember', $team);

        $invitation = $team->invitations()->create([
            'email' => $request->validated('email'),
            'role' => TeamRole::from($request->validated('role')),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(3),
        ]);

        Notification::route('mail', $invitation->email)
            ->notify(new TeamInvitationNotification($invitation));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    /**
     * Cancel the specified invitation.
     */
    public function destroy(Team $team, TeamInvitation $invitation): RedirectResponse
    {
        abort_unless($invitation->team_id === $team->id, 404);

        Gate::authorize('cancelInvitation', $team);

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation cancelled.')]);

        return to_route('teams.edit', ['team' => $team->slug]);
    }

    /**
     * Accept the invitation.
     */
    public function accept(RespondToTeamInvitationRequest $request, TeamInvitation $invitation): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user, $invitation) {
            $team = $invitation->team;

            $team->memberships()->firstOrCreate(
                ['user_id' => $user->id],
                ['role' => $invitation->role],
            );

            $invitation->update(['accepted_at' => now()]);

            $user->switchTeam($team);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation accepted.')]);

        return to_route('dashboard');
    }

    /**
     * Decline the invitation.
     */
    public function decline(RespondToTeamInvitationRequest $request, TeamInvitation $invitation): RedirectResponse
    {
        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation declined.')]);

        return to_route('dashboard');
    }
}
