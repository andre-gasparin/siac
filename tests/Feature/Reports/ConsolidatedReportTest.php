<?php

use App\Features\Reports\Events\ReportDeliveryUpdatedEvent;
use App\Features\Reports\Notifications\ReportAccessNotification;
use App\Infrastructure\AI\GeminiService;
use App\Jobs\SendReportRecipientEmail;
use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\ParameterValuesComment;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportComment;
use App\Models\ReportCommentRevision;
use App\Models\ReportItem;
use App\Models\ReportItemRevision;
use App\Models\ReportRecipient;
use App\Models\ReportSuggestion;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->member = User::factory()->create(['is_admin' => false]);
    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->admin, ['role' => 'admin']);
    $this->team->members()->attach($this->member, ['role' => 'member']);
    $this->admin->update(['current_team_id' => $this->team->id]);
    $this->system = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Água bruta',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $this->otherSystem = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Água tratada',
        'sort_order' => 2,
        'is_active' => true,
    ]);
    $this->parameter = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'name' => 'Turbidez',
        'unit' => 'NTU',
        'decimals' => 2,
        'alert_1_min' => 0,
        'alert_1_max' => 5,
        'sort_order' => 1,
        'is_active' => true,
    ]);
});

function createConsolidatedReport(object $test): Report
{
    $test->actingAs($test->admin)
        ->post(route('reports.store', $test->team), ['date_reference' => '2026-08-04'])
        ->assertRedirect();

    return Report::query()->firstOrFail();
}

test('administrator creates one report per date and sees every active system', function () {
    $report = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->post(route('reports.store', $this->team), ['date_reference' => '2026-08-04'])
        ->assertRedirect(route('reports.show', [$this->team, $report]));

    expect(Report::query()->count())->toBe(1)
        ->and(ReportActivity::query()->where('action', 'report.created')->count())->toBe(1);

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->has('systems', 2)
            ->has('intendedRecipients', 2)
            ->where('systems.0.name', 'Água bruta')
            ->where('systems.0.item', null));

    $this->actingAs($this->member)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertForbidden();
});

test('report index lists only reports from the current company and filters correctly', function () {
    $report = createConsolidatedReport($this);
    $reportCompleted = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório Especial',
        'date_reference' => '2026-08-01',
        'status' => 'completed',
    ]);
    $otherTeam = Team::factory()->create();
    Report::query()->create([
        'team_id' => $otherTeam->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório externo',
        'date_reference' => '2026-08-05',
        'status' => 'draft',
    ]);

    $this->actingAs($this->admin)
        ->get(route('reports.index', $this->team))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Index')
            ->has('reports.data', 2));

    $this->actingAs($this->admin)
        ->get(route('reports.index', ['current_team' => $this->team, 'status' => 'completed']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Index')
            ->has('reports.data', 1)
            ->where('reports.data.0.id', $reportCompleted->id));

    $this->actingAs($this->admin)
        ->get(route('reports.index', ['current_team' => $this->team, 'search' => 'Especial']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Index')
            ->has('reports.data', 1)
            ->where('reports.data.0.id', $reportCompleted->id));

    $this->actingAs($this->member)
        ->get(route('reports.index', $this->team))
        ->assertForbidden();
});

test('visibility is explicit and saving a consideration enables the system with a revision', function () {
    $report = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->system->id,
            'show_data_results' => false,
        ])->assertOk()->assertJsonPath('show_data_results', false);

    $item = ReportItem::query()->firstOrFail();
    expect($item->show_data_results)->toBeFalse();

    $this->actingAs($this->admin)
        ->putJson(route('reports.editor.update', $this->team), [
            'date_reference' => '2026-08-04',
            'system_id' => $this->system->id,
            'document' => [
                'type' => 'doc',
                'content' => [[
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => 'Operação normal.']],
                ]],
            ],
            'html' => '<p>Operação normal.</p>',
            'hide_data' => false,
            'is_stopped' => false,
        ])->assertOk()->assertJsonPath('item.show_data_results', true);

    expect($item->refresh()->show_data_results)->toBeTrue()
        ->and(ReportItemRevision::query()->whereBelongsTo($item)->count())->toBeGreaterThanOrEqual(2)
        ->and(ReportActivity::query()->where('action', 'consideration.updated')->exists())->toBeTrue();
});

test('administrator can toggle hide_data for a system from report view', function () {
    $report = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->system->id,
            'hide_data' => true,
        ])->assertOk()
        ->assertJsonPath('hide_data', true);

    $item = ReportItem::query()->where('monitored_system_id', $this->system->id)->firstOrFail();
    expect($item->hide_data)->toBeTrue();

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->system->id,
            'hide_data' => false,
        ])->assertOk()
        ->assertJsonPath('hide_data', false);

    expect($item->refresh()->hide_data)->toBeFalse()
        ->and(ReportActivity::query()->where('action', 'system.data_hidden')->exists())->toBeTrue()
        ->and(ReportActivity::query()->where('action', 'system.data_shown')->exists())->toBeTrue();
});

test('system with existing comment can be disabled and retains comment but is omitted from client preview', function () {
    $report = createConsolidatedReport($this);

    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Comentário existente</p>',
    ]);

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->system->id,
            'show_data_results' => false,
        ])->assertOk()->assertJsonPath('show_data_results', false);

    expect($item->refresh()->show_data_results)->toBeFalse()
        ->and($item->comment)->toBe('<p>Comentário existente</p>');

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->has('systems', 0));
});

test('system data and seven day charts are scoped to the report company', function () {
    $report = createConsolidatedReport($this);
    ParameterValue::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter->id,
        'measured_at' => '2026-08-04 07:00:00',
        'measured_date' => '2026-08-04',
        'value' => 4.17,
        'source_type' => 'manual',
    ]);

    $this->actingAs($this->admin)
        ->getJson(route('reports.systems.data', [$this->team, $report, $this->system]))
        ->assertOk()
        ->assertJsonPath('parameters.0.alert_1_max', 5)
        ->assertJsonPath('rows.0.values.'.$this->parameter->id, 4.17);

    $this->actingAs($this->admin)
        ->getJson(route('reports.systems.chart', [
            $this->team,
            $report,
            $this->system,
            'parameter_id' => $this->parameter->id,
            'type' => 'bar',
        ]))->assertOk()
        ->assertJsonPath('series.0.chart_type', 'bar')
        ->assertJsonPath('series.0.min_val', 0)
        ->assertJsonPath('series.0.max_val', 5)
        ->assertJsonPath('series.0.data.0.timestamp', '2026-08-04T07:00:00')
        ->assertJsonPath('series.0.data.0.formatted_time', '04/08/2026 07:00')
        ->assertJsonPath('series.0.data.0.value', 4.17);
});

test('finalization snapshots active members into individual recipients and queues delivery jobs once', function () {
    $report = createConsolidatedReport($this);
    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
    ]);
    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('reports.finalize', [$this->team, $report]))
        ->assertRedirect();

    expect($report->refresh()->status)->toBe('completed')
        ->and(ReportRecipient::query()->count())->toBe(2)
        ->and(ReportRecipient::query()->pluck('token_hash')->unique()->count())->toBe(2);
    Queue::assertPushed(SendReportRecipientEmail::class, 2);

    $this->actingAs($this->admin)
        ->post(route('reports.finalize', [$this->team, $report]))
        ->assertRedirect();
    Queue::assertPushed(SendReportRecipientEmail::class, 2);
});

