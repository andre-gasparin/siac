<?php

namespace App\Features\Teams\Notifications;

use App\Models\TeamInvitation as TeamInvitationModel;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public TeamInvitationModel $invitation)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $this->invitation->loadMissing(['team:id,name', 'inviter:id,name']);

        $team = $this->invitation->team;
        $inviter = $this->invitation->inviter;
        $appName = (string) config('app.name', 'sIAc3');
        $subject = "Convite para participar de {$team->name} - {$appName}";
        $hasExistingAccount = User::query()
            ->where('email', $this->invitation->email)
            ->exists();

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.teams.invitation', [
                'subjectLine' => $subject,
                'appName' => $appName,
                'teamName' => $team->name,
                'inviterName' => $inviter->name,
                'roleLabel' => $this->invitation->role->label(),
                'invitedEmail' => $this->invitation->email,
                'expiresAt' => $this->invitation->expires_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                'hasExistingAccount' => $hasExistingAccount,
                'actionLabel' => $hasExistingAccount ? 'Aceitar convite e entrar' : 'Definir senha e acessar',
                'actionUrl' => route('invitations.show', ['invitation' => $this->invitation->code]),
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'invitation_id' => $this->invitation->id,
            'team_id' => $this->invitation->team_id,
            'team_name' => $this->invitation->team->name,
            'role' => $this->invitation->role->value,
        ];
    }
}
