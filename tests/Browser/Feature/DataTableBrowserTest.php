<?php

use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Team;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->user, ['role' => 'admin']);
    $this->user->update(['current_team_id' => $this->team->id]);
    $this->system = MonitoredSystem::query()->create(['team_id' => $this->team->id, 'name' => 'Sistema principal', 'sort_order' => 1, 'is_active' => true]);
    MonitoredSystem::query()->create(['team_id' => $this->team->id, 'name' => 'Sistema seguinte', 'sort_order' => 2, 'is_active' => true]);
    $this->parameter = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'name' => 'pH',
        'tag' => 'PH-001',
        'category' => 'ON',
        'unit' => 'pH',
        'decimals' => 2,
        'alert_1_min' => 6.5,
        'alert_1_max' => 8.5,
        'sort_order' => 1,
        'is_active' => true,
    ]);
    ParameterValue::query()->create(['team_id' => $this->team->id, 'monitored_system_id' => $this->system->id, 'parameter_id' => $this->parameter->id, 'measured_at' => now()->startOfHour(), 'measured_date' => today(), 'value' => 7.5]);
    $this->actingAs($this->user);
});

test('table charts are loaded only when requested and support lines and bars', function () {
    visit(route('data-table.index', $this->team))
        ->assertDontSee('Criar relatório')
        ->assertDontSee('Editar considerações Consucal')
        ->click('Carregar')
        ->assertSee('TAG: PH-001')
        ->assertSee('ON')
        ->assertSee('6,50 - 8,50')
        ->assertDontSee('mín. 6,50')
        ->assertDontSee('máx. 8,50')
        ->assertDontSee('Limite mínimo Al.1')
        ->assertSee($this->team->name.' - '.$this->system->name)
        ->assertDontSee('Sistema:')
        ->assertSeeIn('div:has(> span[role="status"])', '1 de 1 colunas')
        ->assertSeeIn('div:has(> span[role="status"])', 'carregado às')
        ->assertScript(<<<'JS'
            [...document.querySelectorAll('[data-test="data-table-grid"] :is(th, td)')]
                .every((cell) => /^["']?Poppins["']?,/.test(getComputedStyle(cell).fontFamily))
            JS)
        ->screenshot(filename: 'data-table-enhancements')
        ->assertMissing('[data-report-chart-renderer]')
        ->click('[aria-label="Gráfico de linha de pH"]')
        ->assertSee('Leituras do período carregado')
        ->assertSeeIn('[data-test="chart-dialog-limits"]', 'Mínimo: 6,50 pH')
        ->assertSeeIn('[data-test="chart-dialog-limits"]', 'Máximo: 8,50 pH')
        ->assertPresent('[data-report-chart-renderer]')
        ->click('Barras')
        ->assertSeeIn('[data-test="chart-dialog-limits"]', 'Mínimo: 6,50 pH')
        ->assertSeeIn('[data-test="chart-dialog-limits"]', 'Máximo: 8,50 pH')
        ->screenshot(filename: 'data-table-chart')
        ->assertNoJavaScriptErrors();
});

test('table comments can be saved and their changes appear in history', function () {
    visit(route('data-table.index', $this->team))
        ->click('Carregar')
        ->assertSee('PH-001')
        ->click('[title="Comentários"]')
        ->screenshot(filename: 'data-table-comments')
        ->fill('[id^="row-comment-"]', 'Coleta conferida')
        ->click('Salvar comentário')
        ->assertSee('Comentário salvo')
        ->click('Histórico')
        ->assertSee('Coleta conferida')
        ->assertNoJavaScriptErrors();
});

test('table system selection navigation and options work independently', function () {
    visit(route('data-table.index', $this->team))
        ->click('Carregar')
        ->assertSee('PH-001')
        ->click('[aria-label="Selecionar sistemas"]')
        ->click('[aria-label="Selecionar Sistema seguinte"]')
        ->assertSee('Todos os sistemas (2)')
        ->click('button:has-text("Sistema seguinte")')
        ->assertMissing('input[aria-label="Selecionar Sistema principal"]')
        ->click('[title="Sistema anterior"]')
        ->assertSee('PH-001')
        ->click('[title="Próximo sistema"]')
        ->click('[title="Sistema anterior"]')
        ->assertSee('PH-001')
        ->assertAttribute('[aria-label="Habilitar seleção de células em lote"]', 'aria-pressed', 'true')
        ->click('[aria-label="Calcular EWMA em todos os resultados"]')
        ->assertAttribute('[aria-label="Calcular EWMA em todos os resultados"]', 'aria-pressed', 'true')
        ->assertPresent('[data-test="ewma-reload-popover"]')
        ->assertPresent('[data-test="ewma-reload-alert"]')
        ->click('[data-test="ewma-reload-popover"] button:has-text("Recarregar")')
        ->assertMissing('[data-test="ewma-reload-popover"]')
        ->assertNoJavaScriptErrors();
});

test('data entry shows ordered columns, tag, category, Poppins font and clickable EWMA calculation while typing', function () {
    $parameter = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'name' => 'Temperatura',
        'tag' => 'TT-001',
        'category' => 'LAB',
        'unit' => '°C',
        'decimals' => 2,
        'alert_1_min' => 10,
        'alert_1_max' => 30,
        'sort_order' => 2,
        'is_active' => true,
    ]);
    for ($index = 1; $index <= 25; $index++) {
        $at = now()->startOfMinute()->subHours($index);
        ParameterValue::query()->create(['team_id' => $this->team->id, 'monitored_system_id' => $this->system->id, 'parameter_id' => $parameter->id, 'measured_at' => $at, 'measured_date' => $at->toDateString(), 'value' => 10 + $index % 2]);
    }

    $page = visit(route('data-entry.index', $this->team))
        ->assertSee('TAG: TT-001')
        ->assertSee('LAB');

    $headers = $page->script(<<<'JS'
        () => [...document.querySelectorAll('table thead th')].map((el) => el.textContent.trim())
    JS);
    expect($headers)->toBe(['Parâmetro / TAG', 'Origem', 'Unidade', 'Resultado', 'Mínimo', 'Máximo', 'Predição']);

    $allPoppins = $page->script(<<<'JS'
        () => [...document.querySelectorAll('table :is(th, td), input, span, p')]
            .every((el) => /^["']?Poppins["']?,/.test(getComputedStyle(el).fontFamily))
    JS);
    expect($allPoppins)->toBeTrue();

    $page->fill('[aria-label="Resultado de Temperatura"]', '100')
        ->click('[aria-label="Ver cálculo EWMA de Temperatura"]')
        ->assertSee('acima do limite superior')
        ->assertSee('20 leituras anteriores')
        ->assertNoJavaScriptErrors();
});

test('data table automatically scrolls to the bottom when loading and switching systems', function () {
    $secondSystem = MonitoredSystem::query()
        ->where('team_id', $this->team->id)
        ->where('name', 'Sistema seguinte')
        ->firstOrFail();

    $secondParameter = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $secondSystem->id,
        'name' => 'Condutividade',
        'tag' => 'COND-002',
        'category' => 'LAB',
        'unit' => 'uS/cm',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    for ($index = 1; $index <= 35; $index++) {
        $measuredAt = now()->startOfHour()->subHours($index);

        ParameterValue::query()->create([
            'team_id' => $this->team->id,
            'monitored_system_id' => $this->system->id,
            'parameter_id' => $this->parameter->id,
            'measured_at' => $measuredAt,
            'measured_date' => $measuredAt->toDateString(),
            'value' => 7.0 + ($index * 0.01),
        ]);

        ParameterValue::query()->create([
            'team_id' => $this->team->id,
            'monitored_system_id' => $secondSystem->id,
            'parameter_id' => $secondParameter->id,
            'measured_at' => $measuredAt,
            'measured_date' => $measuredAt->toDateString(),
            'value' => 200 + $index,
        ]);
    }

    $readScrollMetrics = <<<'JS'
        () => {
            const container = document.querySelector('[data-test="data-table-scroll"]');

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

    $page = visit(route('data-table.index', $this->team))
        ->click('Carregar')
        ->assertSee('TAG: PH-001');

    $firstMetrics = $page->script($readScrollMetrics);

    expect($firstMetrics)->not->toBeNull()
        ->and($firstMetrics['scrollHeight'])->toBeGreaterThan($firstMetrics['clientHeight'])
        ->and($firstMetrics['scrollTop'])->toBeGreaterThan(0)
        ->and($firstMetrics['scrollTop'] + $firstMetrics['clientHeight'])->toBeGreaterThanOrEqual($firstMetrics['scrollHeight'] - 2);

    $page->click('[title="Próximo sistema"]')
        ->assertSee('TAG: COND-002');

    $secondMetrics = $page->script($readScrollMetrics);

    expect($secondMetrics)->not->toBeNull()
        ->and($secondMetrics['scrollHeight'])->toBeGreaterThan($secondMetrics['clientHeight'])
        ->and($secondMetrics['scrollTop'])->toBeGreaterThan(0)
        ->and($secondMetrics['scrollTop'] + $secondMetrics['clientHeight'])->toBeGreaterThanOrEqual($secondMetrics['scrollHeight'] - 2);

    $page->click('[aria-label="Selecionar sistemas"]')
        ->click('button:has-text("Sistema principal")')
        ->assertSee('TAG: PH-001');

    $backMetrics = $page->script($readScrollMetrics);

    expect($backMetrics)->not->toBeNull()
        ->and($backMetrics['scrollTop'])->toBeGreaterThan(0)
        ->and($backMetrics['scrollTop'] + $backMetrics['clientHeight'])->toBeGreaterThanOrEqual($backMetrics['scrollHeight'] - 2);

    $page->assertNoJavaScriptErrors();
});