test('public token identifies comments and stops working after recipient revocation', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Resultados estáveis.</p>',
    ]);
    $report->update(['status' => 'completed', 'finished_at' => now()]);
    $token = 'public-token-for-member';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $this->get(route('reports.public.show', $token))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Public')
            ->has('systems', 1)
            ->where('recipient.email', $this->member->email));

    $this->post(route('reports.public.comments.store', $token), [
        'report_item_id' => $item->id,
        'body' => '<script>alert(1)</script> Minha observação',
        'email' => 'spoof@example.com',
    ])->assertRedirect();

    $comment = ReportComment::query()->firstOrFail();
    expect($comment->report_recipient_id)->toBe($recipient->id)
        ->and($comment->user_id)->toBe($this->member->id)
        ->and($comment->body)->toBe('<script>alert(1)</script> Minha observação');

    $this->team->members()->detach($this->member);
    $this->actingAs($this->member)
        ->get(route('reports.user.show', [$this->team, $report]))
        ->assertForbidden();
    $this->get(route('reports.public.show', $token))->assertOk();

    $recipient->update(['revoked_at' => now()]);
    $this->get(route('reports.public.show', $token))->assertNotFound();
});

test('administrator can preview client report and disabled systems are omitted', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $enabledItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Sistema ativo</p>',
    ]);

    $disabledItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => false,
        'comment' => '<p>Sistema desabilitado</p>',
    ]);

    // Member cannot access admin preview
    $this->actingAs($this->member)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertForbidden();

    // Admin can access preview
    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('isPreview', true)
            ->has('systems', 1)
            ->where('systems.0.id', $this->system->id)
            ->where('recipient.email', $this->admin->email));

    // Admin can comment in preview
    $this->actingAs($this->admin)
        ->post(route('reports.preview.comments.store', [$this->team, $report]), [
            'report_item_id' => $enabledItem->id,
            'body' => 'Comentário do admin em modo preview',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('report_comments', [
        'report_item_id' => $enabledItem->id,
        'user_id' => $this->admin->id,
        'body' => 'Comentário do admin em modo preview',
    ]);
});

test('report agent creates reviewable corrections and applies only an accepted current suggestion', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Os resultado está normal.</p>',
    ]);
    app()->instance(GeminiService::class, new class extends GeminiService
    {
        public function __construct() {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [[
                'item_id' => ReportItem::query()->value('id'),
                'original_text' => 'resultado está',
                'replacement_text' => 'resultados estão',
                'reason' => 'Concordância nominal e verbal.',
            ]]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'proofread',
        ])->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('suggestions.0.system_id', $this->system->id);

    $suggestion = ReportSuggestion::query()->firstOrFail();
    expect($item->refresh()->comment)->toContain('resultado está');

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestion]), [
            'decision' => 'accept',
        ])->assertOk()->assertJsonPath('status', 'accepted');

    expect($item->refresh()->comment)->toContain('resultados estão')
        ->and(ReportActivity::query()->where('action', 'suggestion.accepted')->exists())->toBeTrue();
});

test('consolidated report agent creates suggestions only for enabled systems and ignores disabled systems', function () {
    $report = createConsolidatedReport($this);

    // Enabled system item
    $enabledItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Operação estável no período.</p>',
    ]);

    // Disabled system item
    $disabledItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => false,
        'comment' => '<p>Sistema desabilitado.</p>',
    ]);

    app()->instance(GeminiService::class, new class($enabledItem, $disabledItem) extends GeminiService
    {
        public function __construct(private $enabledItem, private $disabledItem) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [
                [
                    'item_id' => $this->enabledItem->id,
                    'original_text' => 'Operação estável no período.',
                    'replacement_text' => 'Operação estável e dentro das metas.',
                    'reason' => 'Melhoria de redação.',
                ],
                [
                    'item_id' => $this->disabledItem->id,
                    'original_text' => 'Sistema desabilitado.',
                    'replacement_text' => 'Tentativa em sistema desabilitado.',
                    'reason' => 'Inválido.',
                ],
            ]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'normal',
            'instruction' => 'Faça o comentário das considerações do relatório',
        ])->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('suggestions.0.system_id', $this->system->id);

    expect(ReportSuggestion::query()->where('report_item_id', $disabledItem->id)->exists())->toBeFalse()
        ->and(ReportSuggestion::query()->where('report_item_id', $enabledItem->id)->exists())->toBeTrue();
});

test('consolidated report agent creates and accepts suggestion on previously empty comment', function () {
    $report = createConsolidatedReport($this);

    $emptyItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => null,
    ]);

    app()->instance(GeminiService::class, new class($emptyItem) extends GeminiService
    {
        public function __construct(private $emptyItem) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [
                [
                    'item_id' => $this->emptyItem->id,
                    'original_text' => '',
                    'replacement_text' => 'Novo comentário gerado pela IA para sistema ativo.',
                    'reason' => 'Geração inicial de considerações.',
                ],
            ]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'normal',
            'instruction' => 'Faça o comentário das considerações do relatório',
        ])->assertOk()
        ->assertJsonPath('count', 1);

    $suggestion = ReportSuggestion::query()->where('report_item_id', $emptyItem->id)->firstOrFail();
    expect($suggestion->original_text)->toBe('');

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestion]), [
            'decision' => 'accept',
        ])->assertOk()->assertJsonPath('status', 'accepted');

    expect($emptyItem->refresh()->comment)->toContain('Novo comentário gerado pela IA para sistema ativo.');
});

test('consolidated report agent responds to questions about its capabilities', function () {
    $report = createConsolidatedReport($this);

    app()->instance(GeminiService::class, new class extends GeminiService
    {
        public function __construct() {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return [
                'message' => 'Olá! Como agente de relatórios, posso elaborar comentários para sistemas habilitados, melhorar textos existentes, realizar correção ortográfica e analisar parâmetros.',
                'suggestions' => [],
                'tool_calls' => [],
            ];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'normal',
            'instruction' => 'Quais suas funções?',
        ])->assertOk()
        ->assertJsonPath('count', 0)
        ->assertJsonPath('message', fn ($msg) => str_contains((string) $msg, 'elaborar comentários'));
});

test('consolidated report agent executes tools across any system and records activities', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Comentário da água bruta.</p>',
    ]);

    app()->instance(GeminiService::class, new class extends GeminiService
    {
        private int $calls = 0;

        public function __construct() {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            $this->calls++;
            if ($this->calls === 1) {
                return [
                    'message' => 'Vou pesquisar as métricas.',
                    'tool_calls' => [
                        [
                            'name' => 'get_operational_metrics',
                            'arguments' => [
                                'system_id' => MonitoredSystem::query()->value('id'),
                                'start_date' => '2026-08-01',
                                'end_date' => '2026-08-04',
                            ],
                        ],
                    ],
                ];
            }

            return [
                'message' => 'Analisei as métricas de água bruta e o comportamento está normal.',
                'suggestions' => [],
                'tool_calls' => [],
            ];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'normal',
            'instruction' => 'Analise os dados de água bruta',
        ])->assertOk()
        ->assertJsonPath('message', 'Analisei as métricas de água bruta e o comportamento está normal.')
        ->assertJsonPath('activity.0.tool', 'get_operational_metrics')
        ->assertJsonPath('activity.0.label', fn ($label) => str_contains((string) $label, 'Água bruta'));
});

test('administrator can group a system into a primary system and clear comments', function () {
    $report = createConsolidatedReport($this);

    // Create item with comment for otherSystem
    $otherItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Comentário da água tratada</p>',
    ]);

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->otherSystem->id,
            'parent_system_id' => $this->system->id,
            'clear_comment' => true,
        ])->assertOk()
        ->assertJsonPath('show_data_results', true)
        ->assertJsonPath('parent_report_item_id', fn ($id) => $id !== null);

    expect($otherItem->refresh()->comment)->toBeNull()
        ->and($otherItem->parentReportItem->monitored_system_id)->toBe($this->system->id);
});

