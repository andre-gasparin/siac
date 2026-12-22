<?php

use App\Features\Teams\Enums\ParameterCategory;
use App\Models\ChartTemplate;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Report;
use App\Models\ReportItem;
use App\Models\Team;
use App\Models\User;

test('report chart builder follows V29 three-column workflow with series selection, favorites, inspector, and active chart insertion', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $systemTwo = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Dois',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $systemOne = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Um',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $paramSecond = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemOne->id,
        'name' => 'Turbidez',
        'unit' => 'NTU',
        'category' => ParameterCategory::Online,
        'sort_order' => 2,
        'alert_1_min' => 0,
        'alert_1_max' => 5,
        'is_active' => true,
    ]);

    $paramFirst = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemOne->id,
        'name' => 'pH',
        'unit' => 'pH',
        'category' => ParameterCategory::Online,
        'sort_order' => 1,
        'alert_1_min' => 6.5,
        'alert_1_max' => 8.5,
        'is_active' => true,
    ]);

    $paramThird = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemTwo->id,
        'name' => 'Cloro Residual Livre',
        'unit' => 'mg/L',
        'category' => ParameterCategory::Lab,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemOne->id,
        'parameter_id' => $paramFirst->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 7.15,
        'source_type' => 'manual',
    ]);

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemOne->id,
        'parameter_id' => $paramSecond->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 1.8,
        'source_type' => 'manual',
    ]);

    $existingFavorite = ChartTemplate::create([
        'team_id' => $team->id,
        'user_id' => $admin->id,
        'name' => 'Água de Alimentação — pH e Turbidez',
        'is_favorite' => true,
        'version' => 1,
        'options' => ['height' => 350],
    ]);

    $existingFavorite->series()->createMany([
        [
            'team_id' => $team->id,
            'monitored_system_id' => $systemOne->id,
            'parameter_id' => $paramFirst->id,
            'axis' => 1,
            'sort_order' => 0,
            'label' => 'pH',
            'color' => '#2672ab',
            'options' => ['chart_type' => 'line', 'show_limits' => true],
        ],
        [
            'team_id' => $team->id,
            'monitored_system_id' => $systemOne->id,
            'parameter_id' => $paramSecond->id,
            'axis' => 2,
            'sort_order' => 1,
            'label' => 'Turbidez',
            'color' => '#d88b27',
            'options' => ['chart_type' => 'line', 'show_limits' => false],
        ],
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $report]))
        ->assertSee('Sistema Um')
        ->click('Sistema Um')
        ->assertPresent('[data-test="save-report"]')
        ->click('Novo gráfico')
        ->assertPresent('[data-test="chart-builder"]')
        ->assertAttribute('[data-test="library-tab-create"]', 'aria-selected', 'true')
        ->assertSee('Nenhum gráfico selecionado')
        ->assertPresent('[data-test="period-days-15"]')
        ->assertPresent('[data-test="catalog-system-toggle"]')
        ->assertAttribute('[data-test="catalog-system-group"]:nth-of-type(1) [data-test="catalog-system-toggle"]', 'aria-expanded', 'true')
        ->assertAttribute('[data-test="catalog-system-group"]:nth-of-type(2) [data-test="catalog-system-toggle"]', 'aria-expanded', 'false')
        ->assertPresent('[data-test="chart-parameter-option"]')
        ->click('[data-test="expand-all-systems"]')
        ->assertPresent('[data-test="chart-parameter-option"]')
        ->assertPresent('[data-test="add-parameter-btn"]')
        ->assertPresent('[data-test="replace-parameter-btn"]')
        ->click('Cloro Residual Livre')
        ->assertSeeIn('[data-test="selected-series-count"]', '0/6')
        ->click('[data-test="catalog-system-group"]:nth-of-type(2) [data-test="add-parameter-btn"]')
        ->assertSeeIn('[data-test="selected-series-count"]', '1/6')
        ->click('[data-test="expand-all-series"]')
        ->assertAttribute('[data-test="series-type-line"]', 'aria-pressed', 'true')
        ->click('[data-test="catalog-system-group"]:nth-of-type(1) [data-test="chart-parameter-option"]:first-of-type [data-test="add-parameter-btn"]')
        ->assertSeeIn('[data-test="selected-series-count"]', '2/6')
        ->click('[data-test="catalog-system-group"]:nth-of-type(1) [data-test="chart-parameter-option"]:nth-of-type(2) [data-test="replace-parameter-btn"]')
        ->assertSeeIn('[data-test="selected-series-count"]', '1/6')
        ->click('[data-test="collapse-all-systems"]')
        ->assertNotPresent('[data-test="chart-parameter-option"]')
        ->click('[data-test="library-tab-favorites"]')
        ->assertPresent('[data-test="favorites-list"]')
        ->assertSee('Água de Alimentação — pH e Turbidez')
        ->click('[data-test="favorite-option"]:first-of-type')
        ->assertSee('Sem alterações')
        ->assertCount('[data-test="chart-series-item"]', 2)
        ->click('[data-test="expand-all-series"]')
        ->assertPresent('[data-test="series-axis-right2"]')
        ->click('[data-test="chart-series-item"]:nth-of-type(2) [data-test="series-show-limits"]')
        ->assertSee('Alterações na configuração')
        ->assertPresent('[data-test="update-favorite-btn"]')
        ->clear('[data-test="chart-title"]')
        ->type('[data-test="chart-title"]', 'Gráfico V29 Salvo')
        ->click('[data-test="insert-chart-btn"]')
        ->assertSee('Gráfico V29 Salvo')
        ->assertPresent('[data-test="chart-drag-handle"]')
        ->assertPresent('[data-test="move-chart-up"]')
        ->assertPresent('[data-test="move-chart-down"]')
        ->assertPresent('[data-test="toggle-chart-collapse"]')
        ->assertPresent('[data-test="delete-report-chart"]')
        ->click('[data-test="save-report"]')
        ->assertNotPresent('[data-test="save-report"]')
        ->assertPresent('[data-report-chart-node]')
        ->assertPresent('[data-test="toggle-preview-chart-collapse"]')
        ->assertAttribute('[data-test="toggle-preview-chart-collapse"]', 'aria-expanded', 'true')
        ->assertSee('Gráfico V29 Salvo')
        ->assertNoJavaScriptErrors();
});

