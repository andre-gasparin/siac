<?php

use App\Features\Reports\Enums\ReportEmailType;
use App\Features\Reports\Notifications\ReportAccessNotification;
use App\Features\Reports\Support\ReportEmailFormatter;
use App\Jobs\SendReportRecipientEmail;
use App\Models\MonitoredSystem;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\ReportItem;
use App\Models\ReportRecipient;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->admin = User::factory()->create([
        'name' => 'Ricardo Costa',
        'is_admin' => true,
    ]);
    $this->member = User::factory()->create([
        'name' => 'Marcos Almeida',
        'is_admin' => false,
    ]);
    $this->team = Team::factory()->create([
        'name' => 'Klabin - Un. Puma',
    ]);
    $this->team->members()->attach($this->admin, ['role' => 'admin']);
    $this->team->members()->attach($this->member, ['role' => 'member']);
    $this->admin->update(['current_team_id' => $this->team->id]);
});

test('team name formatter normalizes subject with Un. and body with Unidade and handles teams without unit', function (
    string $input,
    string $expectedClient,
    ?string $expectedUnit,
    string $expectedSubjectLabel,
    string $expectedBodyLabel,
) {
    $parsed = ReportEmailFormatter::parseTeamName($input);

    expect($parsed)->toBe([
        'client' => $expectedClient,
        'unit' => $expectedUnit,
        'subjectLabel' => $expectedSubjectLabel,
        'bodyLabel' => $expectedBodyLabel,
    ]);
})->with([
    'abbreviated db format' => [
        'Usina Delta - Un. Delta',
        'Usina Delta',
        'Delta',
        'Usina Delta - Un. Delta',
        'Usina Delta – Unidade Delta',
    ],
    'klabin puma ii' => [
        'Klabin - Un. Puma II',
        'Klabin',
        'Puma II',
        'Klabin - Un. Puma II',
        'Klabin – Unidade Puma II',
    ],
    'full unidade with en dash' => [
        'Klabin – Unidade Puma',
        'Klabin',
        'Puma',
        'Klabin - Un. Puma',
        'Klabin – Unidade Puma',
    ],
    'without unit' => [
        'Usina Alta Mogiana',
        'Usina Alta Mogiana',
        null,
        'Usina Alta Mogiana',
        'Usina Alta Mogiana',
    ],
]);

test('subject formatter applies emoji suffix only for comment notifications with zero padding', function () {
    expect(ReportEmailFormatter::subject('02/12/2026', 'Klabin - Un. Puma', ReportEmailType::NewReport))
        ->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma)')
        ->and(ReportEmailFormatter::subject('02/12/2026', 'Klabin - Un. Puma', ReportEmailType::Resend, 2))
        ->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma)')
        ->and(ReportEmailFormatter::subject('02/12/2026', 'Klabin - Un. Puma', ReportEmailType::Comment, 1))
        ->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma) 💬 01')
        ->and(ReportEmailFormatter::subject('02/12/2026', 'Klabin - Un. Puma', ReportEmailType::Comment, 100))
        ->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma) 💬 100');
});