test('grouped system reorders parameters matching primary names first and non-matching at the end', function () {
    $report = createConsolidatedReport($this);

    // Primary system parameter 1: Turbidez (sort_order 1, from beforeEach)
    // Primary system parameter 2: pH (sort_order 2)
    $paramPh = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'name' => 'pH',
        'unit' => '',
        'decimals' => 2,
        'sort_order' => 2,
        'is_active' => true,
    ]);

    // Child system parameter 1: Condutividade (sort_order 1) - matches primary param
    // Child system parameter 2: Pressão (sort_order 2) - new param
    $paramChildCond = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->otherSystem->id,
        'name' => 'Turbidez', // matches $this->parameter (name 'Turbidez')
        'unit' => 'NTU',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);
    $paramChildPress = Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->otherSystem->id,
        'name' => 'Pressão',
        'unit' => 'bar',
        'decimals' => 1,
        'sort_order' => 2,
        'is_active' => true,
    ]);

    // Group otherSystem under system
    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->otherSystem->id,
            'parent_system_id' => $this->system->id,
        ])->assertOk();

    $response = $this->actingAs($this->admin)
        ->getJson(route('reports.systems.data', [$this->team, $report, $this->system]))
        ->assertOk();

    $parameters = $response->json('parameters');
    $parameterNames = array_column($parameters, 'name');

    // Expected order: Turbidez (primary), Turbidez (child), pH (primary), Pressão (child)
    expect($parameterNames[0])->toBe('Turbidez')
        ->and($parameterNames[1])->toBe('Turbidez')
        ->and($parameterNames[2])->toBe('pH')
        ->and($parameterNames[3])->toBe('Pressão');
});

test('administrator can ungroup a grouped system', function () {
    $report = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->otherSystem->id,
            'parent_system_id' => $this->system->id,
        ])->assertOk();

    $otherItem = ReportItem::query()->where('monitored_system_id', $this->otherSystem->id)->first();
    expect($otherItem->parent_report_item_id)->not->toBeNull();

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->otherSystem->id,
            'parent_system_id' => null,
        ])->assertOk();

    expect($otherItem->refresh()->parent_report_item_id)->toBeNull();
});

test('administrator can add and remove recipient on a report', function () {
    $report = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.store', [$this->team, $report]), [
            'email' => 'gerente@innova.com',
            'name' => 'Carlos Gerente',
        ])
        ->assertRedirect();

    $recipient = ReportRecipient::query()
        ->where('report_id', $report->id)
        ->where('email', 'gerente@innova.com')
        ->firstOrFail();

    expect($recipient->name)->toBe('Carlos Gerente')
        ->and($recipient->revoked_at)->toBeNull();

    $this->actingAs($this->admin)
        ->delete(route('reports.recipients.destroy', [$this->team, $report, $recipient]))
        ->assertRedirect();

    expect(ReportRecipient::query()->whereKey($recipient->id)->exists())->toBeFalse();
});

test('new report inherits active recipients from previous report', function () {
    $report1 = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.store', [$this->team, $report1]), [
            'email' => 'diretor@innova.com',
            'name' => 'Diretor Innova',
        ])
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->post(route('reports.store', [$this->team]), [
            'date_reference' => '2026-08-05',
        ])
        ->assertRedirect();

    $report2 = Report::query()->whereDate('date_reference', '2026-08-05')->firstOrFail();

    expect(ReportRecipient::query()->where('report_id', $report2->id)->where('email', 'diretor@innova.com')->exists())->toBeTrue();
});

test('administrator can list unique used recipient emails from other reports of the same team', function () {
    $report1 = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 1',
        'date_reference' => '2026-08-01',
        'status' => 'draft',
    ]);
    $report2 = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 2',
        'date_reference' => '2026-08-02',
        'status' => 'draft',
    ]);
    $currentReport = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório Atual',
        'date_reference' => '2026-08-03',
        'status' => 'draft',
    ]);

    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report1->id,
        'name' => 'Maria Antiga',
        'email' => 'maria@empresa.com',
        'access_token' => 'token-maria-1',
        'token_hash' => hash('sha256', 'token-maria-1'),
    ]);
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report1->id,
        'name' => 'João Silva',
        'email' => 'joao@empresa.com',
        'access_token' => 'token-joao-1',
        'token_hash' => hash('sha256', 'token-joao-1'),
    ]);
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report2->id,
        'name' => 'Maria Atualizada',
        'email' => 'maria@empresa.com',
        'access_token' => 'token-maria-2',
        'token_hash' => hash('sha256', 'token-maria-2'),
    ]);
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $currentReport->id,
        'name' => 'Apenas Atual',
        'email' => 'apenas-atual@empresa.com',
        'access_token' => 'token-atual-1',
        'token_hash' => hash('sha256', 'token-atual-1'),
    ]);

    $otherTeam = Team::factory()->create();
    $otherTeamReport = Report::query()->create([
        'team_id' => $otherTeam->id,
        'created_by' => $this->admin->id,
        'title' => 'Outro Cliente',
        'date_reference' => '2026-08-01',
        'status' => 'draft',
    ]);
    ReportRecipient::query()->create([
        'team_id' => $otherTeam->id,
        'report_id' => $otherTeamReport->id,
        'name' => 'Externo',
        'email' => 'outro-cliente@externo.com',
        'access_token' => 'token-externo-1',
        'token_hash' => hash('sha256', 'token-externo-1'),
    ]);

    $response = $this->actingAs($this->admin)
        ->getJson(route('reports.recipients.used-emails', [$this->team, $currentReport]))
        ->assertOk();

    $emails = collect($response->json('emails'));

    expect($emails)->toHaveCount(2)
        ->and($emails->pluck('email')->all())->toBe(['joao@empresa.com', 'maria@empresa.com'])
        ->and($emails->firstWhere('email', 'maria@empresa.com')['name'])->toBe('Maria Atualizada')
        ->and($emails->firstWhere('email', 'maria@empresa.com')['reports_count'])->toBe(2)
        ->and($emails->firstWhere('email', 'joao@empresa.com')['reports_count'])->toBe(1);
});

test('non-admin member cannot list used recipient emails', function () {
    $report = createConsolidatedReport($this);

    $this->actingAs($this->member)
        ->getJson(route('reports.recipients.used-emails', [$this->team, $report]))
        ->assertForbidden();
});

test('administrator can resend report individually to a specific recipient', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Carlos Gerente',
        'email' => 'gerente@innova.com',
        'access_token' => 'individual-token-123',
        'token_hash' => hash('sha256', 'individual-token-123'),
    ]);

    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.resend', [$this->team, $report, $recipient]))
        ->assertRedirect();

    Queue::assertPushed(SendReportRecipientEmail::class, function ($job) use ($recipient) {
        return $job->recipientId === $recipient->id;
    });
});

test('external recipient without user_id can access public report via token', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
    ]);

    $token = 'external-token-unique-xyz';
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => null,
        'name' => 'Visitante Externo',
        'email' => 'visitante@externo.com',
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $this->get(route('reports.public.show', $token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Public')
            ->where('recipient.email', 'visitante@externo.com'));
});

test('new report inherits hide_data defaults from the previous report and starts active when none exists', function () {
    $firstReport = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $firstReport]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('systems.0.item', null)
            ->where('systems.0.default_hide_data', false)
            ->where('systems.1.default_hide_data', false));

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $firstReport]), [
            'system_id' => $this->system->id,
            'hide_data' => true,
        ])
        ->assertOk()
        ->assertJsonPath('hide_data', true)
        ->assertJsonPath('show_data_results', false);

    $this->actingAs($this->admin)
        ->post(route('reports.store', $this->team), ['date_reference' => '2026-08-05'])
        ->assertRedirect();

    $secondReport = Report::query()->whereDate('date_reference', '2026-08-05')->firstOrFail();

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $secondReport]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('systems.0.default_hide_data', true)
            ->where('systems.1.default_hide_data', false));

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $secondReport]), [
            'system_id' => $this->system->id,
            'show_data_results' => true,
        ])
        ->assertOk()
        ->assertJsonPath('show_data_results', true)
        ->assertJsonPath('hide_data', true);
});

