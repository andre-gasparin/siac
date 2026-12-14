<?php

namespace App\Jobs;

use App\Features\Reports\Events\ReportDeliveryUpdatedEvent;
use App\Features\Reports\Notifications\ReportAccessNotification;
use App\Models\ReportActivity;
use App\Models\ReportRecipient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable as FoundationQueueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class SendReportRecipientEmail implements ShouldBeUnique, ShouldQueue
{
    use FoundationQueueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [1, 5, 10];

    /**
     * @param  list<array<string, mixed>>  $interactions
     */
    public function __construct(
        public int $recipientId,
        public string $batch,
        public array $interactions = [],
        public string $deliveryType = 'initial',
        public ?int $notificationSequence = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->recipientId.':'.$this->batch;
    }

    public function handle(): void
    {
        $recipient = ReportRecipient::query()->with(['report.team', 'report.finisher:id,name', 'report.creator:id,name'])->findOrFail($this->recipientId);

        if ($recipient->revoked_at) {
            return;
        }

        Notification::route('mail', [$recipient->email => $recipient->name])
            ->notifyNow(new ReportAccessNotification(
                recipient: $recipient,
                interactions: $this->interactions,
                deliveryType: $this->deliveryType,
                notificationSequence: $this->notificationSequence,
            ));

        DB::transaction(function () use ($recipient): void {
            $recipient->refresh()->update([
                'last_sent_at' => now(),
                'last_failed_at' => null,
                'send_count' => $recipient->send_count + 1,
            ]);
            $recipient->report()->increment('email_count');
            $recipient->report()->update(['emailed_at' => now()]);

            $metadata = [
                'batch' => $this->batch,
                'email' => $recipient->email,
                'recipient_name' => $recipient->name,
                'delivery_type' => $this->deliveryType,
            ];

            if ($this->notificationSequence !== null) {
                $metadata['notification_sequence'] = $this->notificationSequence;
            }

            ReportActivity::query()->create([
                'team_id' => $recipient->team_id,
                'report_id' => $recipient->report_id,
                'report_recipient_id' => $recipient->id,
                'action' => 'delivery.sent',
                'metadata' => $metadata,
            ]);
        });

        ReportDeliveryUpdatedEvent::dispatchSafely(
            reportId: $recipient->report_id,
            recipientId: $recipient->id,
            status: 'sent',
            recipientName: $recipient->name,
            recipientEmail: $recipient->email,
            deliveryType: $this->deliveryType,
        );
    }

    public function failed(?Throwable $exception): void
    {
        $recipient = ReportRecipient::query()->find($this->recipientId);

        if (! $recipient) {
            return;
        }

        $recipient->update(['last_failed_at' => now()]);

        $errorMessage = $exception !== null
            ? Str::limit(mb_convert_encoding($exception->getMessage(), 'UTF-8', 'UTF-8'), 1000)
            : null;

        $metadata = [
            'batch' => $this->batch,
            'email' => $recipient->email,
            'recipient_name' => $recipient->name,
            'delivery_type' => $this->deliveryType,
            'error' => $errorMessage,
        ];

        if ($this->notificationSequence !== null) {
            $metadata['notification_sequence'] = $this->notificationSequence;
        }

        ReportActivity::query()->create([
            'team_id' => $recipient->team_id,
            'report_id' => $recipient->report_id,
            'report_recipient_id' => $recipient->id,
            'action' => 'delivery.failed',
            'metadata' => $metadata,
        ]);

        ReportDeliveryUpdatedEvent::dispatchSafely(
            reportId: $recipient->report_id,
            recipientId: $recipient->id,
            status: 'failed',
            recipientName: $recipient->name,
            recipientEmail: $recipient->email,
            deliveryType: $this->deliveryType,
            error: $errorMessage,
        );
    }
}
