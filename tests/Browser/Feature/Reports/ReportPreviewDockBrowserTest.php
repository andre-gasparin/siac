<?php

use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Report;
use App\Models\ReportItem;
use App\Models\Team;
use App\Models\User;

test('report preview keeps header sticky and automatically collapses and expands tools on scroll', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $report = Report::query()->create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório Diário 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    foreach (range(1, 6) as $index) {
        $system = MonitoredSystem::query()->create([
            'team_id' => $team->id,
            'name' => "Sistema Monitorado {$index}",
            'sort_order' => $index,
            'is_active' => true,
        ]);

        foreach (range(1, 4) as $paramIndex) {
            $parameter = Parameter::query()->create([
                'team_id' => $team->id,
                'monitored_system_id' => $system->id,
                'name' => "Parâmetro {$index}-{$paramIndex}",
                'unit' => 'mg/L',
                'decimals' => 2,
                'sort_order' => $paramIndex,
                'is_active' => true,
            ]);

            ParameterValue::query()->create([
                'team_id' => $team->id,
                'monitored_system_id' => $system->id,
                'parameter_id' => $parameter->id,
                'measured_at' => '2026-08-04 08:00:00',
                'measured_date' => '2026-08-04',
                'value' => 3.5 + $paramIndex,
                'source_type' => 'manual',
            ]);
        }

        ReportItem::query()->create([
            'team_id' => $team->id,
            'report_id' => $report->id,
            'monitored_system_id' => $system->id,
            'date_reference' => '2026-08-04',
            'show_data_results' => true,
            'comment' => "<p>Consideração técnica detalhada do sistema {$index}.</p>",
        ]);
    }

    $this->actingAs($admin);

    $toggle = '[data-test="report-tools-toggle"]';
    $content = '[data-test="report-tools-content"]';
    $header = '[data-test="report-header"]';

    $page = visit(route('reports.preview', [$team, $report]))
        ->on()
        ->desktop()
        ->assertSee('Relatório de Controle Químico')
        ->assertSee('Em elaboração')
        ->assertAriaAttribute($toggle, 'expanded', 'true')
        ->assertSeeIn($toggle, 'Recolher')
        ->assertVisible($content);

    $page->script('window.scrollTo(0, 900);');

    $page->assertAriaAttribute($toggle, 'expanded', 'false')
        ->assertSeeIn($toggle, 'Expandir')
        ->assertScript("document.querySelector('{$content}').style.display === 'none'", true)
        ->assertScript("(() => { const rect = document.querySelector('{$header}').getBoundingClientRect(); return rect.top >= 0 && rect.top <= 24; })()", true);

    $page->script('window.scrollTo(0, 0);');

    $page->assertAriaAttribute($toggle, 'expanded', 'true')
        ->assertSeeIn($toggle, 'Recolher')
        ->assertVisible($content)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
