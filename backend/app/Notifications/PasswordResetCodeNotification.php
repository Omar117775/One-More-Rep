<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Six-digit password reset code (sent synchronously; no link). The language comes from the user's locale. */
class PasswordResetCodeNotification extends Notification
{
    public function __construct(public readonly string $code) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your One More Rep password reset code'))
            ->view(['mail.auth-code', 'mail.auth-code-text'], [
                'code' => $this->code,
                'minutes' => (int) config('auth_codes.ttl_minutes', 15),
                'intro' => __('Use this code to reset your password.'),
            ]);
    }
}
