<?php

namespace App\Features\Reports\Services;

use App\Features\Reports\Support\ReportEmailFormatter;
use App\Jobs\SendReportRecipientEmail;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\ReportItem;
use App\Models\ReportRecipient;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReportDeliveryService
{
    public function __construct(private ConsolidatedReportService $reports) {}

    public function finalize(Team $team, Report $report, User $user): Report
    {
        return Cache::lock("reports:finalize:{$report->id}", 15)->block(5, function () use ($team, $report, $user): Report {
            $recipientIds = [];
            $batch = (string) Str::uuid();
            $shouldSend = false;

            $report = DB::transaction(function () use ($team, $report, $user, &$recipientIds, $batch, &$shouldSend): Report {
                $locked = Report::query()->whereBelongsTo($team)->whereKey($report->id)->lockForUpdate()->firstOrFail();

                if (! $locked->items()->where('show_data_results', true)->exists()) {
                    throw ValidationException::withMessages([
                        'report' => 'Habilite ao menos um sistema antes de finalizar o relatório.',
                    ]);
                }

                $recipients = $this->syncRecipients($team, $locked);
                if ($recipients->isEmpty()) {
                    throw ValidationException::withMessages([
                        'recipients' => 'Adicione ao menos um destinatário para receber o relatório.',
                    ]);
                }

                $recipientIds = $this->recipientIds($recipients);
                $shouldSend = $locked->status !== 'completed';

                if ($shouldSend) {
                    $locked->update([
                        'status' => 'completed',
                        'finished_by' => $user->id,
                        'finished_at' => now(),
                    ]);
                    $this->reports->record($locked, 'report.finalized', $user, metadata: [
                        'batch' => $batch,
                        'recipient_count' => count($recipientIds),
                    ]);
                }

                return $locked;
            });

            if ($shouldSend) {
                $this->dispatch($report, $recipientIds, $batch, $user, deliveryType: 'initial');
            }

            return $report->refresh();
        });
    }

    public function resend(Team $team, Report $report, User $user): Report
    {
        if ($report->status !== 'completed') {
            throw ValidationException::withMessages(['report' => 'Finalize o relatório antes de reenviá-lo.']);
        }

        $batch = (string) Str::uuid();
        $recipients = DB::transaction(fn () => $this->syncRecipients($team, $report));
        $this->dispatch($report, $this->recipientIds($recipients), $batch, $user, deliveryType: 'resend_all');

        return $report->refresh();
    }

    public function addRecipient(Team $team, Report $report, string $email, ?string $name, User $user): ReportRecipient
    {
        abort_unless($report->team_id === $team->id, 404);

        $email = trim(mb_strtolower($email));
        $name = trim($name ?? '');

        $matchedUser = $team->members()->where('users.email', $email)->first()
            ?? User::query()->where('email', $email)->first();

        if ($name === '') {
            if ($matchedUser) {
                $name = $matchedUser->name;
            } else {
                $part = explode('@', $email)[0];
                $name = ucwords(str_replace(['.', '_', '-'], ' ', $part));
            }
        }

        $recipient = ReportRecipient::query()
            ->whereBelongsTo($report)
            ->where('email', $email)
            ->first();

        if ($recipient) {
            if ($recipient->revoked_at === null) {
                throw ValidationException::withMessages([
                    'email' => 'Este e-mail já está ativo na lista de destinatários.',
                ]);
            }

            $recipient->update([
                'user_id' => $matchedUser->id ?? $recipient->user_id,
                'name' => $name,
                'revoked_at' => null,
            ]);
        } else {
            $token = Str::random(64);
            $recipient = ReportRecipient::query()->create([
                'team_id' => $team->id,
                'report_id' => $report->id,
                'user_id' => $matchedUser?->id,
                'name' => $name,
                'email' => $email,
                'access_token' => $token,
                'token_hash' => hash('sha256', $token),
            ]);
        }

        $this->reports->record($report, 'recipient.added', $user, recipient: $recipient, metadata: [
            'email' => $recipient->email,
            'name' => $recipient->name,
        ]);

        return $recipient;
    }

    /**
     * @return list<array{email: string, name: string, reports_count: int, last_used_at: ?string}>
     */
    public function usedEmails(Team $team, Report $report): array
    {
        abort_unless($report->team_id === $team->id, 404);

        $rows = ReportRecipient::query()
            ->where('team_id', $team->id)
            ->where('report_id', '!=', $report->id)
            ->orderByDesc('id')
            ->get(['report_id', 'name', 'email', 'created_at']);

        /** @var array<string, array{email: string, name: string, report_ids: array<int, true>, last_used_at: ?string}> $grouped */
        $grouped = [];

        foreach ($rows as $row) {
            $email = trim(mb_strtolower($row->email));

            if ($email === '') {
                continue;
            }

            if (! isset($grouped[$email])) {
                $grouped[$email] = [
                    'email' => $email,
                    'name' => trim($row->name),
                    'report_ids' => [$row->report_id => true],
                    'last_used_at' => $row->created_at?->toIso8601String(),
                ];

                continue;
            }

            if ($grouped[$email]['name'] === '' && trim($row->name) !== '') {
                $grouped[$email]['name'] = trim($row->name);
            }

            $grouped[$email]['report_ids'][$row->report_id] = true;
        }

        $items = array_values(array_map(
            static fn (array $entry): array => [
                'email' => $entry['email'],
                'name' => $entry['name'],
                'reports_count' => count($entry['report_ids']),
                'last_used_at' => $entry['last_used_at'],
            ],
            $grouped,
        ));

        usort($items, static function (array $a, array $b): int {
            $nameComparison = strcasecmp(
                $a['name'] !== '' ? $a['name'] : $a['email'],
                $b['name'] !== '' ? $b['name'] : $b['email'],
            );

            if ($nameComparison !== 0) {
                return $nameComparison;
            }

            return strcasecmp($a['email'], $b['email']);
        });

        return $items;
    }

    public function resendIndividual(Team $team, Report $report, ReportRecipient $recipient, User $user): void
    {
        abort_unless($recipient->report_id === $report->id && $report->team_id === $team->id, 404);

        if ($report->status !== 'completed') {
            throw ValidationException::withMessages(['report' => 'Finalize o relatório antes de reenviá-lo.']);
        }

        if ($recipient->revoked_at !== null) {
            throw ValidationException::withMessages(['recipient' => 'Não é possível reenviar para um destinatário revogado.']);
        }

        $batch = (string) Str::uuid();
        $this->reports->record($report, 'delivery.queued', $user, recipient: $recipient, metadata: [
            'batch' => $batch,
            'recipient_count' => 1,
            'recipient_ids' => [$recipient->id],
            'individual' => true,
            'delivery_type' => 'resend_individual',
            'email' => $recipient->email,
            'recipient_name' => $recipient->name,
        ]);

        SendReportRecipientEmail::dispatch($recipient->id, $batch, [], 'resend_individual')->afterCommit();
    }

    public function revoke(Team $team, Report $report, ReportRecipient $recipient, User $user): void
    {
        abort_unless($recipient->report_id === $report->id && $report->team_id === $team->id, 404);

        if ($recipient->send_count === 0) {
            $recipient->delete();
            $this->reports->record($report, 'recipient.deleted', $user, metadata: [
                'email' => $recipient->email,
                'name' => $recipient->name,
            ]);

            return;
        }

        $recipient->update(['revoked_at' => now()]);
        $this->reports->record($report, 'recipient.revoked', $user, recipient: $recipient, metadata: [
            'email' => $recipient->email,
        ]);
    }

    /** @return Collection<int, ReportRecipient> */
    public function syncRecipients(Team $team, Report $report): Collection
    {
        if ($report->recipients()->doesntExist()) {
            $this->reports->ensureRecipientsInitialized($team, $report);

            if ($report->recipients()->doesntExist()) {
                foreach ($team->members()->orderBy('users.name')->get(['users.id', 'users.name', 'users.email']) as $member) {
                    $token = Str::random(64);
                    ReportRecipient::query()->create([
                        'team_id' => $team->id,
                        'report_id' => $report->id,
                        'user_id' => $member->id,
                        'name' => $member->name,
                        'email' => $member->email,
                        'access_token' => $token,
                        'token_hash' => hash('sha256', $token),
                    ]);
                }
            }
        }

        return $report->recipients()->whereNull('revoked_at')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, ReportRecipient>  $recipients
     * @return list<int>
     */
    private function recipientIds(Collection $recipients): array
    {
        return array_values($recipients->map(fn (ReportRecipient $recipient): int => $recipient->id)->all());
    }

    /**
     * @param  list<int>  $commentIds
     */
    public function notifyInteractions(
        Team $team,
        Report $report,
        array $commentIds,
        ?User $user = null,
        ?ReportRecipient $recipient = null,
    ): int {
        abort_unless($report->team_id === $team->id, 404);

        if ($report->status !== 'completed') {
            throw ValidationException::withMessages(['report' => 'Finalize o relatório antes de reenviá-lo por e-mail.']);
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $commentIds)));
        if ($uniqueIds === []) {
            throw ValidationException::withMessages(['comment_ids' => 'Selecione ao menos uma interação pendente de notificação.']);
        }

        if ($recipient === null && $user === null) {
            abort(403);
        }

        $batch = (string) Str::uuid();
        $clientName = ReportEmailFormatter::parseTeamName($team->name)['client'];
        $recipientIds = [];
        /** @var list<array{system_id: int, system: string, system_order: int, author: string, organization: string, created_at: ?string}> $interactions */
        $interactions = [];
        $notificationSequence = 0;
        $notifiedCount = 0;

        DB::transaction(function () use (
            $team,
            $report,
            $uniqueIds,
            $user,
            $recipient,
            $batch,
            $clientName,
            &$recipientIds,
            &$interactions,
            &$notificationSequence,
            &$notifiedCount,
        ): void {
            $lockedReport = Report::query()
                ->whereBelongsTo($team)
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReport->status !== 'completed') {
                throw ValidationException::withMessages(['report' => 'Finalize o relatório antes de reenviá-lo por e-mail.']);
            }

            $commentsQuery = ReportComment::query()
                ->whereBelongsTo($lockedReport)
                ->whereIn('id', $uniqueIds)
                ->whereNull('notified_at')
                ->with([
                    'reportItem.monitoredSystem:id,name,sort_order',
                    'reportItem.childReportItems.monitoredSystem:id,name,sort_order',
                    'user:id,name,is_admin',
                    'recipient:id,name',
                ]);

            if ($recipient !== null) {
                $commentsQuery->where('report_recipient_id', $recipient->id);
            } elseif ($user !== null) {
                $commentsQuery->where('user_id', $user->id);
            }

            $comments = $commentsQuery->oldest('created_at')->oldest('id')->get();
            if ($comments->isEmpty()) {
                throw ValidationException::withMessages(['comment_ids' => 'Nenhuma interação pendente válida foi encontrada.']);
            }

            $recipients = $this->syncRecipients($team, $lockedReport);
            if ($recipients->isEmpty()) {
                throw ValidationException::withMessages(['recipients' => 'Adicione ao menos um destinatário para receber o relatório.']);
            }

            $notificationSequence = $lockedReport->comment_notification_count + 1;
            $lockedReport->update(['comment_notification_count' => $notificationSequence]);

            $commentIdList = $comments->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
            $notifiedCount = count($commentIdList);

            ReportComment::query()
                ->whereBelongsTo($lockedReport)
                ->whereIn('id', $commentIdList)
                ->whereNull('notified_at')
                ->update(['notified_at' => now()]);

            $interactions = array_values($comments->map(function (ReportComment $comment) use ($clientName): array {
                $item = $comment->reportItem;
                $isConsucal = $comment->user_id !== null && (bool) $comment->user?->is_admin;

                return [
                    'system_id' => (int) ($item->monitored_system_id ?? $item->id),
                    'system' => $this->formatSystemTitle($item),
                    'system_order' => (int) ($item->monitoredSystem->sort_order ?? $item->sort_order),
                    'author' => $comment->user_id
                        ? ($comment->user->name ?? 'Usuário')
                        : ($comment->recipient->name ?? 'Destinatário'),
                    'organization' => $isConsucal ? 'Consucal' : $clientName,
                    'created_at' => $comment->created_at?->toIso8601String(),
                ];
            })->all());

            $recipientIds = $this->recipientIds($recipients);

            $this->reports->record(
                $lockedReport,
                'interactions.notified',
                $user,
                recipient: $recipient,
                metadata: [
                    'batch' => $batch,
                    'comment_ids' => $commentIdList,
                    'recipient_count' => count($recipientIds),
                    'notification_sequence' => $notificationSequence,
                ],
            );

            $this->dispatch(
                $lockedReport,
                $recipientIds,
                $batch,
                $user,
                $interactions,
                'interactions',
                $notificationSequence,
            );
        });

        return $notifiedCount;
    }

    private function formatSystemTitle(ReportItem $item): string
    {
        $parentName = $item->monitoredSystem->name ?? 'Sistema';
        $children = $item->childReportItems
            ->sortBy(fn (ReportItem $child): array => [
                $child->monitoredSystem->sort_order ?? $child->sort_order,
                $child->id,
            ])
            ->values();

        if ($children->isEmpty()) {
            return $parentName;
        }

        $names = array_merge(
            [$parentName],
            $children->map(fn (ReportItem $child): ?string => $child->monitoredSystem?->name)->filter()->values()->all(),
        );

        if (count($names) <= 1) {
            return $names[0];
        }

        if (count($names) === 2) {
            return "{$names[0]} e {$names[1]}";
        }

        $last = array_pop($names);

        return implode(', ', $names).' e '.$last;
    }

    /**
     * @param  list<int>  $recipientIds
     * @param  list<array<string, mixed>>  $interactions
     */
    private function dispatch(
        Report $report,
        array $recipientIds,
        string $batch,
        ?User $user,
        array $interactions = [],
        string $deliveryType = 'initial',
        ?int $notificationSequence = null,
    ): void {
        $metadata = [
            'batch' => $batch,
            'recipient_count' => count($recipientIds),
            'recipient_ids' => $recipientIds,
            'delivery_type' => $deliveryType,
        ];

        if ($notificationSequence !== null) {
            $metadata['notification_sequence'] = $notificationSequence;
        }

        $this->reports->record($report, 'delivery.queued', $user, metadata: $metadata);

        foreach ($recipientIds as $recipientId) {
            SendReportRecipientEmail::dispatch(
                $recipientId,
                $batch,
                $interactions,
                $deliveryType,
                $notificationSequence,
            )->afterCommit();
        }
    }
}
