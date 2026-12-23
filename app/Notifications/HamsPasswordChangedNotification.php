<?php

namespace App\Notifications;

use App\Helpers\HamsTime;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your password was changed" (TI2-23), so a change the user did not make is noticed.
 */
class HamsPasswordChangedNotification extends Notification
{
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
            ->subject(trans('hams/account.mail_password_subject'))
            ->line(trans('hams/account.mail_password_line', ['time' => HamsTime::dateTime(now()).' ('.HamsTime::ZONE_NAME.')']))
            ->line(trans('hams/account.mail_not_you'));
    }
}
