<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Client portal invitation: the client sets their own password through a
 * password-reset link. No password is ever generated for them or sent by email.
 */
class PortalAccessInvite extends ResetPassword
{
    public function __construct(string $token, private string $firmName = '')
    {
        parent::__construct($token);
    }

    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');
        $firm = $this->firmName !== '' ? $this->firmName : config('app.name');

        return (new MailMessage)
            ->subject("Your client portal access - {$firm}")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$firm} has given you access to the client portal, where you can follow the progress of your case.")
            ->line("Your username: **{$notifiable->username}**")
            ->line('Press the button below to set your own password.')
            ->action('Set my password', $this->resetUrl($notifiable))
            ->line("This link expires in {$minutes} minutes. If it has expired, ask the firm to send a new one.")
            ->line('If you did not expect this email, you can ignore it.');
    }
}
