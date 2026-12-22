<?php

use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Report;
use App\Models\ReportCommentTemplate;
use App\Models\ReportItem;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

test('administrator opens a new report editor without javascript errors', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);
    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Água clarificada',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'unit' => 'pH',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $this->actingAs($admin);

    visit(route('reports.index', $team))
        ->click('Novo relatório')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Finalizar relatório')
        ->assertSee('Água clarificada')
        ->click('Água clarificada')
        ->assertSee('Considerações Consucal')
        ->click('Relatórios anteriores')
        ->assertSee('Copie um documento anterior para o editor')
        ->click('[data-test="close-history"]')
        ->click('Novo gráfico')
        ->assertSee('Monte as séries e acompanhe a prévia ao vivo')
        ->click('[data-test="chart-parameter-option"]')
        ->click('[data-test="insert-chart"]')
        ->assertSee('Gráfico do relatório')
        ->click('[data-test="edit-report-chart"]')
        ->assertSee('Editar gráfico')
        ->clear('[data-test="chart-title"]')
        ->type('[data-test="chart-title"]', 'Gráfico revisado')
        ->click('[data-test="insert-chart"]')
        ->assertSee('Gráfico revisado')
        ->click('[data-test="toggle-latest-comment"]')
        ->assertSee('Último comentário salvo')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('administrator creates a report directly from the reports page', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);
    MonitoredSystem::query()->create(['team_id' => $team->id, 'name' => 'Sistema do relatório', 'sort_order' => 1, 'is_active' => true]);
    $this->actingAs($admin);

    visit(route('reports.index', $team))
        ->click('Novo relatório')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertPresent('[data-test="finalize-report"]')
        ->assertSee('Sistema do relatório')
        ->screenshot(filename: 'report-created-from-index')
        ->assertNoJavaScriptErrors();

    expect(Report::query()->count())->toBe(1);
});

