<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a new email address (TI2-23): the change applies only when this link is opened.
 */
class HamsVerifyNewEmailNotification extends Notification
{
    public function __construct(public string $link, public int $hours) {}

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
            ->subject(trans('hams/account.mail_verify_subject'))
            ->line(trans('hams/account.mail_verify_line'))
            ->action(trans('hams/account.mail_verify_action'), $this->link)
            ->line(trans('hams/account.mail_verify_expiry', ['hours' => $this->hours]));
    }
}
