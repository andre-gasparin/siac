<?php

use App\Features\LegacyImports\Services\LegacySiacClient;
use App\Models\CalculationRule;
use App\Models\LegacyParameterMapping;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('inertia.ssr.enabled', false);
    config()->set('services.legacy_siac', [
        'base_url' => 'https://legacy.siac.test/apiv1.php',
        'username' => 'legacy-user',
        'password' => 'legacy-pass',
        'timezone' => 'America/Sao_Paulo',
        'timeout' => 15,
    ]);

    Http::preventStrayRequests();
});

test('non-admin users are forbidden from all legacy import endpoints', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $user = User::factory()->create(['is_admin' => false, 'current_team_id' => $team->id]);

    $this->actingAs($user)
        ->get(route('legacy-imports.index', $team))
        ->assertForbidden();

    $this->actingAs($user)
        ->getJson(route('legacy-imports.legacy-units', $team))
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson(route('legacy-imports.mapping.load', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson(route('legacy-imports.mapping.save', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'mappings' => [],
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson(route('legacy-imports.chunk', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'date_from' => '2026-12-20',
            'date_to' => '2026-12-21',
            'date_field' => 'date',
            'conflict_strategy' => 'skip',
            'page' => 1,
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson(route('legacy-imports.recalculate', $team), [
            'team_id' => $team->id,
            'parameter_ids' => [],
            'timestamps' => [],
        ])
        ->assertForbidden();
});

test('admin can open legacy import page and load paginated legacy companies with basic auth', function () {
    $team = Team::factory()->create(['name' => 'Suzano - Un. Suzano', 'is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    Http::fake([
        'https://legacy.siac.test/apiv1.php*' => function (HttpClientRequest $request) {
            expect($request->hasHeader('Authorization'))->toBeTrue();

            $page = (int) ($request->data()['page'] ?? 1);

            if ($page === 1) {
                return Http::response([
                    'page' => 1,
                    'limit' => 100,
                    'total_items' => 2,
                    'total_pages' => 2,
                    'data' => [
                        ['id' => 10, 'name' => 'Suzano - Un. Suzano', 'active' => 'Y'],
                    ],
                ]);
            }

            return Http::response([
                'page' => 2,
                'limit' => 100,
                'total_items' => 2,
                'total_pages' => 2,
                'data' => [
                    ['id' => 3, 'name' => 'Klabin - Un. Puma I', 'active' => 'Y'],
                ],
            ]);
        },
    ]);

    $this->actingAs($admin)
        ->get(route('legacy-imports.index', $team))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('legacy-imports/Index')
            ->where('isConfigured', true)
            ->where('currentTeam.id', $team->id));

    $response = $this->actingAs($admin)
        ->getJson(route('legacy-imports.legacy-units', $team))
        ->assertSuccessful();

    expect($response->json('units'))->toHaveCount(2);
    expect($response->json('units.0.name'))->toBe('Klabin - Un. Puma I');
    expect($response->json('units.1.name'))->toBe('Suzano - Un. Suzano');
});

test('legacy api errors return 502 with readable message and empty parameter response is handled safely', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    Http::fake([
        'https://legacy.siac.test/apiv1.php*SystemUnitApi*' => Http::response(['error' => 'unauthorized'], 401),
        'https://legacy.siac.test/apiv1.php*ParameterApi*' => Http::response([
            'page' => 1,
            'limit' => 100,
            'total_items' => 0,
            'total_pages' => 0,
        ]),
    ]);

    $this->actingAs($admin)
        ->getJson(route('legacy-imports.legacy-units', $team))
        ->assertStatus(502)
        ->assertJsonPath('message', 'Falha de autenticação (401) na API do sIAc legado. Verifique usuário e senha configurados.');

    $client = app(LegacySiacClient::class);
    expect($client->listParameters(10))->toBe([]);
});

test('loadMapping auto-matches by tag and name while prioritizing saved mappings', function () {
    $team = Team::factory()->create(['name' => 'Suzano - Un. Suzano', 'is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    $system = MonitoredSystem::create(['team_id' => $team->id, 'name' => 'Caldeira 01']);
    $paramPh = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'tag' => 'PH_C1',
        'unit' => 'pH',
    ]);
    $paramCond = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Condutividade',
        'unit' => 'uS/cm',
    ]);
    $paramOverride = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Destino Personalizado',
    ]);

    LegacyParameterMapping::create([
        'team_id' => $team->id,
        'legacy_system_unit_id' => 10,
        'legacy_parameter_id' => 'uuid-saved',
        'parameter_id' => $paramOverride->id,
        'updated_by' => $admin->id,
    ]);
    LegacyParameterMapping::create([
        'team_id' => $team->id,
        'legacy_system_unit_id' => 10,
        'legacy_parameter_id' => 'uuid-ignored',
        'parameter_id' => null,
        'updated_by' => $admin->id,
    ]);

    Http::fake([
        'https://legacy.siac.test/apiv1.php*SystemApi*' => Http::response([
            'page' => 1,
            'limit' => 100,
            'total_items' => 1,
            'total_pages' => 1,
            'data' => [
                ['id' => 'sys-1', 'name' => 'Caldeira 01'],
            ],
        ]),
        'https://legacy.siac.test/apiv1.php*ParameterApi*' => Http::response([
            'page' => 1,
            'limit' => 100,
            'total_items' => 5,
            'total_pages' => 1,
            'data' => [
                ['id' => 'uuid-tag', 'system_id' => 'sys-1', 'name' => 'pH Diferente', 'tag' => 'PH_C1', 'unit' => 'pH', 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'uuid-name', 'system_id' => 'sys-1', 'name' => 'Condutividade', 'tag' => null, 'unit' => 'uS/cm', 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'uuid-saved', 'system_id' => 'sys-1', 'name' => 'Qualquer', 'tag' => null, 'unit' => null, 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'uuid-ignored', 'system_id' => 'sys-1', 'name' => 'pH', 'tag' => 'PH_C1', 'unit' => 'pH', 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'uuid-unmapped', 'system_id' => 'sys-1', 'name' => 'Inexistente', 'tag' => null, 'unit' => null, 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'uuid-deleted', 'system_id' => 'sys-1', 'name' => 'Excluido', 'tag' => null, 'unit' => null, 'active' => 'N', 'deleted_at' => '2026-01-01 00:00:00'],
            ],
        ]),
    ]);

    $response = $this->actingAs($admin)
        ->postJson(route('legacy-imports.mapping.load', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
        ])
        ->assertSuccessful();

    $itemsById = collect($response->json('items'))->keyBy('legacy_parameter_id');

    expect($itemsById)->toHaveCount(5);
    expect($itemsById['uuid-tag']['parameter_id'])->toBe($paramPh->id);
    expect($itemsById['uuid-tag']['match_source'])->toBe('auto_tag');
    expect($itemsById['uuid-name']['parameter_id'])->toBe($paramCond->id);
    expect($itemsById['uuid-name']['match_source'])->toBe('auto_name');
    expect($itemsById['uuid-saved']['parameter_id'])->toBe($paramOverride->id);
    expect($itemsById['uuid-saved']['match_source'])->toBe('saved');
    expect($itemsById['uuid-ignored']['parameter_id'])->toBeNull();
    expect($itemsById['uuid-ignored']['match_source'])->toBe('saved_ignored');
    expect($itemsById['uuid-unmapped']['parameter_id'])->toBeNull();
    expect($itemsById['uuid-unmapped']['match_source'])->toBe('unmapped');
});

