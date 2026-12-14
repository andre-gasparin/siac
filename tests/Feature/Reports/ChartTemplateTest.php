<?php

use App\Features\Teams\Enums\ParameterCategory;
use App\Models\ChartTemplate;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\Team;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->members()->attach([$this->user->id], ['role' => 'admin']);

    $this->system = MonitoredSystem::create([
        'team_id' => $this->team->id,
        'name' => 'Sistema de Produção',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->systemTwo = MonitoredSystem::create([
        'team_id' => $this->team->id,
        'name' => 'Sistema Secundário',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $this->parameter1 = Parameter::create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'name' => 'pH Entrata',
        'unit' => 'pH',
        'category' => ParameterCategory::Online,
        'sort_order' => 1,
        'alert_1_min' => 6.5,
        'alert_1_max' => 8.5,
        'is_active' => true,
    ]);

    $this->parameter2 = Parameter::create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'name' => 'Vazão Principal',
        'unit' => 'm3/h',
        'category' => ParameterCategory::Operation,
        'sort_order' => 2,
        'alert_1_min' => 10,
        'alert_1_max' => 50,
        'is_active' => true,
    ]);

    $this->parameter3 = Parameter::create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->systemTwo->id,
        'name' => 'Sílica',
        'unit' => 'µg/L',
        'category' => ParameterCategory::Lab,
        'sort_order' => 1,
        'alert_1_min' => null,
        'alert_1_max' => 20,
        'is_active' => true,
    ]);
});

test('user can list team chart templates ordered by first series system order', function () {
    $templateSecondSystem = ChartTemplate::create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'name' => 'AAA Favorito Sistema Dois',
        'is_favorite' => true,
        'options' => ['height' => 340],
    ]);

    $templateSecondSystem->series()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->systemTwo->id,
        'parameter_id' => $this->parameter3->id,
        'axis' => 1,
        'sort_order' => 0,
        'label' => 'Sílica',
        'color' => '#2672ab',
        'options' => ['chart_type' => 'points'],
    ]);

    $templateFirstSystem = ChartTemplate::create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'name' => 'ZZZ Favorito Sistema Um',
        'is_favorite' => true,
        'options' => ['height' => 340],
    ]);

    $templateFirstSystem->series()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter1->id,
        'axis' => 1,
        'sort_order' => 0,
        'label' => 'pH Entrata',
        'color' => '#2563EB',
        'options' => [
            'chart_type' => 'line',
            'stroke_width' => 2,
            'show_points' => true,
            'show_values' => false,
        ],
    ]);

    $response = $this->actingAs($this->user)
        ->getJson(route('reports.chart-templates.index', ['current_team' => $this->team]));

    $response->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.id', $templateFirstSystem->id)
        ->assertJsonPath('0.name', 'ZZZ Favorito Sistema Um')
        ->assertJsonPath('0.version', 1)
        ->assertJsonPath('0.series.0.parameter_id', $this->parameter1->id)
        ->assertJsonPath('0.series.0.system_name', 'Sistema de Produção')
        ->assertJsonPath('0.series.0.category', 'ON')
        ->assertJsonPath('0.series.0.show_limits', true)
        ->assertJsonPath('0.series.0.min_val', 6.5)
        ->assertJsonPath('0.series.0.max_val', 8.5)
        ->assertJsonPath('1.id', $templateSecondSystem->id);
});

test('non-admin client member cannot access chart templates', function () {
    $client = User::factory()->create(['is_admin' => false]);
    $this->team->members()->attach([$client->id], ['role' => 'member']);

    $this->actingAs($client)
        ->getJson(route('reports.chart-templates.index', ['current_team' => $this->team]))
        ->assertForbidden();

    $this->actingAs($client)
        ->postJson(route('reports.chart-templates.store', ['current_team' => $this->team]), [
            'name' => 'Tentativa Cliente',
            'series' => [
                [
                    'parameter_id' => $this->parameter1->id,
                    'chart_type' => 'line',
                    'color' => '#2672ab',
                    'axis_position' => 'left',
                ],
            ],
        ])
        ->assertForbidden();
});

test('chart templates assign distinct palette colors when series have no saved color and preserve saved colors', function () {
    $template = ChartTemplate::create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'name' => 'Favorito Sem Cores',
        'is_favorite' => true,
    ]);

    $template->series()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter1->id,
        'axis' => 1,
        'sort_order' => 0,
        'label' => 'pH Entrata',
        'color' => null,
        'options' => ['chart_type' => 'line'],
    ]);

    $template->series()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter2->id,
        'axis' => 2,
        'sort_order' => 1,
        'label' => 'Vazão Principal',
        'color' => '#059669',
        'options' => ['chart_type' => 'line'],
    ]);

    $response = $this->actingAs($this->user)
        ->getJson(route('reports.chart-templates.index', ['current_team' => $this->team]));

    $response->assertOk()
        ->assertJsonPath('0.series.0.color', '#2563EB')
        ->assertJsonPath('0.series.1.color', '#059669');
});