test('hide_data keeps table data available for expansion in preview and user views while flagging initial collapsed state', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'hide_data' => true,
        'comment' => '<p>Consideração mantida</p>',
    ]);

    ParameterValue::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter->id,
        'measured_at' => '2026-08-04 07:00:00',
        'measured_date' => '2026-08-04',
        'value' => 4.17,
        'source_type' => 'manual',
    ]);

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('systems.0.item.hide_data', true)
            ->where('systems.0.item.comment', '<p>Consideração mantida</p>')
            ->has('dataBySystem.'.$this->system->id.'.rows', 1));

    $this->actingAs($this->member)
        ->get(route('reports.user.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/UserShow')
            ->where('systems.0.item.hide_data', true)
            ->where('systems.0.item.comment', '<p>Consideração mantida</p>')
            ->has('dataBySystem.'.$this->system->id.'.rows', 1));
});

test('report show provides dataCountsBySystem and system data includes timestamp observations', function () {
    $report = createConsolidatedReport($this);

    ParameterValue::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'parameter_id' => $this->parameter->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'value' => 4.2,
        'source_type' => 'manual',
    ]);

    ParameterValuesComment::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->system->id,
        'measured_at' => '2026-08-04 08:00:00',
        'measured_date' => '2026-08-04',
        'comment' => 'Troca de filtro realizada às 08h.',
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('issuerName', $this->admin->name)
            ->where('dataCountsBySystem.'.$this->system->id, 1)
            ->where('dataCountsBySystem.'.$this->otherSystem->id, 0));

    $this->actingAs($this->admin)
        ->getJson(route('reports.systems.data', [
            $this->team,
            $report,
            $this->system,
            'start_date' => '2026-08-04',
            'end_date' => '2026-08-04',
        ]))
        ->assertOk()
        ->assertJsonPath('rows.0.has_comments', true)
        ->assertJsonPath('rows.0.comments.0.comment', 'Troca de filtro realizada às 08h.')
        ->assertJsonPath('rows.0.comments.0.system_name', 'Água bruta');
});

test('grouping brings target system into source, merges saved considerations, reparents nested children, and ungrouping preserves comments', function () {
    $report = createConsolidatedReport($this);

    $thirdSystem = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Água clarificada',
        'sort_order' => 3,
        'is_active' => true,
    ]);
    $fourthSystem = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Filtros',
        'sort_order' => 4,
        'is_active' => true,
    ]);

    $parentItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração A</p>',
        'metadata' => ['editor' => ['schema_version' => 1, 'document' => [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Consideração A']]]],
        ]]],
    ]);

    $otherItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração B</p>',
        'metadata' => ['editor' => ['schema_version' => 1, 'document' => [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Consideração B']]]],
        ]]],
    ]);

    $thirdItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $thirdSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração C</p>',
    ]);

    $fourthItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $fourthSystem->id,
        'parent_report_item_id' => $thirdItem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração C</p>',
    ]);

    // Bring otherSystem into $this->system preserving considerations
    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->otherSystem->id,
            'parent_system_id' => $this->system->id,
            'clear_comment' => false,
        ])->assertOk();

    expect($parentItem->refresh()->comment)->toBe('<p>Consideração A</p><p>Consideração B</p>')
        ->and($parentItem->metadata['editor']['document']['content'])->toHaveCount(2)
        ->and($otherItem->refresh()->parent_report_item_id)->toBe($parentItem->id)
        ->and($otherItem->comment)->toBe('<p>Consideração A</p><p>Consideração B</p>');

    // Bring thirdSystem (which already has fourthSystem grouped under it) into $this->system
    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $thirdSystem->id,
            'parent_system_id' => $this->system->id,
            'clear_comment' => false,
        ])->assertOk();

    expect($thirdItem->refresh()->parent_report_item_id)->toBe($parentItem->id)
        ->and($fourthItem->refresh()->parent_report_item_id)->toBe($parentItem->id)
        ->and($parentItem->refresh()->comment)->toBe('<p>Consideração A</p><p>Consideração B</p><p>Consideração C</p>');

    // Removing the current parent promotes the first remaining child and keeps saved considerations
    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->system->id,
            'parent_system_id' => null,
        ])->assertOk();

    expect($parentItem->refresh()->parent_report_item_id)->toBeNull()
        ->and($otherItem->refresh()->parent_report_item_id)->toBeNull()
        ->and($thirdItem->refresh()->parent_report_item_id)->toBe($otherItem->id)
        ->and($fourthItem->refresh()->parent_report_item_id)->toBe($otherItem->id)
        ->and($parentItem->comment)->toContain('Consideração A')
        ->and($otherItem->comment)->toContain('Consideração A');
});

test('preview exposes is_own and notified_at on comments and can notify recipients about selected interactions', function () {
    Queue::fake();

    $report = createConsolidatedReport($this);
    $report->update([
        'status' => 'completed',
        'finished_at' => now(),
    ]);

    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Texto</p>',
    ]);

    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Cliente Teste',
        'email' => 'cliente@example.com',
        'access_token' => 'preview-notify-token',
        'token_hash' => hash('sha256', 'preview-notify-token'),
    ]);

    $ownComment = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $item->id,
        'user_id' => $this->admin->id,
        'body' => 'Ajuste confirmado pela equipe Consucal.',
    ]);

    $otherComment = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $item->id,
        'user_id' => $this->member->id,
        'body' => 'Dúvida do cliente.',
    ]);

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('systems.0.item.comments.0.id', $ownComment->id)
            ->where('systems.0.item.comments.0.is_own', true)
            ->where('systems.0.item.comments.0.notified_at', null)
            ->where('systems.0.item.comments.1.id', $otherComment->id)
            ->where('systems.0.item.comments.1.is_own', false));

    // Cannot notify another author's comment
    $this->actingAs($this->admin)
        ->post(route('reports.preview.interactions.notify', [$this->team, $report]), [
            'comment_ids' => [$otherComment->id],
        ])
        ->assertSessionHasErrors('comment_ids');

    // Can notify own interaction on completed report
    $this->actingAs($this->admin)
        ->post(route('reports.preview.interactions.notify', [$this->team, $report]), [
            'comment_ids' => [$ownComment->id],
        ])
        ->assertRedirect();

    expect($ownComment->refresh()->notified_at)->not->toBeNull();

    Queue::assertPushed(SendReportRecipientEmail::class, function (SendReportRecipientEmail $job) {
        return count($job->interactions) === 1
            && $job->interactions[0]['system'] === 'Água bruta'
            && $job->interactions[0]['organization'] === 'Consucal'
            && $job->deliveryType === 'interactions'
            && $job->notificationSequence === 1;
    });

    $this->assertDatabaseHas('report_activities', [
        'report_id' => $report->id,
        'action' => 'interactions.notified',
    ]);
});

test('preview rejects notifying interactions while report is still a draft', function () {
    Queue::fake();

    $report = createConsolidatedReport($this);

    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Texto</p>',
    ]);

    $ownComment = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $item->id,
        'user_id' => $this->admin->id,
        'body' => 'Comentário em rascunho.',
    ]);

    $this->actingAs($this->admin)
        ->post(route('reports.preview.interactions.notify', [$this->team, $report]), [
            'comment_ids' => [$ownComment->id],
        ])
        ->assertSessionHasErrors('report');

    Queue::assertNothingPushed();
});