test('report show page supports card header status borders, sidebar dots, report-date data count, floating toggle, pink defaults, and table visibility slider', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Teste',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $parameter = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Turbidez',
        'unit' => 'NTU',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    foreach (range(2, 22) as $index) {
        Parameter::create([
            'team_id' => $team->id,
            'monitored_system_id' => $system->id,
            'name' => "Parâmetro Extra {$index}",
            'unit' => 'mg/L',
            'decimals' => 2,
            'sort_order' => $index,
            'is_active' => true,
        ]);
    }

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'parameter_id' => $parameter->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 3.45,
        'source_type' => 'manual',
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
        ->assertSee('Sistema Teste')
        ->assertDontSee('Layout dos Blocos')
        ->assertDontSee('Sistemas em sequência')
        ->assertNotPresent('[data-test="system-status-indicator"]')
        ->assertPresent("[data-nav-system-id='{$system->id}'] .rounded-full")
        ->assertSeeIn('[data-test="system-data-count"]', '1 dado')
        ->assertPresent('[data-test="save-report"]')
        ->assertPresent('[data-test="system-block-actions"]')
        ->assertAttribute('[data-test="toggle-hide-data-slider"]', 'aria-checked', 'true')
        ->assertSee('Flutuar')
        ->assertNotPresent('[data-test="floating-editor-header"]');

    // In lateral mode, an unsaved system opens directly in editing state: amber left border + amber "Em avaliação" badge
    expect($page->attribute("[data-report-system-id='{$system->id}'] > header", 'class'))->toContain('border-l-amber-500')
        ->and(ReportItem::query()->where('report_id', $report->id)->where('show_data_results', true)->exists())->toBeFalse();

    $page->click('[data-test="systems-popover-trigger"]')
        ->assertPresent('[data-test="systems-popover"]')
        ->assertPresent('[data-test="systems-popover-editing-count"]')
        ->assertSeeIn("[data-test='systems-popover-status-{$system->id}']", 'Em avaliação');

    expect($page->attribute("[data-test='systems-popover-status-{$system->id}']", 'data-status'))->toBe('editing')
        ->and($page->attribute("[data-test='systems-popover-status-{$system->id}']", 'class'))->toContain('bg-amber-500/15');

    $page->click('[data-test="systems-popover-trigger"]')
        ->assertNotPresent('[data-test="systems-popover"]');

    // Toggle floating ON and back to fixed
    $page->click('[data-test="toggle-floating-editor"]')
        ->assertPresent('[data-test="floating-editor-header"]')
        ->assertSee('Fixar aqui')
        ->click('[data-test="toggle-floating-editor"]')
        ->assertNotPresent('[data-test="floating-editor-header"]');

    // Pink default indicators on font and highlight buttons
    $defaultSwatches = $page->script(<<<'JS'
        () => ({
            text: document.querySelector('[data-test="apply-text-color"] span:last-child')?.style.backgroundColor,
            highlight: document.querySelector('[data-test="apply-highlight-color"] span:last-child')?.style.backgroundColor,
        })
    JS);

    expect($defaultSwatches['text'])->toBe('rgb(236, 72, 153)')
        ->and($defaultSwatches['highlight'])->toBe('rgb(254, 205, 211)');

    // Type and apply pink formatting, then save -> green left border, editor hidden, preview + Edit button visible
    $page->click('[data-test="report-editor-content"]')
        ->type('[data-test="report-editor-content"]', 'Texto rosa')
        ->click('[data-test="apply-text-color"]')
        ->click('[data-test="save-report"]')
        ->assertNotPresent('[data-test="save-report"]')
        ->assertPresent('[data-test="system-comment-preview"]')
        ->assertPresent('[data-test="edit-system-comment"]')
        ->assertSee('Texto rosa')
        ->assertPresent('[data-test="system-block-actions"]');

    expect($page->attribute("[data-report-system-id='{$system->id}'] > header", 'class'))->toContain('border-l-emerald-500')
        ->and(ReportItem::query()->where('report_id', $report->id)->where('show_data_results', true)->exists())->toBeTrue();

    $page->click('[data-test="systems-popover-trigger"]')
        ->assertPresent('[data-test="systems-popover"]')
        ->assertNotPresent('[data-test="systems-popover-editing-count"]')
        ->assertSeeIn("[data-test='systems-popover-status-{$system->id}']", 'Concluído');

    expect($page->attribute("[data-test='systems-popover-status-{$system->id}']", 'data-status'))->toBe('enabled')
        ->and($page->attribute("[data-test='systems-popover-status-{$system->id}']", 'class'))->toContain('bg-emerald-500/15');

    $page->click('[data-test="systems-popover-trigger"]')
        ->assertNotPresent('[data-test="systems-popover"]');

    // Toggle slider OFF (hide in final user report) -> shows loading spinner while saving and keeps table visible on admin screen
    $page->script(<<<'JS'
        () => {
            const originalFetch = window.fetch.bind(window);
            window.fetch = async (input, init) => {
                const url = typeof input === 'string' ? input : input.url;
                if (url.includes('/sistemas') && init?.method === 'PUT') {
                    await new Promise((resolve) => setTimeout(resolve, 250));
                }
                return originalFetch(input, init);
            };
            window.__restoreFetch = () => {
                window.fetch = originalFetch;
            };
        }
    JS);

    $page->click('[data-test="toggle-hide-data-slider"]')
        ->assertPresent('[data-test="hide-data-loading"]')
        ->assertAttribute('[data-test="toggle-hide-data-slider"]', 'aria-busy', 'true')
        ->assertAttribute('[data-test="toggle-hide-data-slider"]', 'aria-checked', 'false')
        ->assertNotPresent('[data-test="hide-data-loading"]')
        ->click('Tabela de Dados (Histórico)')
        ->assertSee('Turbidez');

    $page->script('() => window.__restoreFetch?.()');

    $layoutMetrics = $page->script(<<<JS
        () => {
            const section = document.querySelector('[data-report-system-id="{$system->id}"]');
            const scrollBox = document.querySelector('[data-test="report-data-table-scroll"]');

            return {
                sectionWidth: section?.getBoundingClientRect().width ?? 0,
                docWidth: document.documentElement.clientWidth,
                tableScrollWidth: scrollBox?.scrollWidth ?? 0,
                tableClientWidth: scrollBox?.clientWidth ?? 0,
            };
        }
    JS);

    expect($layoutMetrics['sectionWidth'])->toBeLessThanOrEqual($layoutMetrics['docWidth'])
        ->and($layoutMetrics['tableScrollWidth'])->toBeGreaterThan($layoutMetrics['tableClientWidth'])
        ->and($page)->not->toBeNull();

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('report show supports inline grouping that brings target system in, stacked grouped tables, and finalize confirmation modal', function () {
    Queue::fake();

    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $systemA = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Água Clarificada',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $systemB = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Entrada dos Filtros',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $paramA = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemA->id,
        'name' => 'pH Clarificada',
        'unit' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $paramB = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemB->id,
        'name' => 'Turbidez Filtros',
        'unit' => 'NTU',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemA->id,
        'parameter_id' => $paramA->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 7.15,
        'source_type' => 'manual',
    ]);
    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemB->id,
        'parameter_id' => $paramB->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 1.25,
        'source_type' => 'manual',
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $systemA->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Texto salvo A</p>',
    ]);
    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $systemB->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Texto salvo B</p>',
    ]);

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $report]))
        ->assertSee('Água Clarificada')
        ->assertSee('Entrada dos Filtros');

    // Open inline grouping inside System A and bring System B into System A
    $page->click("[data-report-system-id='{$systemA->id}'] [data-test='toggle-inline-group']")
        ->assertPresent('[data-test="inline-group-picker"]')
        ->select('[data-test="inline-group-target-select"]', (string) $systemB->id)
        ->click('[data-test="confirm-inline-group"]')
        ->assertPresent('[data-test="inline-group-picker"]')
        ->assertSee('Sistemas agrupados · 2 sistemas')
        ->assertSee('Texto salvo A')
        ->assertSee('Texto salvo B');

    // Open historical data table and verify two stacked tables without grouped toggle filters
    $page->click("[data-report-system-id='{$systemA->id}'] button:has-text('Tabela de Dados (Histórico)')")
        ->assertSee('pH Clarificada')
        ->assertSee('Turbidez Filtros');

    $sectionCount = $page->script("() => document.querySelectorAll('[data-test=\"history-system-section\"]').length");
    expect($sectionCount)->toBe(2);

    // Finalize confirmation popup
    $page->click('[data-test="finalize-report"]')
        ->assertPresent('[data-test="finalize-confirm-dialog"]')
        ->click('[data-test="cancel-finalize-report"]')
        ->assertNotPresent('[data-test="finalize-confirm-dialog"]')
        ->click('[data-test="finalize-report"]')
        ->assertPresent('[data-test="finalize-confirm-dialog"]')
        ->click('[data-test="confirm-finalize-report"]')
        ->assertPresent('[data-test="resend-report"]')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('report show hides editor after save or save and advance, shows preview with Editar button, and opens editor directly on new systems', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $savedSystem = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Salvo',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $newSystem = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Novo',
        'sort_order' => 2,
        'is_active' => true,
    ]);
    $nextNewSystem = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Próximo Sistema Novo',
        'sort_order' => 3,
        'is_active' => true,
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $savedSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Comentário inicial salvo</p>',
    ]);

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $report]))
        ->assertPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='system-comment-preview']")
        ->assertSeeIn("[data-report-system-id='{$savedSystem->id}'] [data-test='system-comment-preview']", 'Comentário inicial salvo')
        ->assertPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='edit-system-comment']")
        ->assertNotPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='save-report']");

    // Clicking "Editar" reopens the editor and clicking "Salvar" returns to preview
    $page->click("[data-report-system-id='{$savedSystem->id}'] [data-test='edit-system-comment']")
        ->assertPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='save-report']")
        ->assertNotPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='edit-system-comment']")
        ->click("[data-report-system-id='{$savedSystem->id}'] [data-test='report-editor-content']")
        ->type("[data-report-system-id='{$savedSystem->id}'] [data-test='report-editor-content']", ' atualizado')
        ->click("[data-report-system-id='{$savedSystem->id}'] [data-test='save-report']")
        ->assertNotPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='save-report']")
        ->assertPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='system-comment-preview']")
        ->assertPresent("[data-report-system-id='{$savedSystem->id}'] [data-test='edit-system-comment']")
        ->assertSeeIn("[data-report-system-id='{$savedSystem->id}'] [data-test='system-comment-preview']", 'atualizado');

    // Selecting a new system in lateral navigation opens the editor directly
    $page->click("[data-nav-system-id='{$newSystem->id}']")
        ->assertPresent("[data-report-system-id='{$newSystem->id}'] [data-test='save-report']")
        ->assertNotPresent("[data-report-system-id='{$newSystem->id}'] [data-test='edit-system-comment']")
        ->click("[data-report-system-id='{$newSystem->id}'] [data-test='report-editor-content']")
        ->type("[data-report-system-id='{$newSystem->id}'] [data-test='report-editor-content']", 'Novo comentário salvo')
        ->click("[data-report-system-id='{$newSystem->id}'] [data-test='save-and-advance-report']")
        ->assertPresent("[data-report-system-id='{$nextNewSystem->id}'] [data-test='save-report']")
        ->click("[data-nav-system-id='{$newSystem->id}']")
        ->assertNotPresent("[data-report-system-id='{$newSystem->id}'] [data-test='save-report']")
        ->assertPresent("[data-report-system-id='{$newSystem->id}'] [data-test='system-comment-preview']")
        ->assertPresent("[data-report-system-id='{$newSystem->id}'] [data-test='edit-system-comment']")
        ->assertSeeIn("[data-report-system-id='{$newSystem->id}'] [data-test='system-comment-preview']", 'Novo comentário salvo')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('quick comment modal separates saved comment selection from template management CRUD', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Cloro',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'Cloro Livre',
        'unit' => 'mg/L',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $existingTemplate = ReportCommentTemplate::factory()->create([
        'created_by' => $admin->id,
        'status' => 'success',
        'parameter_names' => ['Cloro Livre'],
        'body' => 'dentro da faixa ideal.',
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório Rápido',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $report]))
        ->click("[data-report-system-id='{$system->id}'] > header")
        ->click('[data-test="open-quick-comment"]')
        ->assertPresent('[data-test="quick-comment-modal"]')
        ->assertPresent('[data-test="quick-comment-select"]')
        ->assertNotPresent('[data-test="quick-comment-manager"]')
        ->assertNotPresent('[data-test="quick-comment-form"]');

    // Search and select an existing saved comment, preview it, and submit to editor
    $page->click('[data-test="quick-comment-select"]')
        ->assertPresent('[data-test="quick-comment-menu"]')
        ->type('[data-test="quick-comment-search"]', 'faixa ideal')
        ->click("[data-test='quick-comment-option-{$existingTemplate->id}']")
        ->assertPresent('[data-test="quick-comment-preview"]')
        ->assertSeeIn('[data-test="quick-comment-preview"]', 'Cloro Livre: dentro da faixa ideal.')
        ->click('[data-test="quick-comment-submit"]')
        ->assertNotPresent('[data-test="quick-comment-modal"]')
        ->assertSeeIn('[data-test="report-editor-content"]', 'Cloro Livre: dentro da faixa ideal.');

    // Reopen and expand management below to create, edit, and delete with the 3 fields
    $page->click('[data-test="open-quick-comment"]')
        ->assertPresent('[data-test="quick-comment-modal"]')
        ->click('[data-test="quick-comment-toggle-manager"]')
        ->assertPresent('[data-test="quick-comment-manager"]')
        ->assertPresent("[data-test='quick-comment-manager-item-{$existingTemplate->id}']");

    // Create a new template via the 3-field form
    $page->click('[data-test="quick-comment-new-button"]')
        ->assertPresent('[data-test="quick-comment-form"]')
        ->click('[data-test="quick-comment-status-trigger"]')
        ->click('[data-test="quick-comment-status-warning"]')
        ->click('[data-test="quick-comment-parameters-trigger"]')
        ->click('[data-test="quick-comment-parameters-menu"] button:has-text("Cloro Livre")')
        ->click('[data-test="quick-comment-parameters-trigger"]')
        ->type('[data-test="quick-comment-body-input"]', 'acima do limite recomendado.')
        ->click('[data-test="quick-comment-save-template"]')
        ->assertNotPresent('[data-test="quick-comment-form"]')
        ->assertSeeIn('[data-test="quick-comment-manager-list"]', 'acima do limite recomendado.')
        ->assertSeeIn('[data-test="quick-comment-preview"]', 'Cloro Livre: acima do limite recomendado.');

    $createdTemplate = ReportCommentTemplate::query()
        ->where('body', 'acima do limite recomendado.')
        ->firstOrFail();

    // Edit the existing template
    $page->click("[data-test='quick-comment-edit-{$existingTemplate->id}']")
        ->assertPresent('[data-test="quick-comment-form"]')
        ->clear('[data-test="quick-comment-body-input"]')
        ->type('[data-test="quick-comment-body-input"]', 'comentário editado na lista.')
        ->click('[data-test="quick-comment-save-template"]')
        ->assertNotPresent('[data-test="quick-comment-form"]')
        ->assertSeeIn('[data-test="quick-comment-manager-list"]', 'comentário editado na lista.');

    expect($existingTemplate->refresh()->body)->toBe('comentário editado na lista.');

    // Delete the newly created template with confirmation
    $page->click("[data-test='quick-comment-delete-{$createdTemplate->id}']")
        ->click('[data-test="quick-comment-confirm-delete"]')
        ->assertNotPresent("[data-test='quick-comment-manager-item-{$createdTemplate->id}']")
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    $this->assertDatabaseMissing('report_comment_templates', [
        'id' => $createdTemplate->id,
    ]);
});

test('inline grouping hides base system from removal, omits sistema label, stays open, and anchors scroll when manipulating systems above', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $systemTopA = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Superior A',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $systemTopB = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Superior B',
        'sort_order' => 2,
        'is_active' => true,
    ]);
    $systemBase = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Base C',
        'sort_order' => 3,
        'is_active' => true,
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $longParagraph = str_repeat('<p>Observação detalhada para gerar altura real no cartão do sistema.</p>', 8);

    foreach ([$systemTopA, $systemTopB, $systemBase] as $system) {
        ReportItem::create([
            'team_id' => $team->id,
            'report_id' => $report->id,
            'monitored_system_id' => $system->id,
            'date_reference' => '2026-08-04',
            'show_data_results' => true,
            'comment' => $longParagraph,
        ]);
    }

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $report]))
        ->assertSee('Sistema Base C');

    // Select the base system in lateral navigation and open inline grouping
    $page->click("[data-nav-system-id='{$systemBase->id}']")
        ->click("[data-report-system-id='{$systemBase->id}'] [data-test='toggle-inline-group']")
        ->assertPresent("[data-report-system-id='{$systemBase->id}'] [data-test='inline-group-picker']")
        ->assertDontSeeIn("[data-report-system-id='{$systemBase->id}'] [data-test='inline-group-picker']", 'Sistema:');

    // Group Sistema Superior A into Sistema Base C
    $page->select("[data-report-system-id='{$systemBase->id}'] [data-test='inline-group-target-select']", (string) $systemTopA->id)
        ->click("[data-report-system-id='{$systemBase->id}'] [data-test='confirm-inline-group']")
        ->assertPresent("[data-report-system-id='{$systemBase->id}'] [data-test='inline-group-picker']")
        ->assertSeeIn("[data-report-system-id='{$systemBase->id}']", 'Sistemas agrupados · 2 sistemas');

    // Base system name is displayed without a remove button; only grouped child is removable
    $page->assertPresent("[data-report-system-id='{$systemBase->id}'] [data-test='group-base-member']")
        ->assertSeeIn("[data-report-system-id='{$systemBase->id}'] [data-test='group-base-member']", 'Sistema Base C');

    $ungroupButtons = $page->script("() => Array.from(document.querySelectorAll('[data-report-system-id=\"{$systemBase->id}\"] [data-test=\"ungroup-member-button\"]')).map((el) => el.textContent.trim())");
    expect($ungroupButtons)->toBe(['Sistema Superior A']);

    // Ungroup Sistema Superior A — panel stays open and system returns to lateral navigation
    $page->click("[data-report-system-id='{$systemBase->id}'] [data-test='ungroup-member-button']")
        ->assertPresent("[data-report-system-id='{$systemBase->id}'] [data-test='inline-group-picker']")
        ->assertPresent("[data-nav-system-id='{$systemTopA->id}']");

    $remainingUngroupButtons = $page->script("() => document.querySelectorAll('[data-report-system-id=\"{$systemBase->id}\"] [data-test=\"ungroup-member-button\"]').length");
    expect($remainingUngroupButtons)->toBe(0);

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('changing report date in header reopens target report cleanly without leaking unsaved editor content', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Água clarificada',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $reportA = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $reportB = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 05/08/2026',
        'date_reference' => '2026-08-05',
        'status' => 'draft',
    ]);

    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $reportB->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-08-05',
        'show_data_results' => true,
        'comment' => '<p>Comentário salvo do dia 05/08</p>',
    ]);

    $this->actingAs($admin);

    $page = visit(route('reports.show', [$team, $reportA]))
        ->assertSee('Referência: 04/08/2026')
        ->click('Água clarificada')
        ->assertPresent('[data-test="report-editor-content"]')
        ->type('[data-test="report-editor-content"]', 'Texto rascunho exclusivo do dia 04/08');

    // Switch to existing report B via "Alterar data"
    $page->fill('[aria-label="Alterar data do relatório"]', '2026-08-05')
        ->assertSee('Deseja visualizar o relatório de 05/08/2026?')
        ->click('button[title="Visualizar relatório"]')
        ->assertUrlIs(route('reports.show', [$team, $reportB]))
        ->assertSee('Referência: 05/08/2026')
        ->assertSee('Comentário salvo do dia 05/08')
        ->assertDontSee('Texto rascunho exclusivo do dia 04/08')
        ->assertNotPresent('[data-test="report-editor-content"]');

    // Open editor in report B, type unsaved text, and create report C via "Alterar data"
    $page->click("[data-report-system-id='{$system->id}'] [data-test='edit-system-comment']")
        ->assertPresent('[data-test="report-editor-content"]')
        ->type('[data-test="report-editor-content"]', 'Texto não salvo do dia 05/08')
        ->fill('[aria-label="Alterar data do relatório"]', '2026-08-06')
        ->assertSee('Relatório não encontrado para 06/08/2026. Deseja criar um?')
        ->click('button[title="Criar relatório"]')
        ->assertSee('Referência: 06/08/2026')
        ->assertDontSee('Texto não salvo do dia 05/08')
        ->assertDontSee('Comentário salvo do dia 05/08')
        ->assertPresent('[data-test="report-editor-content"]')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    $reportC = Report::query()
        ->whereBelongsTo($team)
        ->whereDate('date_reference', '2026-08-06')
        ->firstOrFail();

    $page->assertUrlIs(route('reports.show', [$team, $reportC]));
});