test('saveMapping persists mappings and blocks parameters from another team', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $otherTeam = Team::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    $system = MonitoredSystem::create(['team_id' => $team->id, 'name' => 'ETA']);
    $param = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $system->id, 'name' => 'Turbidez']);

    $otherSystem = MonitoredSystem::create(['team_id' => $otherTeam->id, 'name' => 'Outra']);
    $otherParam = Parameter::create(['team_id' => $otherTeam->id, 'monitored_system_id' => $otherSystem->id, 'name' => 'Outro']);

    $this->actingAs($admin)
        ->postJson(route('legacy-imports.mapping.save', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'mappings' => [
                ['legacy_parameter_id' => 'uuid-1', 'parameter_id' => $otherParam->id],
            ],
        ])
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson(route('legacy-imports.mapping.save', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'mappings' => [
                ['legacy_parameter_id' => 'uuid-1', 'parameter_id' => $param->id, 'is_enabled' => true],
                ['legacy_parameter_id' => 'uuid-disabled', 'parameter_id' => $param->id, 'is_enabled' => false],
                ['legacy_parameter_id' => 'uuid-2', 'parameter_id' => null, 'is_enabled' => false],
            ],
        ])
        ->assertSuccessful()
        ->assertJson([
            'saved_count' => 3,
            'mapped_count' => 2,
            'enabled_count' => 1,
            'ignored_count' => 1,
        ]);

    expect(LegacyParameterMapping::query()->where('team_id', $team->id)->count())->toBe(3);
    expect(LegacyParameterMapping::query()->where('legacy_parameter_id', 'uuid-disabled')->firstOrFail()->is_enabled)->toBeFalse();
});

