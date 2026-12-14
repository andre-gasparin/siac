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

test('report preview hides tags by default with tooltip icon and renders switch sliders in view options', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $report = Report::query()->create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório Diário TAGs 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Caldeira Principal',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $taggedParameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'tag' => 'PH-CALD-01',
        'unit' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $untaggedParameter = Parameter::query()->create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Temperatura',
        'tag' => null,
        'code' => null,
        'unit' => '°C',
        'decimals' => 1,
        'sort_order' => 2,
        'is_active' => true,
    ]);

    foreach ([[$taggedParameter, 9.8], [$untaggedParameter, 85.4]] as [$parameter, $value]) {
        ParameterValue::query()->create([
            'team_id' => $team->id,
            'monitored_system_id' => $system->id,
            'parameter_id' => $parameter->id,
            'measured_at' => '2026-08-04 08:00:00',
            'measured_date' => '2026-08-04',
            'value' => $value,
            'source_type' => 'manual',
        ]);
    }

    ReportItem::query()->create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração técnica da caldeira.</p>',
    ]);

    $this->actingAs($admin);

    $viewOptionsTrigger = '[data-test="view-options-trigger"]';
    $viewOptionsMenu = '[data-test="view-options-menu"]';
    $showTagsSwitch = '[data-test="toggle-show-tags"]';
    $tagIcon = '[data-test="parameter-tag-icon"]';
    $tagRow = '[data-test="parameter-tag-row"]';

    $page = visit(route('reports.preview', [$team, $report]))
        ->on()
        ->desktop()
        ->assertSee('Caldeira Principal')
        ->assertDontSee('TAG: PH-CALD-01')
        ->assertScript("document.querySelectorAll('{$tagRow}').length", 0)
        ->assertScript("document.querySelectorAll('{$tagIcon}').length", 1)
        ->assertAttribute($tagIcon, 'aria-label', 'TAG: PH-CALD-01');

    $page->hover($tagIcon)
        ->assertSee('TAG: PH-CALD-01');

    $page->click($viewOptionsTrigger)
        ->assertVisible($viewOptionsMenu)
        ->assertScript("document.querySelectorAll('{$viewOptionsMenu} input[type=\"checkbox\"]').length", 0)
        ->assertScript("document.querySelectorAll('{$viewOptionsMenu} button[role=\"switch\"]').length", 8)
        ->assertAriaAttribute($showTagsSwitch, 'checked', 'false')
        ->assertAriaAttribute('[data-test="toggle-show-mean"]', 'checked', 'true')
        ->assertAriaAttribute('[data-test="toggle-show-charts"]', 'checked', 'true')
        ->assertAriaAttribute('[data-test="toggle-category-ON"]', 'checked', 'true');

    $page->click($showTagsSwitch)
        ->assertAriaAttribute($showTagsSwitch, 'checked', 'true')
        ->assertScript("document.querySelectorAll('{$tagRow}').length", 2)
        ->assertScript("document.querySelectorAll('{$tagIcon}').length", 0)
        ->assertSeeIn($tagRow, 'PH-CALD-01');

    $page->click('[data-test="reset-view-preferences"]')
        ->assertScript("document.querySelectorAll('{$tagRow}').length", 0)
        ->assertScript("document.querySelectorAll('{$tagIcon}').length", 1);

    $page->click($viewOptionsTrigger)
        ->assertAriaAttribute($showTagsSwitch, 'checked', 'false')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('report preview view options menu always fits inside the viewport using its own scroll', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $report = Report::query()->create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório Viewport Menu 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Sistema Compacto',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    ReportItem::query()->create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração técnica.</p>',
    ]);

    $this->actingAs($admin);

    $viewOptionsTrigger = '[data-test="view-options-trigger"]';
    $viewOptionsMenu = '[data-test="view-options-menu"]';
    $resetButton = '[data-test="reset-view-preferences"]';

    $page = visit(route('reports.preview', [$team, $report]))
        ->resize(1280, 640)
        ->assertSee('Relatório de Controle Químico')
        ->click($viewOptionsTrigger)
        ->assertVisible($viewOptionsMenu)
        ->assertScript("(() => { const rect = document.querySelector('{$viewOptionsMenu}').getBoundingClientRect(); return rect.top >= 0 && rect.bottom <= window.innerHeight; })()", true);

    $page->script("(() => { const menu = document.querySelector('{$viewOptionsMenu}'); menu.scrollTop = menu.scrollHeight; })()");

    $page->assertScript("(() => { const rect = document.querySelector('{$resetButton}').getBoundingClientRect(); return window.scrollY === 0 && rect.top >= 0 && rect.bottom <= window.innerHeight; })()", true)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