test('new and resend report emails render V18 layout, texts, sender name, and plain text alternative', function () {
    $report = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 02/12/2026',
        'date_reference' => '2026-12-02',
        'status' => 'completed',
        'finished_at' => now(),
    ]);

    $token = 'v18-recipient-token-001';
    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => 'Marcos Almeida',
        'email' => $this->member->email,
        'access_token' => $token,
        'token_hash' => hash('sha256', $token),
    ]);

    $expectedUrl = route('reports.public.show', ['token' => $token]);

    $newMail = (new ReportAccessNotification($recipient, [], 'initial'))->toMail($recipient);
    $newHtml = view($newMail->view[0], $newMail->viewData)->render();
    $newText = view($newMail->view[1], $newMail->viewData)->render();

    expect($newMail->from)->toBe([config('mail.from.address'), 'Consucal | SIAC'])
        ->and($newMail->subject)->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma)')
        ->and($newHtml)->toContain('CONSUCAL')
        ->and($newHtml)->toContain('SIAC')
        ->and($newHtml)->toContain('Relatórios')
        ->and($newHtml)->toContain('Relatório de Controle Químico do Ciclo Água-Vapor')
        ->and($newHtml)->toContain('Klabin – Unidade Puma')
        ->and($newHtml)->toContain('02/12/2026')
        ->and($newHtml)->toContain('Novo relatório')
        ->and($newHtml)->toContain('Olá, Marcos.')
        ->and($newHtml)->toContain('Segue o relatório referente à data indicada acima, contemplando os resultados de monitoramento, a avaliação das condições de controle químico e as respectivas recomendações técnicas da Consucal.')
        ->and($newHtml)->toContain($expectedUrl)
        ->and($newHtml)->toContain('Resultados')
        ->and($newHtml)->toContain('Gráficos')
        ->and($newHtml)->toContain('Avaliação Técnica')
        ->and($newHtml)->toContain('Interações')
        ->and($newHtml)->toContain('Permanecemos à disposição para esclarecimentos.')
        ->and($newHtml)->toContain('Equipe Técnica Consucal')
        ->and($newHtml)->toContain('Consucal · SIAC')
        ->and($newHtml)->toContain('O link de acesso ao relatório é exclusivo do destinatário e não deve ser compartilhado.')
        ->and($newHtml)->not->toContain('Novos comentários')
        ->and($newText)->toContain('Olá, Marcos.')
        ->and($newText)->toContain($expectedUrl);

    $resendMail = (new ReportAccessNotification($recipient, [], 'resend_individual'))->toMail($recipient);
    $resendHtml = view($resendMail->view[0], $resendMail->viewData)->render();

    expect($resendMail->subject)->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma)')
        ->and($resendHtml)->toContain('Reenvio de relatório')
        ->and($resendHtml)->toContain('Segue novamente o acesso ao relatório referente à data indicada acima, contemplando os resultados de monitoramento, a avaliação das condições de controle químico e as respectivas recomendações técnicas da Consucal.')
        ->and($resendHtml)->not->toContain('Novos comentários');
});

