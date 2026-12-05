<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent when an administrator resets a user's password in User Management.
 * The user chooses the new password through the link: none is generated,
 * shown on screen or sent by email.
 */
class PasswordResetLink extends ResetPassword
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
            ->subject("Set a new password - {$firm}")
            ->greeting("Hello {$notifiable->name},")
            ->line("An administrator at {$firm} has reset the password of your account. Your old password no longer works.")
            ->line("Your username: **{$notifiable->username}**")
            ->line('Press the button below to choose a new password.')
            ->action('Set a new password', $this->resetUrl($notifiable))
            ->line("This link expires in {$minutes} minutes. If it has expired, ask your administrator to send a new one.")
            ->line('If you did not expect this email, contact your administrator.');
    }
}