test('importChunk validates max 1 month date span, converts BRT to UTC, respects conflict strategy, and recalculates', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    $system = MonitoredSystem::create(['team_id' => $team->id, 'name' => 'Torre']);
    $primary = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $system->id, 'name' => 'Cond. Recirculação']);
    $secondary = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $system->id, 'name' => 'Cond. Reposição']);
    $derived = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $system->id, 'name' => 'Ciclo']);

    CalculationRule::create([
        'team_id' => $team->id,
        'name' => 'Ciclo Torre',
        'type' => 'cycle',
        'primary_parameter_id' => $primary->id,
        'secondary_parameter_id' => $secondary->id,
        'destination_parameter_id' => $derived->id,
    ]);

    LegacyParameterMapping::create([
        'team_id' => $team->id,
        'legacy_system_unit_id' => 10,
        'legacy_parameter_id' => 'uuid-primary',
        'parameter_id' => $primary->id,
    ]);
    LegacyParameterMapping::create([
        'team_id' => $team->id,
        'legacy_system_unit_id' => 10,
        'legacy_parameter_id' => 'uuid-secondary',
        'parameter_id' => $secondary->id,
        'is_enabled' => true,
    ]);
    LegacyParameterMapping::create([
        'team_id' => $team->id,
        'legacy_system_unit_id' => 10,
        'legacy_parameter_id' => 'uuid-disabled-param',
        'parameter_id' => $derived->id,
        'is_enabled' => false,
    ]);

    // Pre-existing value at 2026-12-21 22:30:00 BRT == 2026-12-22 01:30:00 UTC
    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'parameter_id' => $primary->id,
        'measured_at' => '2026-12-22 01:30:00',
        'measured_date' => '2026-12-21',
        'value' => 100.0,
        'source_type' => 'manual',
    ]);

    // Reject date range longer than 31 days
    $this->actingAs($admin)
        ->postJson(route('legacy-imports.chunk', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'date_from' => '2026-11-01',
            'date_to' => '2026-12-15',
            'date_field' => 'date',
            'conflict_strategy' => 'skip',
            'page' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['date_to']);

    Http::fake([
        'https://legacy.siac.test/apiv1.php*ParameterValueApi*' => Http::response([
            'page' => 1,
            'limit' => 50,
            'total_items' => 4,
            'total_pages' => 1,
            'data' => [
                ['id' => 'v1', 'date' => '2026-12-21 22:30:00', 'parameter_id' => 'uuid-primary', 'value' => 200.0],
                ['id' => 'v2', 'date' => '2026-12-21 22:30:00', 'parameter_id' => 'uuid-secondary', 'value' => 50.0],
                ['id' => 'v3', 'date' => '2026-12-21 22:30:00', 'parameter_id' => 'uuid-other-company', 'value' => 999.0],
                ['id' => 'v4', 'date' => '2026-12-21 22:30:00', 'parameter_id' => 'uuid-disabled-param', 'value' => 777.0],
            ],
        ]),
    ]);

    // 1) Skip strategy keeps existing 100.0, inserts secondary 50.0, ignores other company
    $skipRes = $this->actingAs($admin)
        ->postJson(route('legacy-imports.chunk', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'date_from' => '2026-12-21',
            'date_to' => '2026-12-21',
            'date_field' => 'date',
            'conflict_strategy' => 'skip',
            'page' => 1,
            'limit' => 50,
        ])
        ->assertSuccessful();

    expect($skipRes->json('stats.created'))->toBe(1);
    expect($skipRes->json('stats.skipped_existing'))->toBe(1);
    expect($skipRes->json('stats.ignored_unmapped'))->toBe(2);
    expect($skipRes->json('has_more'))->toBeFalse();

    $primaryValue = ParameterValue::query()
        ->where('parameter_id', $primary->id)
        ->where('measured_at', '2026-12-22 01:30:00')
        ->firstOrFail();
    expect($primaryValue->value)->toBe(100.0);

    $secondaryValue = ParameterValue::query()
        ->where('parameter_id', $secondary->id)
        ->where('measured_at', '2026-12-22 01:30:00')
        ->firstOrFail();
    expect($secondaryValue->value)->toBe(50.0);
    expect($secondaryValue->measured_date->format('Y-m-d'))->toBe('2026-12-21');
    expect($secondaryValue->source_type)->toBe('legacy_api');

    // 2) Overwrite strategy updates existing 100.0 -> 200.0
    $overwriteRes = $this->actingAs($admin)
        ->postJson(route('legacy-imports.chunk', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'date_from' => '2026-12-21',
            'date_to' => '2026-12-21',
            'date_field' => 'date',
            'conflict_strategy' => 'overwrite',
            'page' => 1,
            'limit' => 50,
        ])
        ->assertSuccessful();

    expect($overwriteRes->json('stats.updated'))->toBe(2);
    expect($primaryValue->fresh()->value)->toBe(200.0);
    expect($primaryValue->fresh()->source_type)->toBe('legacy_api');

    // 3) Recalculate computes Cycle = 200 / 50 = 4.0
    $this->actingAs($admin)
        ->postJson(route('legacy-imports.recalculate', $team), [
            'team_id' => $team->id,
            'parameter_ids' => $overwriteRes->json('affected_parameter_ids'),
            'timestamps' => $overwriteRes->json('affected_timestamps'),
        ])
        ->assertSuccessful()
        ->assertJsonPath('calculations.created', 1);

    $derivedValue = ParameterValue::query()
        ->where('parameter_id', $derived->id)
        ->where('measured_at', '2026-12-22 01:30:00')
        ->first();

    expect($derivedValue)->not->toBeNull();
    expect($derivedValue->value)->toBe(4.0);
});

