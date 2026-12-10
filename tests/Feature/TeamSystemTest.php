<?php

use App\Features\Teams\Enums\ParameterCategory;
use App\Features\Teams\Enums\TeamRole;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access the team systems page', function () {
    $team = Team::factory()->create();

    $this->get(route('teams.systems.edit', $team))
        ->assertRedirect(route('login'));
});

test('unauthorized team members cannot access the team systems page', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Member->value]);

    $this->actingAs($user)
        ->get(route('teams.systems.edit', $team))
        ->assertForbidden();
});

test('non-member users cannot access the team systems page', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();

    $this->actingAs($user)
        ->get(route('teams.systems.edit', $team))
        ->assertForbidden();
});

test('authorized users can view the team systems page', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Test System',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Test Parameter',
        'category' => ParameterCategory::Online->value,
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get(route('teams.systems.edit', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('teams/Systems')
            ->where('team.id', $team->id)
            ->where('team.name', $team->name)
            ->has('parameterCategories', 5)
            ->has('monitoredSystems', 1)
            ->where('monitoredSystems.0.id', $system->id)
            ->where('monitoredSystems.0.name', 'Test System')
            ->has('monitoredSystems.0.parameters', 1)
            ->where('monitoredSystems.0.parameters.0.id', $parameter->id)
            ->where('monitoredSystems.0.parameters.0.name', 'Test Parameter')
            ->where('monitoredSystems.0.parameters.0.category', ParameterCategory::Online->value)
        );
});

test('authorized users can update team systems and parameters', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Old System Name',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Old Param Name',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $payload = [
        'systems' => [
            [
                'id' => $system->id,
                'name' => 'New System Name',
                'is_active' => false,
                'sort_order' => 10,
                'parameters' => [
                    [
                        'id' => $parameter->id,
                        'name' => 'New Param Name',
                        'code' => 'new_code',
                        'tag' => 'new_tag',
                        'category' => ParameterCategory::Lab->value,
                        'unit' => 'new_unit',
                        'decimals' => 3,
                        'sort_order' => 5,
                        'is_active' => false,
                        'alert_1_min' => 10.5,
                        'alert_1_max' => 20.0,
                        'alert_2_min' => null,
                        'alert_2_max' => null,
                        'alert_3_min' => null,
                        'alert_3_max' => null,
                        'alert_4_min' => null,
                        'alert_4_max' => null,
                    ],
                ],
            ],
        ],
    ];

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), $payload)
        ->assertRedirect();

    $this->assertDatabaseHas('monitored_systems', [
        'id' => $system->id,
        'name' => 'New System Name',
        'is_active' => false,
        'sort_order' => 10,
    ]);

    $this->assertDatabaseHas('parameters', [
        'id' => $parameter->id,
        'name' => 'New Param Name',
        'code' => 'new_code',
        'tag' => 'new_tag',
        'category' => ParameterCategory::Lab->value,
        'unit' => 'new_unit',
        'decimals' => 3,
        'sort_order' => 5,
        'is_active' => false,
        'alert_1_min' => 10.5,
        'alert_1_max' => 20.0,
    ]);
});

test('authorized users can clear a parameter category', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'category' => ParameterCategory::Portable->value,
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), [
            'systems' => [
                [
                    'id' => $system->id,
                    'name' => 'Sistema',
                    'is_active' => true,
                    'sort_order' => 1,
                    'parameters' => [
                        [
                            'id' => $parameter->id,
                            'name' => 'pH',
                            'code' => null,
                            'tag' => null,
                            'category' => null,
                            'unit' => null,
                            'decimals' => 2,
                            'sort_order' => 1,
                            'is_active' => true,
                            'alert_1_min' => null,
                            'alert_1_max' => null,
                            'alert_2_min' => null,
                            'alert_2_max' => null,
                            'alert_3_min' => null,
                            'alert_3_max' => null,
                            'alert_4_min' => null,
                            'alert_4_max' => null,
                        ],
                    ],
                ],
            ],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('parameters', [
        'id' => $parameter->id,
        'category' => null,
    ]);
});

test('updating team systems rejects invalid parameter categories', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), [
            'systems' => [
                [
                    'id' => $system->id,
                    'name' => 'Sistema',
                    'is_active' => true,
                    'sort_order' => 1,
                    'parameters' => [
                        [
                            'id' => $parameter->id,
                            'name' => 'pH',
                            'code' => null,
                            'tag' => null,
                            'category' => 'INVALID',
                            'unit' => null,
                            'decimals' => 2,
                            'sort_order' => 1,
                            'is_active' => true,
                            'alert_1_min' => null,
                            'alert_1_max' => null,
                            'alert_2_min' => null,
                            'alert_2_max' => null,
                            'alert_3_min' => null,
                            'alert_3_max' => null,
                            'alert_4_min' => null,
                            'alert_4_max' => null,
                        ],
                    ],
                ],
            ],
        ])
        ->assertSessionHasErrors(['systems.0.parameters.0.category']);
});