test('public report access tracks first access, IP address, and access count across visits', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
    ]);

    $token = 'tracked-individual-token-abc';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Equipe Operacao',
        'email' => 'operacao@innova.com',
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get(route('reports.public.show', $token))
        ->assertOk();

    $recipient->refresh();
    $firstAccessAt = $recipient->first_accessed_at;

    expect($firstAccessAt)->not->toBeNull()
        ->and($recipient->first_accessed_ip)->toBe('203.0.113.10')
        ->and($recipient->last_accessed_ip)->toBe('203.0.113.10')
        ->and($recipient->access_count)->toBe(1);

    $this->travel(5)->minutes();

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
        ->get(route('reports.public.show', $token))
        ->assertOk();

    $recipient->refresh();

    expect($recipient->first_accessed_at?->toIso8601String())->toBe($firstAccessAt?->toIso8601String())
        ->and($recipient->first_accessed_ip)->toBe('203.0.113.10')
        ->and($recipient->last_accessed_ip)->toBe('198.51.100.25')
        ->and($recipient->access_count)->toBe(2);
});

test('report show and preview expose deliveryHistory with queued and sent events', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Laboratorio Quimico',
        'email' => 'lab@innova.com',
        'access_token' => 'history-token-456',
        'token_hash' => hash('sha256', 'history-token-456'),
    ]);

    Notification::fake();

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.resend', [$this->team, $report, $recipient]))
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->has('deliveryHistory', 2)
            ->where('deliveryHistory.0.status', 'sent')
            ->where('deliveryHistory.0.delivery_type', 'resend_individual')
            ->where('deliveryHistory.0.recipient_email', 'lab@innova.com')
            ->where('deliveryHistory.1.status', 'queued'));

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->has('deliveryHistory', 2));
});

test('report access notification renders custom blade email view with individual token link', function () {
    $this->team->update(['name' => 'Innova - Un. Triunfo']);

    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $token = 'custom-email-token-789';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Marcos Almeida',
        'email' => 'engenharia@innova.com',
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $notification = new ReportAccessNotification(
        recipient: $recipient,
        interactions: [
            [
                'system_id' => $this->system->id,
                'system' => 'Água bruta',
                'system_order' => 1,
                'author' => 'Ricardo Costa',
                'organization' => 'Consucal',
                'created_at' => '2026-12-04T17:10:00Z',
                'body' => 'Texto privado que nao deve vazar no e-mail.',
            ],
        ],
        deliveryType: 'interactions',
        notificationSequence: 1,
    );

    $mailMessage = $notification->toMail($recipient);
    $html = view($mailMessage->view[0], $mailMessage->viewData)->render();

    expect($mailMessage->view)->toBe(['emails.reports.access', 'emails.reports.access-text'])
        ->and($mailMessage->subject)->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 04/08/2026 (Innova - Un. Triunfo) 💬 01')
        ->and($mailMessage->from)->toBe([config('mail.from.address'), 'Consucal | SIAC'])
        ->and($html)->toContain('Olá, Marcos.')
        ->and($html)->toContain('Innova – Unidade Triunfo')
        ->and($html)->toContain('Relatório comentado')
        ->and($html)->toContain('Ricardo Costa')
        ->and($html)->toContain('04/12/2026 às 14h10')
        ->and($html)->toContain(route('reports.public.show', ['token' => $token]))
        ->and($html)->not->toContain('Texto privado que nao deve vazar no e-mail.');
});

test('report show and preview include currentTeam logoUrl when team has a logo', function () {
    $this->team->update(['logo_path' => 'team-logos/innova.png']);
    $expectedLogoUrl = $this->team->fresh()->logoUrl();

    $report = createConsolidatedReport($this);

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('currentTeam.logoUrl', $expectedLogoUrl));

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('currentTeam.logoUrl', $expectedLogoUrl)
            ->where('report.team_logo_url', $expectedLogoUrl));
});

test('recipients expose is_queued while delivery job is pending and clear when finished', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Destinatario Fila',
        'email' => 'fila@innova.com',
        'access_token' => 'queued-token-123',
        'token_hash' => hash('sha256', 'queued-token-123'),
    ]);

    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.resend', [$this->team, $report, $recipient]))
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('recipients.0.is_queued', true));

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('recipients.0.is_queued', true));

    $queuedActivity = ReportActivity::query()
        ->where('report_id', $report->id)
        ->where('action', 'delivery.queued')
        ->latest('id')
        ->firstOrFail();

    Notification::fake();
    (new SendReportRecipientEmail($recipient->id, (string) $queuedActivity->metadata['batch'], [], 'resend_individual'))->handle();

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('recipients.0.is_queued', false)
            ->where('recipients.0.send_count', 1));
});

test('delivery failure clears queued state and exposes failure status even with many activities or on resend', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Falha Destinatário',
        'email' => 'falha@innova.com',
        'access_token' => 'failure-state-token-123',
        'token_hash' => hash('sha256', 'failure-state-token-123'),
    ]);

    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.resend', [$this->team, $report, $recipient]))
        ->assertRedirect();

    $queuedActivity = ReportActivity::query()
        ->where('report_id', $report->id)
        ->where('action', 'delivery.queued')
        ->latest('id')
        ->firstOrFail();

    for ($i = 0; $i < 105; $i++) {
        ReportActivity::query()->create([
            'team_id' => $this->team->id,
            'report_id' => $report->id,
            'action' => 'delivery.sent',
            'metadata' => ['batch' => 'other-batch-'.$i],
        ]);
    }

    (new SendReportRecipientEmail($recipient->id, (string) $queuedActivity->metadata['batch'], [], 'resend_individual'))
        ->failed(new RuntimeException('SMTP connection refused'));

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('recipients.0.is_queued', false)
            ->where('recipients.0.send_count', 0)
            ->where('recipients.0.last_failed_at', fn (?string $value): bool => $value !== null));

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('recipients.0.is_queued', false)
            ->where('recipients.0.last_failed_at', fn (?string $value): bool => $value !== null));

    Notification::fake();

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.resend', [$this->team, $report, $recipient]))
        ->assertRedirect();

    $retryQueued = ReportActivity::query()
        ->where('report_id', $report->id)
        ->where('action', 'delivery.queued')
        ->latest('id')
        ->firstOrFail();

    (new SendReportRecipientEmail($recipient->id, (string) $retryQueued->metadata['batch'], [], 'resend_individual'))->handle();

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Show')
            ->where('recipients.0.is_queued', false)
            ->where('recipients.0.send_count', 1)
            ->where('recipients.0.last_failed_at', null));
});

test('report delivery job and public access broadcast ReportDeliveryUpdatedEvent and private channel authorizes admins only', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'name' => 'Broadcast Test',
        'email' => 'broadcast@innova.com',
        'access_token' => 'broadcast-token-123',
        'token_hash' => hash('sha256', 'broadcast-token-123'),
    ]);

    Event::fake([ReportDeliveryUpdatedEvent::class]);
    Notification::fake();

    $job = new SendReportRecipientEmail($recipient->id, 'batch-abc', [], 'resend_individual');
    $job->handle();

    Event::assertDispatched(ReportDeliveryUpdatedEvent::class, function (ReportDeliveryUpdatedEvent $event) use ($report, $recipient): bool {
        return $event->reportId === $report->id
            && $event->recipientId === $recipient->id
            && $event->status === 'sent';
    });

    $job->failed(new RuntimeException('SMTP error'));

    Event::assertDispatched(ReportDeliveryUpdatedEvent::class, function (ReportDeliveryUpdatedEvent $event) use ($report, $recipient): bool {
        return $event->reportId === $report->id
            && $event->recipientId === $recipient->id
            && $event->status === 'failed'
            && $event->error === 'SMTP error';
    });

    $this->get(route('reports.public.show', 'broadcast-token-123'))->assertOk();

    Event::assertDispatched(ReportDeliveryUpdatedEvent::class, function (ReportDeliveryUpdatedEvent $event) use ($report, $recipient): bool {
        return $event->reportId === $report->id
            && $event->recipientId === $recipient->id
            && $event->status === 'accessed';
    });

    $callback = Broadcast::driver()->getChannels()->get('reports.{reportId}');
    expect($callback)->not->toBeNull()
        ->and($callback($this->member, (string) $report->id))->toBeFalse()
        ->and($callback($this->admin, (string) $report->id))->toBeTrue()
        ->and($callback($this->admin, '999999'))->toBeFalse();

    $event = new ReportDeliveryUpdatedEvent($report->id, $recipient->id, 'sent');
    expect($event->broadcastOn()[0]->name)->toBe('private-reports.'.$report->id)
        ->and($event->broadcastAs())->toBe('ReportDeliveryUpdated');
});