test('loadMapping orders systems and parameters following the current system sort_order', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    // System Z has sort_order=1 (should appear FIRST), System A has sort_order=2 (should appear SECOND)
    $sysFirst = MonitoredSystem::create(['team_id' => $team->id, 'name' => 'Sistema Z', 'sort_order' => 1]);
    $sysSecond = MonitoredSystem::create(['team_id' => $team->id, 'name' => 'Sistema A', 'sort_order' => 2]);

    $pZ2 = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $sysFirst->id, 'name' => 'Alpha', 'sort_order' => 2]);
    $pZ1 = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $sysFirst->id, 'name' => 'Zeta', 'sort_order' => 1]);
    $pA1 = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $sysSecond->id, 'name' => 'Beta', 'sort_order' => 1]);

    Http::fake([
        'https://legacy.siac.test/apiv1.php*SystemApi*' => Http::response([
            'page' => 1,
            'limit' => 100,
            'total_items' => 2,
            'total_pages' => 1,
            'data' => [
                ['id' => 'leg-a', 'name' => 'Sistema A'],
                ['id' => 'leg-z', 'name' => 'Sistema Z'],
            ],
        ]),
        'https://legacy.siac.test/apiv1.php*ParameterApi*' => Http::response([
            'page' => 1,
            'limit' => 100,
            'total_items' => 3,
            'total_pages' => 1,
            'data' => [
                ['id' => 'u-beta', 'system_id' => 'leg-a', 'name' => 'Beta', 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'u-alpha', 'system_id' => 'leg-z', 'name' => 'Alpha', 'active' => 'Y', 'deleted_at' => null],
                ['id' => 'u-zeta', 'system_id' => 'leg-z', 'name' => 'Zeta', 'active' => 'Y', 'deleted_at' => null],
            ],
        ]),
    ]);

    $response = $this->actingAs($admin)
        ->postJson(route('legacy-imports.mapping.load', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
        ])
        ->assertSuccessful();

    expect(collect($response->json('items'))->pluck('parameter_id')->all())
        ->toBe([$pZ1->id, $pZ2->id, $pA1->id]);

    expect(collect($response->json('target_parameters'))->pluck('id')->all())
        ->toBe([$pZ1->id, $pZ2->id, $pA1->id]);
});