test('comment consolidations increment sequence atomically per report, group by report system order, hide comment body, and resends keep sequence unchanged', function () {
    $systemSecond = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Água da Caldeira',
        'sort_order' => 2,
        'is_active' => true,
    ]);
    $systemFirst = MonitoredSystem::query()->create([
        'team_id' => $this->team->id,
        'name' => 'Água de Alimentação',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $report = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 02/12/2026',
        'date_reference' => '2026-12-02',
        'status' => 'completed',
        'finished_at' => now(),
    ]);

    $itemSecond = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $systemSecond->id,
        'date_reference' => '2026-12-02',
        'show_data_results' => true,
        'comment' => '<p>OK</p>',
    ]);
    $itemFirst = ReportItem::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'monitored_system_id' => $systemFirst->id,
        'date_reference' => '2026-12-02',
        'show_data_results' => true,
        'comment' => '<p>OK</p>',
    ]);

    $recipientA = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => 'Marcos Almeida',
        'email' => $this->member->email,
        'access_token' => 'token-recipient-a',
        'token_hash' => hash('sha256', 'token-recipient-a'),
    ]);
    $recipientB = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->admin->id,
        'name' => 'Ricardo Costa',
        'email' => $this->admin->email,
        'access_token' => 'token-recipient-b',
        'token_hash' => hash('sha256', 'token-recipient-b'),
    ]);

    $commentCaldeira = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $itemSecond->id,
        'user_id' => $this->admin->id,
        'body' => 'Segredo técnico da caldeira não pode ir no e-mail.',
    ]);
    $commentCaldeira->forceFill(['created_at' => Carbon::parse('2026-12-04 17:45:00', 'UTC')])->save();

    $commentAlimLate = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $itemFirst->id,
        'user_id' => $this->admin->id,
        'body' => 'Segundo comentário confidencial.',
    ]);
    $commentAlimLate->forceFill(['created_at' => Carbon::parse('2026-12-04 17:18:00', 'UTC')])->save();

    $commentAlimEarly = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $itemFirst->id,
        'user_id' => $this->admin->id,
        'body' => 'Primeiro comentário confidencial.',
    ]);
    $commentAlimEarly->forceFill(['created_at' => Carbon::parse('2026-12-04 17:10:00', 'UTC')])->save();

    Queue::fake();

    // First consolidation: 3 comments across 2 systems
    $this->actingAs($this->admin)
        ->post(route('reports.preview.interactions.notify', [$this->team, $report]), [
            'comment_ids' => [$commentCaldeira->id, $commentAlimLate->id, $commentAlimEarly->id],
        ])
        ->assertRedirect();

    expect($report->refresh()->comment_notification_count)->toBe(1);

    $jobs = Queue::pushed(SendReportRecipientEmail::class);
    expect($jobs)->toHaveCount(2);

    foreach ($jobs as $job) {
        expect($job->deliveryType)->toBe('interactions')
            ->and($job->notificationSequence)->toBe(1);
    }

    // Render email for recipientA from the dispatched job data
    $firstJob = $jobs->first(fn (SendReportRecipientEmail $job): bool => $job->recipientId === $recipientA->id);
    expect($firstJob)->not->toBeNull();

    $mail = (new ReportAccessNotification(
        recipient: $recipientA,
        interactions: $firstJob->interactions,
        deliveryType: $firstJob->deliveryType,
        notificationSequence: $firstJob->notificationSequence,
    ))->toMail($recipientA);

    $html = view($mail->view[0], $mail->viewData)->render();
    $text = view($mail->view[1], $mail->viewData)->render();

    expect($mail->subject)->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma) 💬 01')
        ->and($html)->toContain('Relatório comentado')
        ->and($html)->toContain('3 comentários · 2 sistemas')
        ->and($html)->toContain('Água de Alimentação')
        ->and($html)->toContain('Água da Caldeira')
        ->and($html)->toContain('Ricardo Costa')
        ->and($html)->toContain('Consucal')
        ->and($html)->toContain('04/12/2026 às 14h10')
        ->and($html)->toContain('04/12/2026 às 14h18')
        ->and($html)->toContain('04/12/2026 às 14h45')
        ->and(strpos($html, 'Água de Alimentação'))->toBeLessThan(strpos($html, 'Água da Caldeira'))
        ->and(strpos($html, '04/12/2026 às 14h10'))->toBeLessThan(strpos($html, '04/12/2026 às 14h18'))
        ->and($html)->not->toContain('Segredo técnico da caldeira')
        ->and($html)->not->toContain('Primeiro comentário confidencial')
        ->and($text)->not->toContain('Segredo técnico da caldeira')
        ->and($text)->toContain('3 comentários · 2 sistemas');

    // Resend after comments must NOT increment counter and must NOT include emoji suffix
    $this->actingAs($this->admin)
        ->post(route('reports.recipients.resend', [$this->team, $report, $recipientA]))
        ->assertRedirect();

    expect($report->refresh()->comment_notification_count)->toBe(1);

    $resendJob = Queue::pushed(SendReportRecipientEmail::class)
        ->first(fn (SendReportRecipientEmail $job): bool => $job->deliveryType === 'resend_individual');

    expect($resendJob)->not->toBeNull()
        ->and($resendJob->notificationSequence)->toBeNull();

    $resendMail = (new ReportAccessNotification(
        recipient: $recipientA,
        interactions: $resendJob->interactions,
        deliveryType: $resendJob->deliveryType,
        notificationSequence: $resendJob->notificationSequence,
    ))->toMail($recipientA);

    expect($resendMail->subject)->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma)');

    // Second consolidation (client comment): singular counts and sequence 02
    $clientComment = ReportComment::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'report_item_id' => $itemFirst->id,
        'user_id' => $this->member->id,
        'report_recipient_id' => $recipientA->id,
        'body' => 'Comentário confidencial do cliente.',
    ]);
    $clientComment->forceFill(['created_at' => Carbon::parse('2026-12-04 18:10:00', 'UTC')])->save();

    $this->post(route('reports.public.interactions.notify', $recipientA->access_token), [
        'comment_ids' => [$clientComment->id],
    ])->assertRedirect();

    expect($report->refresh()->comment_notification_count)->toBe(2);

    $secondBatchJob = Queue::pushed(SendReportRecipientEmail::class)
        ->first(fn (SendReportRecipientEmail $job): bool => $job->notificationSequence === 2);

    expect($secondBatchJob)->not->toBeNull();

    $secondMail = (new ReportAccessNotification(
        recipient: $recipientB,
        interactions: $secondBatchJob->interactions,
        deliveryType: $secondBatchJob->deliveryType,
        notificationSequence: $secondBatchJob->notificationSequence,
    ))->toMail($recipientB);

    $secondHtml = view($secondMail->view[0], $secondMail->viewData)->render();

    expect($secondMail->subject)->toBe('Relatório de Controle Químico do Ciclo Água-Vapor – 02/12/2026 (Klabin - Un. Puma) 💬 02')
        ->and($secondHtml)->toContain('1 comentário · 1 sistema')
        ->and($secondHtml)->toContain('Marcos Almeida')
        ->and($secondHtml)->toContain('Klabin')
        ->and($secondHtml)->toContain('04/12/2026 às 15h10')
        ->and($secondHtml)->not->toContain('Comentário confidencial do cliente.');
});