test('accepting a proofreading suggestion on rich HTML preserves icons, formatting, charts, and TipTap document and returns updated item', function () {
    $report = createConsolidatedReport($this);
    $chartConfig = [
        'id' => 'chart-1',
        'title' => 'Evolução de Turbidez',
        'height' => 300,
        'startDate' => '2026-08-01',
        'endDate' => '2026-08-04',
        'teamSlug' => $this->team->slug,
        'series' => [[
            'parameter_id' => $this->parameter->id,
            'label' => 'Turbidez',
            'chart_type' => 'line',
            'color' => '#2563eb',
        ]],
    ];
    $document = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'reportIcon', 'attrs' => ['kind' => 'success']],
                    ['type' => 'text', 'text' => ' '],
                    ['type' => 'parameterReference', 'attrs' => ['ids' => [$this->parameter->id], 'label' => 'Turbidez']],
                    ['type' => 'text', 'text' => ': Os '],
                    ['type' => 'text', 'text' => 'resultado', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => ' está normal no período.'],
                ],
            ],
            [
                'type' => 'reportChart',
                'attrs' => $chartConfig,
            ],
        ],
    ];
    $html = '<p><span class="report-icon report-icon-success" data-report-icon="success">✓</span> '
        .'<strong data-parameter-ids="['.$this->parameter->id.']">Turbidez</strong>: '
        .'Os <strong>resultado</strong> est&aacute;&nbsp;normal no per&iacute;odo.</p>'
        .'<div data-report-chart="chart-1" data-chart-id="chart-1" data-chart-config=\''.json_encode($chartConfig).'\'>Gráfico: Evolução de Turbidez</div>';

    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => $html,
        'metadata' => ['editor' => ['schema_version' => 1, 'document' => $document]],
    ]);

    app()->instance(GeminiService::class, new class($item) extends GeminiService
    {
        public function __construct(private ReportItem $item) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [[
                'item_id' => $this->item->id,
                'original_text' => 'resultado está',
                'replacement_text' => 'resultados estão',
                'reason' => 'Concordância nominal e verbal.',
            ]]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'proofread',
            'instruction' => 'Correção ortográfica nos comentários',
        ])->assertOk()
        ->assertJsonPath('count', 1);

    $suggestion = ReportSuggestion::query()->firstOrFail();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestion]), [
            'decision' => 'accept',
        ])->assertOk()
        ->assertJsonPath('status', 'accepted')
        ->assertJsonPath('item.id', $item->id)
        ->assertJsonPath('item.document.content.1.type', 'reportChart')
        ->assertJsonPath('item.html', fn (string $value): bool => str_contains($value, '<strong>resultados</strong> estão')
            && str_contains($value, 'data-report-icon="success"')
            && str_contains($value, 'data-report-chart="chart-1"'));

    $item->refresh();
    expect($item->comment)->toContain('<strong>resultados</strong> estão')
        ->and($item->comment)->toContain('>Turbidez</strong>')
        ->and($item->comment)->toContain('data-report-icon="success"')
        ->and($item->comment)->toContain('data-report-chart="chart-1"')
        ->and($item->metadata['editor']['document']['content'][0]['content'][2]['type'])->toBe('parameterReference')
        ->and($item->metadata['editor']['document']['content'][0]['content'][4]['text'])->toBe('resultados')
        ->and($item->metadata['editor']['document']['content'][0]['content'][4]['marks'])->toBe([['type' => 'bold']])
        ->and($item->metadata['editor']['document']['content'][0]['content'][5]['text'])->toBe(' estão normal no período.')
        ->and($item->metadata['editor']['document']['content'][1]['type'])->toBe('reportChart');
});

test('accepting multiple suggestions sequentially on the same report item succeeds without conflict', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Os resultado está normal.</p><p>A analise foi concluida.</p>',
    ]);

    app()->instance(GeminiService::class, new class($item) extends GeminiService
    {
        public function __construct(private ReportItem $item) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [
                [
                    'item_id' => $this->item->id,
                    'original_text' => 'resultado está',
                    'replacement_text' => 'resultados estão',
                    'reason' => 'Concordância.',
                ],
                [
                    'item_id' => $this->item->id,
                    'original_text' => 'analise foi concluida',
                    'replacement_text' => 'análise foi concluída',
                    'reason' => 'Acentuação.',
                ],
            ]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'normal',
            'instruction' => 'Melhore o texto',
        ])->assertOk()
        ->assertJsonPath('count', 2);

    $suggestions = ReportSuggestion::query()->orderBy('id')->get();
    expect($suggestions)->toHaveCount(2);

    $this->travel(2)->seconds();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestions[0]]), [
            'decision' => 'accept',
        ])->assertOk()
        ->assertJsonPath('status', 'accepted');

    $this->travel(2)->seconds();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestions[1]]), [
            'decision' => 'accept',
        ])->assertOk()
        ->assertJsonPath('status', 'accepted');

    $item->refresh();
    expect($item->comment)->toContain('resultados estão')
        ->and($item->comment)->toContain('análise foi concluída');
});

test('proofreading combines repeated corrections into one suggestion that keeps paragraphs, icons and formatting', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p><span class="report-icon report-icon-success" data-report-icon="success">✓</span> Olha eu achei muito bom, agente tava precisando. '
            .'Depois que comecei <em>a usar vi que facilita</em> no dia a dia.</p>'
            .'<p></p>'
            .'<p><span class="report-icon report-icon-warning" data-report-icon="warning">⚠</span> Unica coisa ruim e a internet lenta. '
            .'<strong>Fora</strong> isso ta tudo otimo. Valeu apena demais!</p>',
    ]);
    $corrected = 'Olha, eu achei muito bom, a gente estava precisando. Depois que comecei a usar vi que facilita no dia a dia. '
        .'A única coisa ruim é a internet lenta. Fora isso, está tudo ótimo. Valeu a pena demais!';

    app()->instance(GeminiService::class, new class($item, $corrected) extends GeminiService
    {
        public function __construct(private ReportItem $item, private string $corrected) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            $original = 'Olha eu achei muito bom, agente tava precisando. Depois que comecei a usar vi que facilita no dia a dia. '
                .'Unica coisa ruim e a internet lenta. Fora isso ta tudo otimo. Valeu apena demais!';

            return ['suggestions' => [
                ['item_id' => $this->item->id, 'original_text' => $original, 'replacement_text' => $this->corrected, 'reason' => 'Correção geral.'],
                ['item_id' => $this->item->id, 'original_text' => $original, 'replacement_text' => $this->corrected, 'reason' => 'Correção geral.'],
                ['item_id' => $this->item->id, 'original_text' => 'agente tava', 'replacement_text' => 'a gente estava', 'reason' => 'Ortografia.'],
            ]];
        }
    });

    $response = $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'proofread',
            'instruction' => 'Correção ortográfica nos comentários',
        ])->assertOk()
        ->assertJsonPath('count', 1);

    expect(collect($response->json('suggestions.0.diff'))->where('type', 'delete')->pluck('text')->all())
        ->toContain('agente tava', 'Unica', 'apena')
        ->and($response->json('suggestions.0.preview_html'))
        ->toContain('<del>agente tava</del><ins>a gente estava</ins>')
        ->toContain('<strong>Fora</strong> isso<del> ta</del><ins>, está</ins>');

    $this->actingAs($this->admin)
        ->get(route('reports.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where(
            'systems.0.item.suggestions.0.preview_html',
            fn (?string $html): bool => str_contains((string) $html, '<del>Unica</del><ins>A única</ins>'),
        ));

    $suggestion = ReportSuggestion::query()->sole();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestion]), [
            'decision' => 'accept',
        ])->assertOk()
        ->assertJsonPath('status', 'accepted');

    $comment = $item->refresh()->comment;

    expect(substr_count($comment, '<p>'))->toBe(3)
        ->and($comment)->toContain('data-report-icon="success">✓</span> Olha, eu achei muito bom, a gente estava precisando.')
        ->and($comment)->toContain('<em>a usar vi que facilita</em>')
        ->and($comment)->toContain('data-report-icon="warning">⚠</span> A única coisa ruim é a internet lenta.')
        ->and($comment)->toContain('<strong>Fora</strong> isso, está tudo ótimo. Valeu a pena demais!')
        ->and(ReportSuggestion::query()->where('status', 'pending')->exists())->toBeFalse();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestion]), [
            'decision' => 'accept',
        ])->assertOk()
        ->assertJsonPath('status', 'accepted');
});