test('authorized users can create new systems and parameters', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $payload = [
        'systems' => [
            [
                'id' => null,
                'name' => 'Sistema Novo',
                'is_active' => true,
                'sort_order' => 1,
                'parameters' => [
                    [
                        'id' => null,
                        'name' => 'Temperatura',
                        'code' => null,
                        'tag' => 'TEMP-01',
                        'category' => ParameterCategory::Online->value,
                        'unit' => '°C',
                        'decimals' => 2,
                        'sort_order' => 1,
                        'is_active' => true,
                        'ewma_lambda' => 0.2,
                        'ewma_level' => 3,
                        'alert_1_min' => 10,
                        'alert_1_max' => 30,
                        'alert_2_min' => null,
                        'alert_2_max' => null,
                        'alert_3_min' => null,
                        'alert_3_max' => null,
                        'alert_4_min' => null,
                        'alert_4_max' => null,
                    ],
                    [
                        'id' => null,
                        'name' => 'Pressão',
                        'code' => null,
                        'tag' => 'PRES-01',
                        'category' => ParameterCategory::Operation->value,
                        'unit' => 'bar',
                        'decimals' => 1,
                        'sort_order' => 2,
                        'is_active' => false,
                        'ewma_lambda' => 0.3,
                        'ewma_level' => 2.5,
                        'alert_1_min' => null,
                        'alert_1_max' => null,
                        'alert_2_min' => null,
                        'alert_2_max' => null,
                        'alert_3_min' => null,
                        'alert_3_max' => null,
                        'alert_4_min' => null,
                        'alert_4_max' => null,
                    ],
                ],
            ],
        ],
    ];

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), $payload)
        ->assertRedirect();

    $system = MonitoredSystem::query()
        ->whereBelongsTo($team)
        ->where('name', 'Sistema Novo')
        ->first();

    expect($system)->not->toBeNull()
        ->and($system->is_active)->toBeTrue()
        ->and($system->sort_order)->toBe(1);

    $this->assertDatabaseHas('parameters', [
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Temperatura',
        'code' => null,
        'tag' => 'TEMP-01',
        'category' => ParameterCategory::Online->value,
        'unit' => '°C',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
        'ewma_lambda' => 0.2,
        'ewma_level' => 3.0,
        'alert_1_min' => 10.0,
        'alert_1_max' => 30.0,
    ]);

    $this->assertDatabaseHas('parameters', [
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Pressão',
        'code' => null,
        'tag' => 'PRES-01',
        'category' => ParameterCategory::Operation->value,
        'unit' => 'bar',
        'decimals' => 1,
        'sort_order' => 2,
        'is_active' => false,
        'ewma_lambda' => 0.3,
        'ewma_level' => 2.5,
    ]);
});

test('authorized users can add a new parameter to an existing system', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema Existente',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $existingParameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), [
            'systems' => [
                [
                    'id' => $system->id,
                    'name' => 'Sistema Existente',
                    'is_active' => true,
                    'sort_order' => 1,
                    'parameters' => [
                        [
                            'id' => $existingParameter->id,
                            'name' => 'pH',
                            'code' => null,
                            'tag' => null,
                            'category' => null,
                            'unit' => null,
                            'decimals' => 2,
                            'sort_order' => 1,
                            'is_active' => true,
                            'alert_1_min' => null,
                            'alert_1_max' => null,
                            'alert_2_min' => null,
                            'alert_2_max' => null,
                            'alert_3_min' => null,
                            'alert_3_max' => null,
                            'alert_4_min' => null,
                            'alert_4_max' => null,
                        ],
                        [
                            'id' => null,
                            'name' => 'Condutividade',
                            'code' => '',
                            'tag' => 'COND-01',
                            'category' => ParameterCategory::Lab->value,
                            'unit' => 'µS/cm',
                            'decimals' => 2,
                            'sort_order' => 2,
                            'is_active' => true,
                            'alert_1_min' => null,
                            'alert_1_max' => null,
                            'alert_2_min' => null,
                            'alert_2_max' => null,
                            'alert_3_min' => null,
                            'alert_3_max' => null,
                            'alert_4_min' => null,
                            'alert_4_max' => null,
                        ],
                    ],
                ],
            ],
        ])
        ->assertRedirect();

    expect(Parameter::query()->whereBelongsTo($system, 'monitoredSystem')->count())->toBe(2);

    $this->assertDatabaseHas('parameters', [
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Condutividade',
        'code' => null,
        'tag' => 'COND-01',
        'category' => ParameterCategory::Lab->value,
        'unit' => 'µS/cm',
        'sort_order' => 2,
        'ewma_lambda' => 0.2,
        'ewma_level' => 3.0,
    ]);
});

