<?php

use App\Features\Teams\Enums\TeamRole;
use App\Features\Teams\Notifications\TeamInvitation as TeamInvitationNotification;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('team invitations can be created', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $response = $this
        ->actingAs($owner)
        ->post(route('teams.invitations.store', $team), [
            'email' => 'invited@example.com',
            'role' => TeamRole::Member->value,
        ]);

    $response->assertRedirect(route('teams.edit', $team));

    $this->assertDatabaseHas('team_invitations', [
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'role' => TeamRole::Member->value,
    ]);
});

test('invitation email for existing users uses standardized pt-BR template and invitation route', function () {
    $owner = User::factory()->create(['name' => 'André Gasparin']);
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create(['name' => 'Innova - Un. Triunfo']);

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => $invitedUser->email,
        'invited_by' => $owner->id,
    ]);

    $mail = (new TeamInvitationNotification($invitation))->toMail($invitedUser);

    expect($mail->view)->toBe('emails.teams.invitation');
    expect($mail->subject)->toContain('Innova - Un. Triunfo');
    expect($mail->viewData['actionUrl'])->toBe(route('invitations.show', ['invitation' => $invitation->code]));
    expect($mail->viewData['hasExistingAccount'])->toBeTrue();
    expect($mail->viewData['actionLabel'])->toBe('Aceitar convite e entrar');

    $rendered = view($mail->view, $mail->viewData)->render();
    expect($rendered)
        ->toContain('Convite de acesso')
        ->toContain('André Gasparin')
        ->toContain('Innova - Un. Triunfo')
        ->toContain('Aceitar convite e entrar');
});

test('invitation email for new users uses standardized pt-BR template and password setup label', function () {
    $owner = User::factory()->create(['name' => 'André Gasparin']);
    $team = Team::factory()->create(['name' => 'Innova - Un. Triunfo']);

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'unknown@example.com',
        'invited_by' => $owner->id,
    ]);

    $mail = (new TeamInvitationNotification($invitation))->toMail((object) []);

    expect($mail->view)->toBe('emails.teams.invitation');
    expect($mail->viewData['actionUrl'])->toBe(route('invitations.show', ['invitation' => $invitation->code]));
    expect($mail->viewData['hasExistingAccount'])->toBeFalse();
    expect($mail->viewData['actionLabel'])->toBe('Definir senha e acessar');

    $rendered = view($mail->view, $mail->viewData)->render();
    expect($rendered)
        ->toContain('Convite de acesso')
        ->toContain('Definir senha e acessar')
        ->toContain('definir sua senha e entrar automaticamente');
});

test('new invited user can view password setup page from invitation link', function () {
    $owner = User::factory()->create(['name' => 'André Gasparin']);
    $team = Team::factory()->create(['name' => 'Innova - Un. Triunfo']);
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'novo@example.com',
        'role' => TeamRole::Member,
        'invited_by' => $owner->id,
    ]);

    $response = $this->get(route('invitations.show', ['invitation' => $invitation->code]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('auth/AcceptInvitation')
        ->where('invitation.code', $invitation->code)
        ->where('invitation.email', 'novo@example.com')
        ->where('invitation.teamName', 'Innova - Un. Triunfo')
        ->where('invitation.roleLabel', 'Membro')
        ->where('invitation.inviterName', 'André Gasparin'),
    );
});

test('new invited user can set password and be logged in automatically', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->create(['name' => 'Innova - Un. Triunfo']);
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'novo@example.com',
        'role' => TeamRole::Admin,
        'invited_by' => $owner->id,
    ]);

    $response = $this->post(route('invitations.complete', ['invitation' => $invitation->code]), [
        'name' => 'Maria Silva',
        'password' => 'SenhaForte123!',
        'password_confirmation' => 'SenhaForte123!',
    ]);

    $response->assertRedirect(route('dashboard', ['current_team' => $team->slug]));
    $this->assertAuthenticated();

    $user = User::where('email', 'novo@example.com')->first();

    expect($user)->not->toBeNull();
    expect($user->name)->toBe('Maria Silva');
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->current_team_id)->toBe($team->id);
    expect($user->belongsToTeam($team))->toBeTrue();
    expect($user->teamRole($team))->toBe(TeamRole::Admin);
    expect($invitation->fresh()->accepted_at)->not->toBeNull();
});