test('SendReportRecipientEmail sends real multipart email with embedded CID icons cleanly', function () {
    $report = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 02/12/2026',
        'date_reference' => '2026-12-02',
        'status' => 'completed',
        'finished_at' => now(),
    ]);

    $recipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => 'Marcos Almeida',
        'email' => $this->member->email,
        'access_token' => 'real-mailer-token-xyz',
        'token_hash' => hash('sha256', 'real-mailer-token-xyz'),
    ]);

    config()->set('mail.default', 'array');

    (new SendReportRecipientEmail($recipient->id, 'batch-mail-array', [], 'initial'))->handle();

    $sentMessages = app('mailer')->getSymfonyTransport()->messages();

    expect($sentMessages)->toHaveCount(1);

    $rawEmail = $sentMessages[0]->toString();

    expect($rawEmail)->toContain('Consucal | SIAC')
        ->and($rawEmail)->toContain('multipart/alternative')
        ->and($rawEmail)->toContain('cid:')
        ->and($rawEmail)->toContain('text/plain')
        ->and($rawEmail)->toContain('text/html');
});

test('SendReportRecipientEmail delivers email for users without team membership and skips revoked recipients', function () {
    $globalAdmin = User::factory()->create([
        'name' => 'Francisco Passos',
        'email' => 'francisco@consucal.com.br',
        'is_admin' => true,
    ]);

    $report = Report::query()->create([
        'team_id' => $this->team->id,
        'created_by' => $this->admin->id,
        'title' => 'Relatório 02/12/2026',
        'date_reference' => '2026-12-02',
        'status' => 'completed',
        'finished_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->post(route('reports.recipients.store', [$this->team, $report]), [
            'email' => $globalAdmin->email,
            'name' => $globalAdmin->name,
        ])
        ->assertRedirect();

    $activeRecipient = ReportRecipient::query()
        ->where('report_id', $report->id)
        ->where('email', $globalAdmin->email)
        ->firstOrFail();

    $revokedRecipient = ReportRecipient::query()->create([
        'team_id' => $this->team->id,
        'report_id' => $report->id,
        'user_id' => $this->member->id,
        'name' => 'Revogado',
        'email' => 'revogado@klabin.com.br',
        'access_token' => 'revoked-token-xyz',
        'token_hash' => hash('sha256', 'revoked-token-xyz'),
        'revoked_at' => now(),
    ]);

    config()->set('mail.default', 'array');

    (new SendReportRecipientEmail($activeRecipient->id, 'batch-unlinked-user', [], 'initial'))->handle();
    (new SendReportRecipientEmail($revokedRecipient->id, 'batch-unlinked-user', [], 'initial'))->handle();

    $sentMessages = app('mailer')->getSymfonyTransport()->messages();

    expect($sentMessages)->toHaveCount(1)
        ->and($activeRecipient->refresh()->user_id)->toBe($globalAdmin->id)
        ->and($activeRecipient->send_count)->toBe(1)
        ->and($activeRecipient->last_sent_at)->not->toBeNull()
        ->and($revokedRecipient->refresh()->send_count)->toBe(0);

    $this->get(route('reports.public.show', $activeRecipient->access_token))
        ->assertOk();
});
