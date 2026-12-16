<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the old email address once the change applies (TI2-23).
 */
class HamsEmailChangedNotification extends Notification
{
    public function __construct(public string $newEmail) {}

    /**
     * @return array<int, string>
     */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->subject(trans('hams/account.mail_email_subject'))
            ->line(trans('hams/account.mail_email_line', ['email' => $this->newEmail]))
            ->line(trans('hams/account.mail_not_you'));
    }
}
