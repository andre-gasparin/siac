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

    $organizationTrigger = '[data-test="floating-organization-trigger"]';
    $organizationMenu = '[data-test="floating-organization-menu"]';
    $elementsTrigger = '[data-test="floating-elements-trigger"]';
    $elementsMenu = '[data-test="floating-elements-menu"]';
    $showTagsSwitch = '[data-test="toggle-show-tags"]';
    $tagIcon = '[data-test="parameter-tag-icon"]';
    $tagRow = '[data-test="parameter-tag-row"]';

    $page = visit(route('reports.preview', [$team, $report]))
        ->on()
        ->desktop()
        ->assertSee('Caldeira Principal')
        ->assertDontSee('TAG: PH-CALD-01')
        ->assertScript("document.querySelector('[data-test=\"view-options-trigger\"]') === null", true)
        ->assertScript("document.querySelectorAll('{$tagRow}').length", 0)
        ->assertScript("document.querySelectorAll('{$tagIcon}').length", 1)
        ->assertAttribute($tagIcon, 'aria-label', 'TAG: PH-CALD-01');

    $page->hover($tagIcon)
        ->assertSee('TAG: PH-CALD-01');

    // Menu 1: Organização do relatório
    $page->click($organizationTrigger)
        ->assertVisible($organizationMenu)
        ->assertSeeIn($organizationMenu, 'Organização do relatório')
        ->assertSeeIn($organizationMenu, 'Exibir todas as tabelas')
        ->assertSeeIn($organizationMenu, 'Recolher todos os gráficos')
        ->assertSeeIn($organizationMenu, 'Considerações Consucal');

    // Alternar para Menu 2: Elementos exibidos
    $page->click($elementsTrigger)
        ->assertVisible($elementsMenu)
        ->assertSeeIn($elementsMenu, 'Elementos exibidos')
        ->assertScript("document.querySelector('{$organizationMenu}') === null", true)
        ->assertScript("document.querySelectorAll('{$elementsMenu} input[type=\"checkbox\"]').length", 0)
        ->assertScript("document.querySelectorAll('{$elementsMenu} button[role=\"switch\"]').length", 9)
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

    $page->click($elementsTrigger)
        ->assertAriaAttribute($showTagsSwitch, 'checked', 'false')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('report preview floating view menus always fit inside the viewport using their own scroll', function () {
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

    $organizationTrigger = '[data-test="floating-organization-trigger"]';
    $organizationMenu = '[data-test="floating-organization-menu"]';
    $elementsTrigger = '[data-test="floating-elements-trigger"]';
    $elementsMenu = '[data-test="floating-elements-menu"]';
    $resetButton = '[data-test="reset-view-preferences"]';

    $page = visit(route('reports.preview', [$team, $report]))
        ->resize(1280, 640)
        ->assertSee('Relatório de Controle Químico')
        ->click($organizationTrigger)
        ->assertVisible($organizationMenu)
        ->assertScript("(() => { const rect = document.querySelector('{$organizationMenu}').getBoundingClientRect(); return rect.top >= 0 && rect.bottom <= window.innerHeight; })()", true);

    $page->script("(() => { const menu = document.querySelector('{$organizationMenu}'); menu.scrollTop = menu.scrollHeight; })()");

    $page->assertScript("(() => { const rect = document.querySelector('{$resetButton}').getBoundingClientRect(); return window.scrollY === 0 && rect.top >= 0 && rect.bottom <= window.innerHeight; })()", true);

    $page->click($elementsTrigger)
        ->assertVisible($elementsMenu)
        ->assertScript("(() => { const rect = document.querySelector('{$elementsMenu}').getBoundingClientRect(); return rect.top >= 0 && rect.bottom <= window.innerHeight; })()", true);

    $page->script("(() => { const menu = document.querySelector('{$elementsMenu}'); menu.scrollTop = menu.scrollHeight; })()");

    $page->assertScript("(() => { const rect = document.querySelector('{$resetButton}').getBoundingClientRect(); return window.scrollY === 0 && rect.top >= 0 && rect.bottom <= window.innerHeight; })()", true)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('report preview collapses and expands pasted images while keeping status markers visible', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $report = Report::query()->create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório Imagens 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $system = MonitoredSystem::query()->create([
        'team_id' => $team->id,
        'name' => 'Torre de Resfriamento',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    ReportItem::query()->create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p><img class="siac-marcador" src="/images/report-icons/atencao.svg" alt="Atenção"> Ponto de atenção.</p>'
            ."<p><img src=\"{$pixel}\" alt=\"Foto da torre\" width=\"200px\"></p>"
            ."<p><img src=\"{$pixel}\" alt=\"Foto do painel\" width=\"200px\"></p>",
    ]);

    $this->actingAs($admin);

    $elementsTrigger = '[data-test="floating-elements-trigger"]';
    $showImagesSwitch = '[data-test="toggle-show-images"]';
    $collapsedCount = "document.querySelectorAll('[data-report-image][data-collapsed=\"true\"]').length";
    $visibleUserImages = "Array.from(document.querySelectorAll('[data-report-image] > img')).filter((img) => img.offsetParent !== null).length";
    $visibleMarkers = "Array.from(document.querySelectorAll('img.siac-marcador')).filter((img) => img.offsetParent !== null).length";

    $page = visit(route('reports.preview', [$team, $report]))
        ->on()
        ->desktop()
        ->assertSee('Torre de Resfriamento')
        ->assertScript("document.querySelectorAll('[data-report-image]').length", 2)
        ->assertScript($collapsedCount, 0)
        ->assertScript($visibleUserImages, 2)
        ->assertScript($visibleMarkers, 1);

    $page->click($elementsTrigger)
        ->assertSeeIn('[data-test="floating-elements-menu"]', 'Exibir imagens')
        ->assertAriaAttribute($showImagesSwitch, 'checked', 'true')
        ->click($showImagesSwitch)
        ->assertAriaAttribute($showImagesSwitch, 'checked', 'false')
        ->assertScript($collapsedCount, 2)
        ->assertScript($visibleUserImages, 0)
        ->assertScript($visibleMarkers, 1);

    $page->click('[data-test="reset-view-preferences"]')
        ->assertScript($collapsedCount, 0);

    $page->click('[data-report-image-toggle="0"]')
        ->assertScript($collapsedCount, 1)
        ->assertAttribute('[data-report-image-toggle="0"]', 'aria-expanded', 'false')
        ->click('[data-report-image-toggle="0"]')
        ->assertScript($collapsedCount, 0)
        ->assertNoJavaScriptErrors();
});