test('creating new systems and parameters requires names', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), [
            'systems' => [
                [
                    'id' => null,
                    'name' => '',
                    'is_active' => true,
                    'sort_order' => 1,
                    'parameters' => [
                        [
                            'id' => null,
                            'name' => '',
                            'decimals' => 2,
                            'sort_order' => 1,
                            'is_active' => true,
                        ],
                    ],
                ],
            ],
        ])
        ->assertSessionHasErrors(['systems.0.name', 'systems.0.parameters.0.name']);
});

test('updating team systems cannot modify systems belonging to another team', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $otherTeam = Team::factory()->create();
    $otherSystem = MonitoredSystem::query()->create([
        'team_id' => $otherTeam->id,
        'name' => 'Other Team System',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $this->actingAs($user)
        ->put(route('teams.systems.update', $team), [
            'systems' => [
                [
                    'id' => $otherSystem->id,
                    'name' => 'Hacked Name',
                    'is_active' => true,
                    'sort_order' => 1,
                    'parameters' => [],
                ],
            ],
        ])
        ->assertNotFound();

    $this->assertDatabaseHas('monitored_systems', [
        'id' => $otherSystem->id,
        'name' => 'Other Team System',
    ]);
});

test('authorized users can delete a monitored system and soft-delete its parameters', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema para Excluir',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Temperatura',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $otherSystem = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema Mantido',
        'is_active' => true,
        'sort_order' => 2,
    ]);

    $this->actingAs($user)
        ->delete(route('teams.systems.destroy', [$team, $system]))
        ->assertRedirect();

    $this->assertSoftDeleted('monitored_systems', ['id' => $system->id]);
    $this->assertSoftDeleted('parameters', ['id' => $parameter->id]);
    $this->assertDatabaseHas('monitored_systems', [
        'id' => $otherSystem->id,
        'deleted_at' => null,
    ]);

    $this->actingAs($user)
        ->get(route('teams.systems.edit', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('teams/Systems')
            ->has('monitoredSystems', 1)
            ->where('monitoredSystems.0.id', $otherSystem->id)
        );
});

test('authorized users can delete a single parameter without affecting its system or sibling parameters', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema Principal',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameterToDelete = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Parâmetro Removido',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $keptParameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Parâmetro Mantido',
        'decimals' => 2,
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->delete(route('teams.systems.parameters.destroy', [$team, $system, $parameterToDelete]))
        ->assertRedirect();

    $this->assertSoftDeleted('parameters', ['id' => $parameterToDelete->id]);
    $this->assertDatabaseHas('parameters', [
        'id' => $keptParameter->id,
        'deleted_at' => null,
    ]);
    $this->assertDatabaseHas('monitored_systems', [
        'id' => $system->id,
        'deleted_at' => null,
    ]);
});

test('deleting systems or parameters belonging to another team returns not found', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $otherTeam = Team::factory()->create();
    $otherSystem = MonitoredSystem::query()->create([
        'team_id' => $otherTeam->id,
        'name' => 'Other System',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $otherParameter = Parameter::query()->create([
        'team_id' => $otherTeam->id,
        'monitored_system_id' => $otherSystem->id,
        'name' => 'Other Param',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->delete(route('teams.systems.destroy', [$team, $otherSystem]))
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('teams.systems.parameters.destroy', [$team, $otherSystem, $otherParameter]))
        ->assertNotFound();

    $this->assertDatabaseHas('monitored_systems', [
        'id' => $otherSystem->id,
        'deleted_at' => null,
    ]);
    $this->assertDatabaseHas('parameters', [
        'id' => $otherParameter->id,
        'deleted_at' => null,
    ]);
});

test('deleting a parameter with a mismatched system returns not found', function () {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    $systemA = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema A',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $systemB = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema B',
        'is_active' => true,
        'sort_order' => 2,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemB->id,
        'name' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->delete(route('teams.systems.parameters.destroy', [$team, $systemA, $parameter]))
        ->assertNotFound();

    $this->assertDatabaseHas('parameters', [
        'id' => $parameter->id,
        'deleted_at' => null,
    ]);
});

test('unauthorized team members and guests cannot delete systems or parameters', function () {
    $member = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema Protegido',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $parameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Condutividade',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->delete(route('teams.systems.destroy', [$team, $system]))
        ->assertRedirect(route('login'));

    $this->delete(route('teams.systems.parameters.destroy', [$team, $system, $parameter]))
        ->assertRedirect(route('login'));

    $this->actingAs($member)
        ->delete(route('teams.systems.destroy', [$team, $system]))
        ->assertForbidden();

    $this->actingAs($member)
        ->delete(route('teams.systems.parameters.destroy', [$team, $system, $parameter]))
        ->assertForbidden();

    $this->assertDatabaseHas('monitored_systems', [
        'id' => $system->id,
        'deleted_at' => null,
    ]);
    $this->assertDatabaseHas('parameters', [
        'id' => $parameter->id,
        'deleted_at' => null,
    ]);
});