test('lateral navigation hides layout switcher, prompts popover with save or discard on unsaved system switch, and keeps consistent line-height', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $systemA = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Alfa',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $systemB = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema Beta',
        'sort_order' => 2,
        'is_active' => true,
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
        ->assertDontSee('Layout dos Blocos')
        ->assertDontSee('Sistemas em sequência')
        ->assertPresent("[data-report-system-id='{$systemA->id}'] [data-test='report-editor-content']");

    // Without unsaved edits, switching systems happens directly without popover
    $page->click("[data-nav-system-id='{$systemB->id}']")
        ->assertNotPresent('[data-test="unsaved-switch-popover"]')
        ->assertPresent("[data-report-system-id='{$systemB->id}'] [data-test='report-editor-content']")
        ->click("[data-nav-system-id='{$systemA->id}']")
        ->assertPresent("[data-report-system-id='{$systemA->id}'] [data-test='report-editor-content']");

    // Check editor line-height is increased (~1.75)
    $editorMetrics = $page->script(<<<'JS'
        () => {
            const el = document.querySelector('[data-test="report-editor-content"]');
            if (!el) return null;
            const style = window.getComputedStyle(el);
            return {
                fontSize: parseFloat(style.fontSize),
                lineHeight: parseFloat(style.lineHeight),
            };
        }
    JS);

    expect($editorMetrics)->not->toBeNull()
        ->and($editorMetrics['lineHeight'] / $editorMetrics['fontSize'])->toBeGreaterThanOrEqual(1.7);

    // Type unsaved text and attempt to switch -> popover appears; choosing Discard switches without saving
    $page->click('[data-test="report-editor-content"]')
        ->type('[data-test="report-editor-content"]', 'Rascunho descartado')
        ->click("[data-nav-system-id='{$systemB->id}']")
        ->assertPresent('[data-test="unsaved-switch-popover"]')
        ->assertSeeIn('[data-test="unsaved-switch-popover"]', 'Conteúdo não salvo')
        ->click('[data-test="unsaved-switch-discard"]')
        ->assertNotPresent('[data-test="unsaved-switch-popover"]')
        ->assertPresent("[data-report-system-id='{$systemB->id}'] [data-test='report-editor-content']");

    expect(ReportItem::query()->where('report_id', $report->id)->where('monitored_system_id', $systemA->id)->exists())->toBeFalse();

    // Type unsaved text in System B and click Anterior -> popover appears; choosing Save and switch persists and switches
    $page->click('[data-test="report-editor-content"]')
        ->type('[data-test="report-editor-content"]', 'Conteúdo salvo antes de trocar')
        ->click('[data-test="lateral-prev-system"]')
        ->assertPresent('[data-test="unsaved-switch-popover"]')
        ->click('[data-test="unsaved-switch-save"]')
        ->assertNotPresent('[data-test="unsaved-switch-popover"]')
        ->assertPresent("[data-report-system-id='{$systemA->id}'] [data-test='report-editor-content']");

    expect(
        ReportItem::query()
            ->where('report_id', $report->id)
            ->where('monitored_system_id', $systemB->id)
            ->first()
            ?->comment
    )->toContain('Conteúdo salvo antes de trocar');

    // Navigating back to System B shows preview with equivalent line-height (~1.75)
    $page->click("[data-nav-system-id='{$systemB->id}']")
        ->assertPresent("[data-report-system-id='{$systemB->id}'] [data-test='system-comment-preview']")
        ->assertSeeIn("[data-report-system-id='{$systemB->id}'] [data-test='system-comment-preview']", 'Conteúdo salvo antes de trocar');

    $previewMetrics = $page->script(<<<'JS'
        () => {
            const el = document.querySelector('[data-test="system-comment-preview"] .report-rich-text');
            if (!el) return null;
            const style = window.getComputedStyle(el);
            return {
                fontSize: parseFloat(style.fontSize),
                lineHeight: parseFloat(style.lineHeight),
            };
        }
    JS);

    expect($previewMetrics)->not->toBeNull()
        ->and($previewMetrics['lineHeight'] / $previewMetrics['fontSize'])->toBeGreaterThanOrEqual(1.7)
        ->and(abs($previewMetrics['lineHeight'] - $editorMetrics['lineHeight']))->toBeLessThan(0.5);

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('report preview and inline preview match editor image vertical spacing', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Água Clarificada',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 14/12/2026',
        'date_reference' => '2026-12-14',
        'status' => 'draft',
    ]);

    $svgImage = 'data:image/svg+xml;base64,'.base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="360" height="160"><rect width="360" height="160" fill="#111827"/></svg>'
    );

    $html = '<p><span data-report-icon="info" class="report-icon report-icon-info"><img src="/images/report-icons/informacao.svg" alt="Informação" width="20" height="20" class="siac-marcador" draggable="false" /></span>paragrafo antes da imagem</p>'
        .'<img src="'.$svgImage.'" width="360px" />'
        .'<p>Teste paragrafo depois</p>';

    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-12-14',
        'show_data_results' => true,
        'hide_data' => false,
        'comment' => $html,
        'document' => [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'reportIcon', 'attrs' => ['kind' => 'info']],
                        ['type' => 'text', 'text' => 'paragrafo antes da imagem'],
                    ],
                ],
                [
                    'type' => 'image',
                    'attrs' => [
                        'src' => $svgImage,
                        'width' => '360px',
                    ],
                ],
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'text', 'text' => 'Teste paragrafo depois'],
                    ],
                ],
            ],
        ],
    ]);

    $this->actingAs($admin);

    $measureScript = static fn (string $selector): string => <<<JS
        () => {
            const root = document.querySelector('{$selector}');
            if (!root) return null;
            const paragraphs = Array.from(root.querySelectorAll('p'));
            const before = paragraphs.find((p) => p.textContent?.includes('paragrafo antes da imagem'));
            const after = paragraphs.find((p) => p.textContent?.includes('Teste paragrafo depois'));
            const img = root.querySelector('img:not(.siac-marcador)');
            const marker = root.querySelector('img.siac-marcador');
            if (!before || !after || !img || !marker) return null;
            const beforeRect = before.getBoundingClientRect();
            const imgRect = img.getBoundingClientRect();
            const afterRect = after.getBoundingClientRect();
            const imgStyle = window.getComputedStyle(img);
            const markerStyle = window.getComputedStyle(marker);
            return {
                gapTop: imgRect.top - beforeRect.bottom,
                gapBottom: afterRect.top - imgRect.bottom,
                imgHeight: imgRect.height,
                imgBorderRadius: parseFloat(imgStyle.borderRadius),
                markerDisplay: markerStyle.display,
                markerMarginTop: parseFloat(markerStyle.marginTop),
                markerMarginBottom: parseFloat(markerStyle.marginBottom),
            };
        }
    JS;

    $page = visit(route('reports.show', [$team, $report]))
        ->assertPresent('[data-test="system-comment-preview"] .report-rich-text img:not(.siac-marcador)')
        ->assertNoJavaScriptErrors();

    $inlineMetrics = $page->script($measureScript('[data-test="system-comment-preview"] .report-rich-text'));

    $page->click('[data-test="edit-system-comment"]')
        ->assertPresent('[data-test="report-editor-content"] [data-report-image-node] img')
        ->assertNoJavaScriptErrors();

    $editorMetrics = $page->script($measureScript('[data-test="report-editor-content"]'));

    $imageToggle = '[data-test="report-editor-content"] [data-test="toggle-image-collapse"]';

    $page->click($imageToggle)
        ->assertPresent('[data-test="report-editor-content"] [data-test="image-collapsed-placeholder"]')
        ->assertMissing('[data-test="report-editor-content"] [data-report-image-node] img')
        ->assertPresent('[data-test="report-editor-content"] img.siac-marcador')
        ->click($imageToggle)
        ->assertPresent('[data-test="report-editor-content"] [data-report-image-node] img')
        ->assertNoJavaScriptErrors();

    $page->navigate(route('reports.preview', [$team, $report]))
        ->assertPresent('.report-comment-content .report-rich-text img:not(.siac-marcador)')
        ->assertNoJavaScriptErrors();

    $reportPreviewMetrics = $page->script($measureScript('.report-comment-content .report-rich-text'));

    expect($editorMetrics)->not->toBeNull()
        ->and($inlineMetrics)->not->toBeNull()
        ->and($reportPreviewMetrics)->not->toBeNull()
        ->and($inlineMetrics['imgHeight'])->toBeGreaterThan(100)
        ->and($inlineMetrics['imgBorderRadius'])->toBeGreaterThan(0)
        ->and($inlineMetrics['gapTop'])->toBeGreaterThanOrEqual(16)
        ->and($inlineMetrics['gapBottom'])->toBeGreaterThanOrEqual(12)
        ->and(abs($inlineMetrics['gapTop'] - $editorMetrics['gapTop']))->toBeLessThanOrEqual(2)
        ->and(abs($inlineMetrics['gapBottom'] - $editorMetrics['gapBottom']))->toBeLessThanOrEqual(2)
        ->and($inlineMetrics['markerDisplay'])->toBe('inline-block')
        ->and($inlineMetrics['markerMarginTop'])->toBe(0)
        ->and($inlineMetrics['markerMarginBottom'])->toBe(0)
        ->and($reportPreviewMetrics['imgBorderRadius'])->toBeGreaterThan(0)
        ->and($reportPreviewMetrics['gapTop'])->toBeGreaterThanOrEqual(16)
        ->and($reportPreviewMetrics['gapBottom'])->toBeGreaterThanOrEqual(12)
        ->and(abs($reportPreviewMetrics['gapTop'] - $editorMetrics['gapTop']))->toBeLessThanOrEqual(2)
        ->and(abs($reportPreviewMetrics['gapBottom'] - $editorMetrics['gapBottom']))->toBeLessThanOrEqual(2)
        ->and($reportPreviewMetrics['markerDisplay'])->toBe('inline-block')
        ->and($reportPreviewMetrics['markerMarginTop'])->toBe(0)
        ->and($reportPreviewMetrics['markerMarginBottom'])->toBe(0);
});