test('proofreading discards changes that remove or rewrite content', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>A analise ficou pronta. O sistema operou dentro dos limites durante todo o periodo informado.</p>',
    ]);

    app()->instance(GeminiService::class, new class($item) extends GeminiService
    {
        public function __construct(private ReportItem $item) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [[
                'item_id' => $this->item->id,
                'original_text' => 'A analise ficou pronta. O sistema operou dentro dos limites durante todo o periodo informado.',
                'replacement_text' => 'A análise ficou pronta.',
                'reason' => 'Resumo.',
            ]]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'proofread',
        ])->assertOk()
        ->assertJsonPath('count', 1);

    expect(ReportSuggestion::query()->sole()->replacement_text)
        ->toBe('A análise ficou pronta. O sistema operou dentro dos limites durante todo o periodo informado.');
});

test('new agent suggestions supersede older pending suggestions of the same system', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Os resultado está normal.</p>',
    ]);

    app()->instance(GeminiService::class, new class($item) extends GeminiService
    {
        public function __construct(private ReportItem $item) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [[
                'item_id' => $this->item->id,
                'original_text' => 'resultado está',
                'replacement_text' => 'resultados estão',
                'reason' => 'Concordância.',
            ]]];
        }
    });

    foreach ([1, 2] as $round) {
        $this->actingAs($this->admin)
            ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
                'mode' => 'proofread',
            ])->assertOk()
            ->assertJsonPath('count', 1);
    }

    expect(ReportSuggestion::query()->orderBy('id')->pluck('status')->all())->toBe(['superseded', 'pending']);
});

test('accepting a suggestion retires pending suggestions that no longer apply', function () {
    $report = createConsolidatedReport($this);
    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Os resultado está normal.</p>',
    ]);

    app()->instance(GeminiService::class, new class($item) extends GeminiService
    {
        public function __construct(private ReportItem $item) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [
                ['item_id' => $this->item->id, 'original_text' => 'resultado está', 'replacement_text' => 'resultados estão', 'reason' => 'A.'],
                ['item_id' => $this->item->id, 'original_text' => 'Os resultado está normal.', 'replacement_text' => 'Tudo normal.', 'reason' => 'B.'],
            ]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'normal',
            'instruction' => 'Melhore o texto',
        ])->assertOk()
        ->assertJsonPath('count', 2);

    [$first, $second] = ReportSuggestion::query()->orderBy('id')->get()->all();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $first]), [
            'decision' => 'accept',
        ])->assertOk();

    expect($second->refresh()->status)->toBe('superseded')
        ->and($item->refresh()->comment)->toBe('<p>Os resultados estão normal.</p>');
});

test('consolidated report agent ignores grouped child items and syncs accepted suggestions to grouped children', function () {
    $report = createConsolidatedReport($this);

    $parentItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Os parametro está estavel.</p>',
    ]);

    $childItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'parent_report_item_id' => $parentItem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Os parametro está estavel.</p>',
    ]);

    app()->instance(GeminiService::class, new class($parentItem, $childItem) extends GeminiService
    {
        public function __construct(private ReportItem $parentItem, private ReportItem $childItem) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [
                [
                    'item_id' => $this->parentItem->id,
                    'original_text' => 'parametro está estavel',
                    'replacement_text' => 'parâmetros estão estáveis',
                    'reason' => 'Concordância e acentuação.',
                ],
                [
                    'item_id' => $this->childItem->id,
                    'original_text' => 'parametro está estavel',
                    'replacement_text' => 'duplicado no filho',
                    'reason' => 'Não deve ser criado.',
                ],
            ]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'proofread',
        ])->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('suggestions.0.report_item_id', $parentItem->id);

    expect(ReportSuggestion::query()->where('report_item_id', $childItem->id)->exists())->toBeFalse();

    $suggestion = ReportSuggestion::query()->where('report_item_id', $parentItem->id)->firstOrFail();

    $this->actingAs($this->admin)
        ->patchJson(route('reports.suggestions.update', [$this->team, $report, $suggestion]), [
            'decision' => 'accept',
        ])->assertOk();

    expect($parentItem->refresh()->comment)->toContain('parâmetros estão estáveis')
        ->and($childItem->refresh()->comment)->toContain('parâmetros estão estáveis');
});

test('consolidated report agent proofread mode skips enabled systems with empty comments', function () {
    $report = createConsolidatedReport($this);

    $emptyItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => null,
    ]);

    app()->instance(GeminiService::class, new class($emptyItem) extends GeminiService
    {
        public function __construct(private ReportItem $emptyItem) {}

        public function generateJson(string $prompt, array $options = []): ?array
        {
            return ['suggestions' => [[
                'item_id' => $this->emptyItem->id,
                'original_text' => '',
                'replacement_text' => 'Texto inventado em modo revisão.',
                'reason' => 'Inválido em proofread.',
            ]]];
        }
    });

    $this->actingAs($this->admin)
        ->postJson(route('reports.suggestions.store', [$this->team, $report]), [
            'mode' => 'proofread',
            'instruction' => 'Correção ortográfica nos comentários',
        ])->assertOk()
        ->assertJsonPath('count', 0);

    expect(ReportSuggestion::query()->count())->toBe(0);
});

test('administrator can soft delete a report and public access stops working', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $token = 'soft-delete-public-token';
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $this->actingAs($this->member)
        ->delete(route('reports.destroy', [$this->team, $report]))
        ->assertForbidden();

    $otherTeam = Team::factory()->create();
    $otherTeam->members()->attach($this->admin, ['role' => 'admin']);

    $this->actingAs($this->admin)
        ->delete(route('reports.destroy', [$otherTeam, $report]))
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->from(route('reports.index', $this->team))
        ->delete(route('reports.destroy', [$this->team, $report]))
        ->assertRedirect(route('reports.index', $this->team));

    expect($report->refresh()->trashed())->toBeTrue()
        ->and(ReportActivity::query()->where('report_id', $report->id)->where('action', 'report.deleted')->exists())->toBeTrue();

    $this->actingAs($this->admin)
        ->get(route('reports.index', $this->team))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Index')
            ->has('reports.data', 0));

    $this->get(route('reports.public.show', ['token' => $token]))
        ->assertNotFound();
});