test('importChunk supports direct legacy_parameter_id filtering and recalculate short-circuits without rules', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['is_admin' => true, 'current_team_id' => $team->id]);

    $system = MonitoredSystem::create(['team_id' => $team->id, 'name' => 'ETA']);
    $param = Parameter::create(['team_id' => $team->id, 'monitored_system_id' => $system->id, 'name' => 'pH']);

    LegacyParameterMapping::create([
        'team_id' => $team->id,
        'legacy_system_unit_id' => 10,
        'legacy_parameter_id' => 'uuid-only-one',
        'parameter_id' => $param->id,
        'is_enabled' => true,
    ]);

    Http::fake([
        'https://legacy.siac.test/apiv1.php*ParameterValueApi*' => function (HttpClientRequest $request) {
            expect($request->data()['parameter_id'] ?? null)->toBe('uuid-only-one');

            return Http::response([
                'page' => 1,
                'limit' => 100,
                'total_items' => 1,
                'total_pages' => 1,
                'data' => [
                    ['id' => 'v-single', 'date' => '2026-12-21 10:00:00', 'parameter_id' => 'uuid-only-one', 'value' => 7.25],
                ],
            ]);
        },
    ]);

    $res = $this->actingAs($admin)
        ->postJson(route('legacy-imports.chunk', $team), [
            'legacy_system_unit_id' => 10,
            'team_id' => $team->id,
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-21',
            'date_field' => 'date',
            'conflict_strategy' => 'skip',
            'page' => 1,
            'limit' => 100,
            'legacy_parameter_id' => 'uuid-only-one',
        ])
        ->assertSuccessful();

    expect($res->json('stats.created'))->toBe(1);

    $this->actingAs($admin)
        ->postJson(route('legacy-imports.recalculate', $team), [
            'team_id' => $team->id,
            'parameter_ids' => $res->json('affected_parameter_ids'),
            'timestamps' => $res->json('affected_timestamps'),
        ])
        ->assertSuccessful()
        ->assertJson([
            'calculations' => [
                'created' => 0,
                'updated' => 0,
                'removed' => 0,
            ],
        ]);
});