test('report edit historical data table automatically scrolls to the bottom when opening and switching systems', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $systemA = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema A',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $systemB = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Sistema B',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $paramA = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemA->id,
        'name' => 'pH A',
        'unit' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $paramB = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $systemB->id,
        'name' => 'Turbidez B',
        'unit' => 'NTU',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $baseTime = Carbon::parse('2026-08-04 20:00:00');

    for ($index = 0; $index < 30; $index++) {
        $measuredAt = $baseTime->copy()->subHours($index * 2);

        ParameterValue::create([
            'team_id' => $team->id,
            'monitored_system_id' => $systemA->id,
            'parameter_id' => $paramA->id,
            'measured_at' => $measuredAt,
            'measured_date' => $measuredAt->toDateString(),
            'value' => 7.0 + ($index * 0.02),
        ]);

        ParameterValue::create([
            'team_id' => $team->id,
            'monitored_system_id' => $systemB->id,
            'parameter_id' => $paramB->id,
            'measured_at' => $measuredAt,
            'measured_date' => $measuredAt->toDateString(),
            'value' => 1.5 + ($index * 0.05),
        ]);
    }

    $report = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'date_reference' => '2026-08-04',
        'title' => 'Relatório Scroll Tabela',
        'status' => 'draft',
    ]);

    $this->actingAs($admin);

    $readScrollMetrics = <<<'JS'
        () => {
            const container = document.querySelector('[data-test="report-data-table-scroll"]');

            if (!container) {
                return null;
            }

            return {
                scrollTop: container.scrollTop,
                clientHeight: container.clientHeight,
                scrollHeight: container.scrollHeight,
            };
        }
    JS;

    $page = visit(route('reports.show', [$team, $report]))
        ->assertSee('Sistema A')
        ->click("button:has-text('Tabela de Dados (Histórico)')")
        ->assertSee('pH A');

    $firstMetrics = $page->script($readScrollMetrics);

    expect($firstMetrics)->not->toBeNull()
        ->and($firstMetrics['scrollHeight'])->toBeGreaterThan($firstMetrics['clientHeight'])
        ->and($firstMetrics['scrollTop'])->toBeGreaterThan(0)
        ->and($firstMetrics['scrollTop'] + $firstMetrics['clientHeight'])->toBeGreaterThanOrEqual($firstMetrics['scrollHeight'] - 2);

    $page->click('[data-test="lateral-next-system"]')
        ->assertSee('Sistema B')
        ->click("button:has-text('Tabela de Dados (Histórico)')")
        ->assertSee('Turbidez B');

    $secondMetrics = $page->script($readScrollMetrics);

    expect($secondMetrics)->not->toBeNull()
        ->and($secondMetrics['scrollHeight'])->toBeGreaterThan($secondMetrics['clientHeight'])
        ->and($secondMetrics['scrollTop'])->toBeGreaterThan(0)
        ->and($secondMetrics['scrollTop'] + $secondMetrics['clientHeight'])->toBeGreaterThanOrEqual($secondMetrics['scrollHeight'] - 2);

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('previous reports panel renders rich preview with icons, images, and collapsed charts that expand on demand', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $team = Team::factory()->create();
    $team->members()->attach($admin, ['role' => 'admin']);
    $admin->update(['current_team_id' => $team->id]);

    $system = MonitoredSystem::create([
        'team_id' => $team->id,
        'name' => 'Água Clarificada',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $parameter = Parameter::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'name' => 'pH',
        'unit' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    ParameterValue::create([
        'team_id' => $team->id,
        'monitored_system_id' => $system->id,
        'parameter_id' => $parameter->id,
        'measured_at' => '2026-08-03 08:00:00',
        'measured_date' => '2026-08-03',
        'value' => 7.2,
        'source_type' => 'manual',
    ]);

    $previousReport = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 03/08/2026',
        'date_reference' => '2026-08-03',
        'status' => 'completed',
    ]);

    $currentReport = Report::create([
        'team_id' => $team->id,
        'created_by' => $admin->id,
        'title' => 'Relatório 04/08/2026',
        'date_reference' => '2026-08-04',
        'status' => 'draft',
    ]);

    $svgImage = 'data:image/svg+xml;base64,'.base64_encode(
        '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="120"><rect width="320" height="120" fill="#0f172a"/></svg>'
    );

    $chartAttrs = [
        'id' => 'hist-chart-1',
        'title' => 'Histórico de pH',
        'height' => 300,
        'startDate' => '2026-07-25',
        'endDate' => '2026-08-03',
        'teamSlug' => $team->slug,
        'series' => [[
            'parameter_id' => $parameter->id,
            'label' => 'pH',
            'chart_type' => 'line',
            'color' => '#2563EB',
            'stroke_width' => 2,
            'axis_position' => 'left',
            'min_val' => null,
            'max_val' => null,
            'show_points' => true,
            'show_values' => false,
        ]],
    ];

    $encodedConfig = htmlspecialchars((string) json_encode($chartAttrs), ENT_QUOTES, 'UTF-8');
    $html = '<p><span data-report-icon="success" class="report-icon report-icon-success">✓</span> <strong>pH</strong> dentro da especificação.</p>'
        .'<img src="'.$svgImage.'" width="320px" />'
        .'<div data-report-chart="hist-chart-1" data-chart-id="hist-chart-1" data-chart-config="'.$encodedConfig.'">Gráfico: Histórico de pH</div>';

    ReportItem::create([
        'team_id' => $team->id,
        'report_id' => $previousReport->id,
        'monitored_system_id' => $system->id,
        'date_reference' => '2026-08-03',
        'show_data_results' => true,
        'comment' => $html,
        'metadata' => [
            'editor' => [
                'schema_version' => 1,
                'document' => [
                    'type' => 'doc',
                    'content' => [
                        [
                            'type' => 'paragraph',
                            'content' => [
                                ['type' => 'reportIcon', 'attrs' => ['kind' => 'success']],
                                ['type' => 'text', 'text' => ' pH dentro da especificação.'],
                            ],
                        ],
                        [
                            'type' => 'image',
                            'attrs' => [
                                'src' => $svgImage,
                                'width' => '320px',
                            ],
                        ],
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

    visit(route('reports.show', [$team, $currentReport]))
        ->assertSee('Água Clarificada')
        ->click('Relatórios anteriores')
        ->assertPresent('[data-test="report-history-panel"]')
        ->assertPresent('[data-test="history-item-preview"] img.siac-marcador[src*="conformidade.svg"]')
        ->assertPresent('[data-test="history-item-preview"] img:not(.siac-marcador)')
        ->assertSeeIn('[data-test="history-item-preview"]', 'pH dentro da especificação.')
        ->assertPresent('[data-test="history-item-preview"] [data-report-chart-node]')
        ->assertSeeIn('[data-test="history-item-preview"] [data-report-chart-node]', 'Histórico de pH')
        ->assertAttribute('[data-test="history-item-preview"] [data-test="toggle-preview-chart-collapse"]', 'aria-expanded', 'false')
        ->assertSeeIn('[data-test="history-item-preview"] [data-test="toggle-preview-chart-collapse"]', 'Expandir')
        ->click('[data-test="history-item-preview"] [data-test="toggle-preview-chart-collapse"]')
        ->assertAttribute('[data-test="history-item-preview"] [data-test="toggle-preview-chart-collapse"]', 'aria-expanded', 'true')
        ->assertSeeIn('[data-test="history-item-preview"] [data-test="toggle-preview-chart-collapse"]', 'Ocultar')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