test('user can store a new favorite chart template with three axes and points type', function () {
    $payload = [
        'name' => 'Novo Gráfico Favorito',
        'is_favorite' => true,
        'options' => [
            'height' => 350,
            'legend' => true,
            'x_density' => 'high',
            'y_density' => 'high',
            'show_x_time' => true,
            'fit_bars_to_axis' => true,
        ],
        'axes' => [
            'left' => ['min' => 5.0, 'max' => 10.0],
            'right' => ['min' => 0.0, 'max' => 60.0],
            'right2' => ['min' => 0.0, 'max' => 30.0],
        ],
        'series' => [
            [
                'parameter_id' => $this->parameter1->id,
                'label' => 'pH Entrata',
                'chart_type' => 'line',
                'color' => '#2672ab',
                'stroke_width' => 2,
                'axis_position' => 'left',
                'smooth' => true,
                'show_limits' => true,
                'show_points' => true,
                'show_values' => false,
            ],
            [
                'parameter_id' => $this->parameter2->id,
                'label' => 'Vazão Principal',
                'chart_type' => 'bar',
                'color' => '#d88b27',
                'stroke_width' => 3,
                'axis_position' => 'right',
                'smooth' => false,
                'show_limits' => false,
                'show_points' => false,
                'show_values' => true,
            ],
            [
                'parameter_id' => $this->parameter3->id,
                'label' => 'Sílica',
                'chart_type' => 'points',
                'color' => '#32a182',
                'stroke_width' => 2,
                'axis_position' => 'right2',
                'smooth' => false,
                'show_limits' => true,
                'show_points' => true,
                'show_values' => false,
            ],
        ],
    ];

    $response = $this->actingAs($this->user)
        ->postJson(route('reports.chart-templates.store', ['current_team' => $this->team]), $payload);

    $response->assertCreated()
        ->assertJsonPath('name', 'Novo Gráfico Favorito')
        ->assertJsonPath('is_favorite', true)
        ->assertJsonPath('version', 1)
        ->assertJsonPath('options.fit_bars_to_axis', true)
        ->assertJsonPath('axes.left.min', 5)
        ->assertJsonPath('axes.left.max', 10)
        ->assertJsonPath('axes.right.min', 0)
        ->assertJsonPath('axes.right.max', 60)
        ->assertJsonPath('axes.right2.min', 0)
        ->assertJsonPath('axes.right2.max', 30)
        ->assertJsonCount(3, 'series')
        ->assertJsonPath('series.0.show_limits', true)
        ->assertJsonPath('series.1.show_limits', false)
        ->assertJsonPath('series.2.axis_position', 'right2')
        ->assertJsonPath('series.2.chart_type', 'points');

    $this->assertDatabaseHas('chart_templates', [
        'team_id' => $this->team->id,
        'name' => 'Novo Gráfico Favorito',
        'version' => 1,
        'y1_min' => 5.0,
        'y1_max' => 10.0,
        'y2_min' => 0.0,
        'y2_max' => 60.0,
        'y3_min' => 0.0,
        'y3_max' => 30.0,
    ]);

    $this->assertDatabaseCount('chart_series', 3);
});

test('updating a favorite records version history, enforces optimistic concurrency, and allows non-destructive restore', function () {
    $template = ChartTemplate::create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'name' => 'Gráfico Versionado',
        'is_favorite' => true,
        'version' => 1,
    ]);

    $template->series()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter1->id,
        'axis' => 1,
        'sort_order' => 0,
        'label' => 'pH Entrata',
        'color' => '#2672ab',
        'options' => ['chart_type' => 'line'],
    ]);

    $payload = [
        'name' => 'Gráfico Versionado',
        'is_favorite' => true,
        'expected_version' => 1,
        'options' => ['height' => 400, 'legend' => false],
        'axes' => [
            'left' => ['min' => 2.5, 'max' => 80.5],
            'right' => ['min' => null, 'max' => null],
            'right2' => ['min' => null, 'max' => null],
        ],
        'series' => [
            [
                'parameter_id' => $this->parameter2->id,
                'label' => 'Vazão Atualizada',
                'chart_type' => 'bar',
                'color' => '#32a182',
                'stroke_width' => 2,
                'axis_position' => 'left',
            ],
        ],
    ];

    $updateResponse = $this->actingAs($this->user)
        ->putJson(route('reports.chart-templates.update', [
            'current_team' => $this->team,
            'chart_template' => $template->id,
        ]), $payload);

    $updateResponse->assertOk()
        ->assertJsonPath('version', 2)
        ->assertJsonPath('axes.left.min', 2.5)
        ->assertJsonPath('series.0.label', 'Vazão Atualizada');

    // Stale expected_version returns 409 Conflict
    $this->actingAs($this->user)
        ->putJson(route('reports.chart-templates.update', [
            'current_team' => $this->team,
            'chart_template' => $template->id,
        ]), $payload)
        ->assertConflict();

    // Check version history
    $historyResponse = $this->actingAs($this->user)
        ->getJson(route('reports.chart-templates.versions.index', [
            'current_team' => $this->team,
            'chart_template' => $template->id,
        ]));

    $historyResponse->assertOk()
        ->assertJsonPath('version', 2)
        ->assertJsonCount(1, 'versions')
        ->assertJsonPath('versions.0.version', 1);

    $versionId = $historyResponse->json('versions.0.id');

    // Restore version 1 -> creates version 3 and preserves version 2 in history
    $restoreResponse = $this->actingAs($this->user)
        ->postJson(route('reports.chart-templates.versions.restore', [
            'current_team' => $this->team,
            'chart_template' => $template->id,
            'version' => $versionId,
        ]));

    $restoreResponse->assertOk()
        ->assertJsonPath('version', 3)
        ->assertJsonPath('series.0.parameter_id', $this->parameter1->id);

    $this->assertDatabaseCount('chart_template_versions', 2);
});

test('user can soft-delete a favorite chart template with audit metadata', function () {
    $template = ChartTemplate::create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'name' => 'Gráfico Para Deletar',
        'is_favorite' => true,
    ]);

    $response = $this->actingAs($this->user)
        ->deleteJson(route('reports.chart-templates.destroy', [
            'current_team' => $this->team,
            'chart_template' => $template->id,
        ]));

    $response->assertNoContent();

    $this->assertSoftDeleted('chart_templates', [
        'id' => $template->id,
        'deleted_by' => $this->user->id,
    ]);
});
