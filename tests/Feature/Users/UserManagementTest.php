<?php

use App\Features\Teams\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('non-admin users are forbidden from accessing users management endpoints', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $regularUser = User::factory()->create(['is_admin' => false, 'current_team_id' => $team->id]);
    $team->members()->attach($regularUser, ['role' => TeamRole::Admin->value]);

    $otherUser = User::factory()->create();

    $this->actingAs($regularUser)
        ->get(route('users.index'))
        ->assertForbidden();

    $this->actingAs($regularUser)
        ->post(route('users.store'), [
            'name' => 'Blocked User',
            'email' => 'blocked@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
        ->assertForbidden();

    $this->actingAs($regularUser)
        ->patch(route('users.update', $otherUser), [
            'name' => 'Updated Name',
            'email' => $otherUser->email,
        ])
        ->assertForbidden();

    $this->actingAs($regularUser)
        ->delete(route('users.destroy', $otherUser))
        ->assertForbidden();
});

test('global admin can view all teams and filter users', function () {
    $admin = User::factory()->create(['is_admin' => true, 'name' => 'Admin Principal']);
    $activeTeam = Team::factory()->create(['name' => 'Empresa Alpha', 'is_active' => true]);
    $inactiveTeam = Team::factory()->create(['name' => 'Empresa Beta', 'is_active' => false]);

    $member = User::factory()->create(['name' => 'Maria Silva', 'email' => 'maria@alpha.test', 'is_admin' => false]);
    $activeTeam->members()->attach($member, ['role' => TeamRole::Admin->value]);

    $unassigned = User::factory()->create(['name' => 'Carlos Sem Time', 'email' => 'carlos@none.test', 'is_admin' => false]);
    $unassigned->teams()->detach();

    $expectedTeamCount = Team::query()->count();

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/Index')
            ->has('teams', $expectedTeamCount)
            ->has('users', 3)
            ->has('availableRoles', 3)
            ->where('summary.totalUsers', 3)
            ->where('summary.adminUsers', 1)
            ->where('summary.totalTeams', $expectedTeamCount)
            ->where('summary.withoutTeamUsers', 1)
        );

    $this->actingAs($admin)
        ->get(route('users.index', ['team' => (string) $activeTeam->id]))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users', 1)
            ->where('users.0.id', $member->id)
        );

    $this->actingAs($admin)
        ->get(route('users.index', ['team' => 'none', 'search' => 'Carlos']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users', 1)
            ->where('users.0.id', $unassigned->id)
        );

    $this->actingAs($admin)
        ->get(route('users.index', ['type' => 'admin']))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users', 1)
            ->where('users.0.id', $admin->id)
        );

    expect($inactiveTeam->is_active)->toBeFalse();
});

test('global admin can create a user with team memberships and roles', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $teamOne = Team::factory()->create(['name' => 'Unidade A', 'is_active' => true]);
    $teamTwo = Team::factory()->create(['name' => 'Unidade B', 'is_active' => true]);

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->post(route('users.store'), [
            'name' => 'Joao Operador',
            'email' => 'joao@empresa.test',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'is_admin' => false,
            'memberships' => [
                ['team_id' => $teamOne->id, 'role' => TeamRole::Admin->value],
                ['team_id' => $teamTwo->id, 'role' => TeamRole::Owner->value],
            ],
        ])
        ->assertRedirect(route('users.index'));

    $created = User::query()->where('email', 'joao@empresa.test')->firstOrFail();

    expect($created->name)->toBe('Joao Operador')
        ->and($created->is_admin)->toBeFalse()
        ->and($created->email_verified_at)->not->toBeNull()
        ->and($created->current_team_id)->toBe($teamOne->id)
        ->and(Hash::check('SecretPass123!', $created->password))->toBeTrue();

    $this->assertDatabaseHas('team_members', [
        'team_id' => $teamOne->id,
        'user_id' => $created->id,
        'role' => TeamRole::Admin->value,
    ]);

    $this->assertDatabaseHas('team_members', [
        'team_id' => $teamTwo->id,
        'user_id' => $created->id,
        'role' => TeamRole::Owner->value,
    ]);
});

test('global admin can update user details, optional password, admin flag, and team memberships', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $teamOne = Team::factory()->create(['name' => 'Unidade 1', 'is_active' => true]);
    $teamTwo = Team::factory()->create(['name' => 'Unidade 2', 'is_active' => true]);

    $target = User::factory()->create([
        'name' => 'Original Name',
        'email' => 'original@example.com',
        'is_admin' => false,
        'current_team_id' => $teamOne->id,
    ]);
    $teamOne->members()->attach($target, ['role' => TeamRole::Member->value]);
    $originalPasswordHash = $target->password;

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->patch(route('users.update', $target), [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
            'password' => '',
            'password_confirmation' => '',
            'is_admin' => false,
            'memberships' => [
                ['team_id' => $teamTwo->id, 'role' => TeamRole::Admin->value],
            ],
        ])
        ->assertRedirect(route('users.index'));

    $target->refresh();

    expect($target->name)->toBe('Updated Name')
        ->and($target->email)->toBe('updated@example.com')
        ->and($target->password)->toBe($originalPasswordHash)
        ->and($target->current_team_id)->toBe($teamTwo->id);

    $this->assertDatabaseMissing('team_members', [
        'team_id' => $teamOne->id,
        'user_id' => $target->id,
    ]);

    $this->assertDatabaseHas('team_members', [
        'team_id' => $teamTwo->id,
        'user_id' => $target->id,
        'role' => TeamRole::Admin->value,
    ]);
});

test('global admin cannot demote or delete themselves', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->patch(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'is_admin' => false,
            'memberships' => [],
        ])
        ->assertSessionHasErrors('is_admin');

    expect($admin->fresh()->is_admin)->toBeTrue();

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->delete(route('users.destroy', $admin))
        ->assertSessionHasErrors('user');

    $this->assertDatabaseHas('users', ['id' => $admin->id]);
});

test('global admin can delete another user', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $target = User::factory()->create(['is_admin' => false, 'current_team_id' => $team->id]);
    $team->members()->attach($target, ['role' => TeamRole::Member->value]);

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->delete(route('users.destroy', $target))
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseMissing('users', ['id' => $target->id]);
    $this->assertDatabaseMissing('team_members', ['user_id' => $target->id]);
});
