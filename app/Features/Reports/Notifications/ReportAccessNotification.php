<?php

namespace App\Features\Reports\Notifications;

use App\Features\Reports\Enums\ReportEmailType;
use App\Features\Reports\Support\ReportEmailFormatter;
use App\Models\ReportRecipient;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReportAccessNotification extends Notification
{
    /**
     * @param  list<array<string, mixed>>  $interactions
     */
    public function __construct(
        public ReportRecipient $recipient,
        public array $interactions = [],
        public string $deliveryType = 'initial',
        public ?int $notificationSequence = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $report = $this->recipient->report;
        $report->loadMissing(['team:id,name']);

        $emailType = ReportEmailType::fromDeliveryType($this->deliveryType, $this->interactions !== []);
        $dateReference = $report->date_reference?->format('d/m/Y') ?? '—';
        $teamInfo = ReportEmailFormatter::parseTeamName($report->team->name);
        $subject = ReportEmailFormatter::subject(
            dateReference: $dateReference,
            teamName: $report->team->name,
            type: $emailType,
            notificationSequence: $this->notificationSequence,
        );

        $displayTimezone = (string) config('app.display_timezone', 'America/Sao_Paulo');
        $groupedInteractions = $emailType === ReportEmailType::Comment
            ? ReportEmailFormatter::groupInteractions($this->interactions, $teamInfo['client'], $displayTimezone)
            : [
                'groups' => [],
                'total_comments' => 0,
                'total_systems' => 0,
                'summary_label' => '',
            ];

        $fromAddress = (string) config('mail.from.address', 'hello@example.com');
        $actionUrl = route('reports.public.show', ['token' => $this->recipient->access_token]);

        return (new MailMessage)
            ->from($fromAddress, ReportEmailFormatter::SENDER_NAME)
            ->subject($subject)
            ->view(['emails.reports.access', 'emails.reports.access-text'], [
                'subjectLine' => $subject,
                'reportTitle' => ReportEmailFormatter::REPORT_TITLE,
                'emailType' => $emailType->value,
                'statusLabel' => $emailType->label(),
                'statusIcon' => $emailType->statusIconKey(),
                'statusColors' => $emailType->badgeColors(),
                'bodyIntro' => $emailType->bodyIntro(),
                'recipientFirstName' => ReportEmailFormatter::firstName($this->recipient->name),
                'clientBodyLabel' => $teamInfo['bodyLabel'],
                'dateReference' => $dateReference,
                'interactionGroups' => $groupedInteractions['groups'],
                'interactionSummary' => $groupedInteractions['summary_label'],
                'actionUrl' => $actionUrl,
                'iconPaths' => [
                    'industry' => public_path('images/email/industry.png'),
                    'industry-dark' => public_path('images/email/industry-dark.png'),
                    'calendar' => public_path('images/email/calendar.png'),
                    'calendar-dark' => public_path('images/email/calendar-dark.png'),
                    'status-new' => public_path('images/email/status-new.png'),
                    'status-new-dark' => public_path('images/email/status-new-dark.png'),
                    'status-resend' => public_path('images/email/status-resend.png'),
                    'status-resend-dark' => public_path('images/email/status-resend-dark.png'),
                    'status-comment' => public_path('images/email/status-comment.png'),
                    'status-comment-dark' => public_path('images/email/status-comment-dark.png'),
                    'comments-head' => public_path('images/email/comments-head.png'),
                    'comments-head-dark' => public_path('images/email/comments-head-dark.png'),
                    'user' => public_path('images/email/user.png'),
                    'user-dark' => public_path('images/email/user-dark.png'),
                    'document-white' => public_path('images/email/document-white.png'),
                    'arrow-white' => public_path('images/email/arrow-white.png'),
                    'feature-results' => public_path('images/email/feature-results.png'),
                    'feature-results-dark' => public_path('images/email/feature-results-dark.png'),
                    'feature-charts' => public_path('images/email/feature-charts.png'),
                    'feature-charts-dark' => public_path('images/email/feature-charts-dark.png'),
                    'feature-evaluation' => public_path('images/email/feature-evaluation.png'),
                    'feature-evaluation-dark' => public_path('images/email/feature-evaluation-dark.png'),
                    'feature-interactions' => public_path('images/email/feature-interactions.png'),
                    'feature-interactions-dark' => public_path('images/email/feature-interactions-dark.png'),
                    'shield' => public_path('images/email/shield.png'),
                    'shield-dark' => public_path('images/email/shield-dark.png'),
                ],
            ]);
    }
}
