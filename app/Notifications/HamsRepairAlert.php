<?php

namespace App\Notifications;

use App\Helpers\HamsAlerts;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A step between Staff and Maintenance (TI2-45): a problem was reported, a repair is fixed, or it did not work.
 */
class HamsRepairAlert extends Notification
{
    /**
     * @param  array{kind: string, property: int, by: string, count: int, asset: int, asset_name: ?string, room_id: ?int, room: ?string, note: ?string, urgent: bool}  $alert
     */
    public function __construct(public array $alert) {}

    /**
     * @return array<int, string>
     */
    public function via(): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->alert;
    }

    public function toMail(): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(($this->alert['urgent'] ? trans('hams/repairs.urgent').': ' : '').HamsAlerts::title($this->alert))
            ->line(trans('hams/alerts.kinds.'.$this->alert['kind'], ['name' => $this->alert['by']]));
        if ($this->alert['note']) {
            $mail->line($this->alert['note']);
        }

        return $mail->action(trans('hams/alerts.open'), HamsAlerts::url($this->alert));
    }
}