test('expired or accepted invitation shows invalid state and cannot create user', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $expiredInvitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'expired@example.com',
        'invited_by' => $owner->id,
    ]);

    $this->get(route('invitations.show', ['invitation' => $expiredInvitation->code]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/AcceptInvitation')
            ->where('invitation', null),
        );

    $this->post(route('invitations.complete', ['invitation' => $expiredInvitation->code]), [
        'name' => 'Expired User',
        'password' => 'SenhaForte123!',
        'password_confirmation' => 'SenhaForte123!',
    ])->assertRedirect(route('invitations.show', ['invitation' => $expiredInvitation->code]));

    $this->assertGuest();
    expect(User::where('email', 'expired@example.com')->exists())->toBeFalse();
});

test('existing user opening invitation link is redirected to login when guest', function () {
    $owner = User::factory()->create();
    $existingUser = User::factory()->create(['email' => 'existing@example.com']);
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => $existingUser->email,
        'invited_by' => $owner->id,
    ]);

    $this->get(route('invitations.show', ['invitation' => $invitation->code]))
        ->assertRedirect(route('login', ['invitation' => $invitation->code]));
});

test('existing authenticated user opening invitation link is redirected to accept route', function () {
    $owner = User::factory()->create();
    $existingUser = User::factory()->create(['email' => 'existing@example.com']);
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => $existingUser->email,
        'invited_by' => $owner->id,
    ]);

    $this->actingAs($existingUser)
        ->get(route('invitations.show', ['invitation' => $invitation->code]))
        ->assertRedirect(route('invitations.accept', $invitation));
});

test('team invitations can be created by admins', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $team->members()->attach($admin, ['role' => TeamRole::Admin->value]);

    $response = $this
        ->actingAs($admin)
        ->post(route('teams.invitations.store', $team), [
            'email' => 'invited@example.com',
            'role' => TeamRole::Member->value,
        ]);

    $response->assertRedirect(route('teams.edit', $team));
});

test('existing team members cannot be invited', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $member = User::factory()->create(['email' => 'member@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);

    $response = $this
        ->actingAs($owner)
        ->post(route('teams.invitations.store', $team), [
            'email' => 'member@example.com',
            'role' => TeamRole::Member->value,
        ]);

    $response->assertSessionHasErrors('email');
});

test('duplicate invitations cannot be created', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($owner)
        ->post(route('teams.invitations.store', $team), [
            'email' => 'invited@example.com',
            'role' => TeamRole::Member->value,
        ]);

    $response->assertSessionHasErrors('email');
});

test('team invitations cannot be created by members', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);

    $response = $this
        ->actingAs($member)
        ->post(route('teams.invitations.store', $team), [
            'email' => 'invited@example.com',
            'role' => TeamRole::Member->value,
        ]);

    $response->assertForbidden();
});

test('team invitations can be cancelled by owners', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($owner)
        ->delete(route('teams.invitations.destroy', [$team, $invitation]));

    $response->assertRedirect(route('teams.edit', $team));

    $this->assertDatabaseMissing('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('team invitations can be accepted', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'role' => TeamRole::Member,
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('invitations.accept', $invitation));

    $response->assertRedirect(route('dashboard'));
    $response->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Invitation accepted.']);

    expect($invitedUser->fresh()->belongsToTeam($team))->toBeTrue();
    expect($invitation->fresh()->accepted_at)->not->toBeNull();
});

test('team invitations can be declined by the invited user', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->delete(route('invitations.decline', $invitation));

    $response->assertRedirect(route('dashboard'));

    $this->assertDatabaseMissing('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('team invitations cannot be declined by uninvited user', function () {
    $owner = User::factory()->create();
    $uninvitedUser = User::factory()->create(['email' => 'uninvited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($uninvitedUser)
        ->delete(route('invitations.decline', $invitation));

    $response->assertSessionHasErrors('invitation');

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('accepted team invitations cannot be declined', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->accepted()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->delete(route('invitations.decline', $invitation));

    $response->assertSessionHasErrors('invitation');

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('team invitations cannot be accepted by uninvited user', function () {
    $owner = User::factory()->create();
    $uninvitedUser = User::factory()->create(['email' => 'uninvited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($uninvitedUser)
        ->get(route('invitations.accept', $invitation));

    $response->assertSessionHasErrors('invitation');

    expect($uninvitedUser->fresh()->belongsToTeam($team))->toBeFalse();
});

test('expired invitations cannot be accepted', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('invitations.accept', $invitation));

    $response->assertSessionHasErrors('invitation');

    expect($invitedUser->fresh()->belongsToTeam($team))->toBeFalse();
});
