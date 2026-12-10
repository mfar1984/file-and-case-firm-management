<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A short email to a client about their case. It names the case number and what
 * happened, never the case details: those stay in the portal or with the firm.
 */
class ClientCaseUpdate extends Notification
{
    use Queueable;

    /** @param string[] $lines */
    public function __construct(
        public string $event,
        public string $subjectLine,
        public string $clientName,
        public string $firmName,
        public array $lines,
        public ?string $portalUrl = null,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subjectLine . ' - ' . $this->firmName)
            ->greeting('Hello ' . $this->clientName . ',');

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        if ($this->portalUrl) {
            $mail->line('You can see the details in the client portal.')
                ->action('Open the client portal', $this->portalUrl);
        } else {
            $mail->line('If you have any questions, please contact us.');
        }

        return $mail->salutation('Regards,' . "\n" . $this->firmName)
            ->line('This is an automatic message. Please do not reply to it.');
    }
}