test('chart builder axis inputs preserve small comma-decimal values like 0,00001 while typing', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Silício',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $parameter = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Sílica',
        'unit' => 'µg/l SiO2',
        'category' => ParameterCategory::Online,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'parameter_id' => $parameter->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 0.00005,
        'source_type' => 'manual',
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório Sílica',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $this->actingAs($admin);

    visit(route('reports.show', [$team, $report]))
        ->assertSee('Sistema Silício')
        ->click('Sistema Silício')
        ->click('Novo gráfico')
        ->assertPresent('[data-test="chart-builder"]')
        ->click('[data-test="catalog-system-group"]:first-of-type [data-test="add-parameter-btn"]')
        ->click('[data-test="inspector-tab-axis"]')
        ->assertPresent('[data-test="axis-left-min"]')
        ->typeSlowly('[data-test="axis-left-min"]', '0,00001', 20)
        ->assertValue('[data-test="axis-left-min"]', '0,00001')
        ->typeSlowly('[data-test="axis-left-max"]', '0,0001', 20)
        ->assertValue('[data-test="axis-left-max"]', '0,0001')
        ->assertValue('[data-test="axis-left-min"]', '0,00001')
        ->assertPresent('[data-test="reset-axis-left"]')
        ->click('[data-test="reset-axis-left"]')
        ->assertValue('[data-test="axis-left-min"]', '')
        ->assertValue('[data-test="axis-left-max"]', '')
        ->assertNoJavaScriptErrors();
});

test('chart node header shows selected period with yellow-to-blue refresh status and Expandir/Ocultar labels', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Caldeira',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $parameter = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Condutividade',
        'unit' => 'µS/cm',
        'category' => ParameterCategory::Online,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'parameter_id' => $parameter->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 120.5,
        'source_type' => 'manual',
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $chartAttrs = [
        'id' => 'chart-period-status-1',
        'title' => 'Condutividade Caldeira',
        'height' => 300,
        'startDate' => '2026-07-25',
        'endDate' => '2026-08-03',
        'teamSlug' => $team->slug,
        'series' => [[
            'parameter_id' => $parameter->id,
            'label' => 'Condutividade',
            'chart_type' => 'line',
            'color' => '#2672ab',
            'stroke_width' => 2,
            'axis_position' => 'left',
            'min_val' => null,
            'max_val' => null,
            'show_points' => true,
            'show_values' => false,
        ]],
    ];

    $encodedConfig = htmlspecialchars((string) json_encode($chartAttrs), ENT_QUOTES, 'UTF-8');

    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<div data-report-chart="chart-period-status-1" data-chart-id="chart-period-status-1" data-chart-config="'.$encodedConfig.'">Gráfico: Condutividade Caldeira</div>',
        'metadata' => [
            'editor' => [
                'schema_version' => 1,
                'document' => [
                    'type' => 'doc',
                    'content' => [
                        [
                            'type' => 'reportChart',
                            'attrs' => $chartAttrs,
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $report]))
        ->assertSee('Sistema Caldeira')
        ->click('[data-test="edit-system-comment"]')
        ->assertPresent('[data-test="toggle-chart-collapse"]')
        ->assertAttribute('[data-test="toggle-chart-collapse"]', 'aria-expanded', 'false')
        ->assertSeeIn('[data-test="toggle-chart-collapse"]', 'Expandir')
        ->assertPresent('[data-test="update-chart-period"]')
        ->assertSeeIn('[data-test="update-chart-period"]', '10 dias')
        ->assertAttribute('[data-test="update-chart-period"]', 'data-chart-period-status', 'outdated');

    expect($page->attribute('[data-test="update-chart-period"]', 'class'))
        ->toContain('bg-amber-100');

    // Expand and collapse toggles text between Expandir and Ocultar
    $page->click('[data-test="toggle-chart-collapse"]')
        ->assertAttribute('[data-test="toggle-chart-collapse"]', 'aria-expanded', 'true')
        ->assertSeeIn('[data-test="toggle-chart-collapse"]', 'Ocultar')
        ->click('[data-test="toggle-chart-collapse"]')
        ->assertAttribute('[data-test="toggle-chart-collapse"]', 'aria-expanded', 'false')
        ->assertSeeIn('[data-test="toggle-chart-collapse"]', 'Expandir');

    // Selecting a period updates label and switches button from yellow to blue
    $page->click('[data-test="update-chart-period"]')
        ->assertPresent('[data-test="chart-period-popover"]')
        ->click('[data-test="quick-chart-period-15"]')
        ->assertSeeIn('[data-test="update-chart-period"]', '15 dias')
        ->assertAttribute('[data-test="update-chart-period"]', 'data-chart-period-status', 'updated');

    expect($page->attribute('[data-test="update-chart-period"]', 'class'))
        ->toContain('bg-blue-50');

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