test('authors can edit only their own comments across preview, user, and public views with revision history', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    $item = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => '<p>Consideração inicial.</p>',
    ]);

    $token = 'edit-comment-public-token';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $adminComment = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $item->id,
        'user_id' => $this->admin->id,
        'body' => 'Texto original da Consucal',
        'notified_at' => now(),
    ]);

    $memberComment = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $item->id,
        'user_id' => $this->member->id,
        'report_recipient_id' => $recipient->id,
        'body' => 'Texto original do cliente',
        'notified_at' => now(),
    ]);

    // Admin edits own comment in preview
    $this->actingAs($this->admin)
        ->patch(route('reports.preview.comments.update', [$this->team, $report, $adminComment]), [
            'body' => 'Texto revisado da Consucal',
        ])
        ->assertRedirect();

    expect($adminComment->refresh()->body)->toBe('Texto revisado da Consucal')
        ->and($adminComment->notified_at)->toBeNull()
        ->and(ReportCommentRevision::query()->where('report_comment_id', $adminComment->id)->count())->toBe(1)
        ->and(ReportCommentRevision::query()->where('report_comment_id', $adminComment->id)->value('body'))->toBe('Texto original da Consucal');

    // Admin cannot edit member's comment
    $this->actingAs($this->admin)
        ->patch(route('reports.preview.comments.update', [$this->team, $report, $memberComment]), [
            'body' => 'Tentativa indevida',
        ])
        ->assertForbidden();

    // Member edits own comment via authenticated user view
    $this->actingAs($this->member)
        ->patch(route('reports.user.comments.update', [$this->team, $report, $memberComment]), [
            'body' => 'Texto revisado pelo usuário',
        ])
        ->assertRedirect();

    expect($memberComment->refresh()->body)->toBe('Texto revisado pelo usuário')
        ->and($memberComment->notified_at)->toBeNull()
        ->and(ReportCommentRevision::query()->where('report_comment_id', $memberComment->id)->count())->toBe(1);

    // Member cannot edit admin's comment
    $this->actingAs($this->member)
        ->patch(route('reports.user.comments.update', [$this->team, $report, $adminComment]), [
            'body' => 'Tentativa indevida cliente',
        ])
        ->assertForbidden();

    // Public recipient edits own comment via token
    $this->patch(route('reports.public.comments.update', [$token, $memberComment]), [
        'body' => 'Texto revisado via link público',
    ])->assertRedirect();

    expect($memberComment->refresh()->body)->toBe('Texto revisado via link público')
        ->and(ReportCommentRevision::query()->where('report_comment_id', $memberComment->id)->count())->toBe(2);

    // Public recipient cannot edit admin's comment
    $this->patch(route('reports.public.comments.update', [$token, $adminComment]), [
        'body' => 'Tentativa indevida pública',
    ])->assertForbidden();

    // Preview returns revision history in serialized comments
    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Reports/Preview')
            ->where('systems.0.item.comments.0.body', 'Texto revisado da Consucal')
            ->has('systems.0.item.comments.0.history', 1)
            ->where('systems.0.item.comments.0.history.0.body', 'Texto original da Consucal')
            ->where('systems.0.item.comments.1.body', 'Texto revisado via link público')
            ->has('systems.0.item.comments.1.history', 2));
});

test('preview, user view, and public view follow monitored system sort_order even when report items have zero or stale sort_order', function () {
    $thirdSystem = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Caldeira A',
        'sort_order' => 3,
        'is_active' => true,
    ]);
    $fourthSystem = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Caldeira B',
        'sort_order' => 4,
        'is_active' => true,
    ]);

    Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $this->otherSystem->id,
        'name' => 'pH',
        'decimals' => 2,
        'sort_order' => 1,
        'is_active' => true,
    ]);
    Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $thirdSystem->id,
        'name' => 'Condutividade',
        'decimals' => 1,
        'sort_order' => 1,
        'is_active' => true,
    ]);
    Parameter::query()->create([
        'team_id' => $this->team->id,
        'monitored_system_id' => $fourthSystem->id,
        'name' => 'Dureza',
        'decimals' => 1,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    // Create ReportItems in reverse order with sort_order = 0 (like imported/legacy items)
    $parentItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 0,
        'show_data_results' => true,
        'comment' => '<p>Consideração salva grupo</p>',
    ]);
    // Child B created before Child A even though Child A has smaller MonitoredSystem.sort_order
    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $fourthSystem->id,
        'parent_report_item_id' => $parentItem->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 0,
        'show_data_results' => true,
    ]);
    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $thirdSystem->id,
        'parent_report_item_id' => $parentItem->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 0,
        'show_data_results' => true,
    ]);
    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 99,
        'show_data_results' => true,
        'comment' => '<p>Consideração salva sistema</p>',
    ]);

    // Reorder systems in team settings so Água bruta comes last and Água tratada comes first
    $this->otherSystem->update(['sort_order' => 1]);
    $thirdSystem->update(['sort_order' => 2]);
    $fourthSystem->update(['sort_order' => 3]);
    $this->system->update(['sort_order' => 4]);

    $token = 'ordered-preview-token-123';
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $assertOrderedView = function ($page, string $component) use ($thirdSystem, $fourthSystem): void {
        $page->component($component)
            ->has('systems', 2)
            ->where('systems.0.id', $this->otherSystem->id)
            ->where('systems.0.sort_order', 1)
            ->where('systems.0.name', 'Água tratada, Caldeira A e Caldeira B')
            ->where('systems.1.id', $this->system->id)
            ->where('systems.1.sort_order', 4)
            ->where('systems.1.name', 'Água bruta')
            ->where("dataBySystem.{$this->otherSystem->id}.parameters.0.monitored_system_id", $this->otherSystem->id)
            ->where("dataBySystem.{$this->otherSystem->id}.parameters.1.monitored_system_id", $thirdSystem->id)
            ->where("dataBySystem.{$this->otherSystem->id}.parameters.2.monitored_system_id", $fourthSystem->id);
    };

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $assertOrderedView($page, 'Reports/Preview'));

    $this->actingAs($this->member)
        ->get(route('reports.user.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $assertOrderedView($page, 'Reports/UserShow'));

    $this->get(route('reports.public.show', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn ($page) => $assertOrderedView($page, 'Reports/Public'));
});

test('ungrouping a parent promotes the first child according to monitored system sort_order', function () {
    $childLate = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Sistema Z',
        'sort_order' => 10,
        'is_active' => true,
    ]);
    $childEarly = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Sistema A',
        'sort_order' => 5,
        'is_active' => true,
    ]);

    $report = createConsolidatedReport($this);

    $parentItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 0,
        'show_data_results' => true,
    ]);
    $lateItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $childLate->id,
        'parent_report_item_id' => $parentItem->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 0,
        'show_data_results' => true,
    ]);
    $earlyItem = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $childEarly->id,
        'parent_report_item_id' => $parentItem->id,
        'date_reference' => '2026-08-04',
        'sort_order' => 0,
        'show_data_results' => true,
    ]);

    $this->actingAs($this->admin)
        ->putJson(route('reports.systems.update', [$this->team, $report]), [
            'system_id' => $this->system->id,
            'parent_system_id' => null,
        ])
        ->assertOk();

    expect($earlyItem->refresh()->parent_report_item_id)->toBeNull()
        ->and($lateItem->refresh()->parent_report_item_id)->toBe($earlyItem->id);
});

test('non-legacy items without saved content do not appear in preview, user, or public views even when show_data_results is true', function () {
    $report = createConsolidatedReport($this);
    $report->update(['status' => 'completed', 'finished_at' => now()]);

    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->system->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => null,
    ]);

    ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $this->otherSystem->id,
        'date_reference' => '2026-08-04',
        'show_data_results' => true,
        'comment' => null,
        'metadata' => ['legacy_id' => 'legacy-item-1'],
    ]);

    $token = 'empty-item-filter-token';
    ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => $this->member->name,
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $assertOnlyLegacy = function ($page, string $component): void {
        $page->component($component)
            ->has('systems', 1)
            ->where('systems.0.id', $this->otherSystem->id);
    };

    $this->actingAs($this->admin)
        ->get(route('reports.preview', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $assertOnlyLegacy($page, 'Reports/Preview'));

    $this->actingAs($this->member)
        ->get(route('reports.user.show', [$this->team, $report]))
        ->assertOk()
        ->assertInertia(fn ($page) => $assertOnlyLegacy($page, 'Reports/UserShow'));

    $this->get(route('reports.public.show', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn ($page) => $assertOnlyLegacy($page, 'Reports/Public'));
});
