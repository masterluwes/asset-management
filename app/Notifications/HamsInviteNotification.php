<?php

namespace App\Notifications;

use App\Models\CompanyableScope;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The HAMS invite email (TI2-20): names the hotel. The password link comes from the Snipe-IT welcome email, which stays as it is.
 */
class HamsInviteNotification extends WelcomeNotification
{
    public function toMail(): MailMessage
    {
        // Read without property isolation: the sender may be a Super Admin, who belongs to no property.
        $property = $this->user->companies()->withoutGlobalScope(CompanyableScope::class)->value('name');
        $text = fn (string $key): string => trans('hams.invite_mail.'.$key.($property ? '' : '_no_property'), ['property' => $property]);

        return (new MailMessage)
            ->subject($text('subject'))
            ->greeting(trans('hams.invite_mail.greeting', ['name' => $this->user->first_name]))
            ->line($text('line'))
            ->line(trans('hams.invite_mail.sign_in_with', ['email' => $this->user->email]))
            ->action(trans('hams.invite_mail.action'), route('password.reset', ['token' => $this->token, 'email' => $this->user->email]))
            ->line(trans('hams.invite_mail.expiry', ['hours' => (int) (config('auth.passwords.invites.expire', 2880) / 60)]));
    }
}
