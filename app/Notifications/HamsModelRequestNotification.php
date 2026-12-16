<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Request a model" (TI2-26): asks the Super Admin, who keeps the shared model list, to add a missing model.
 */
class HamsModelRequestNotification extends Notification
{
    /**
     * @param  array{model: string, maker?: ?string, details?: ?string}  $request
     */
    public function __construct(public string $property, public string $requestedBy, public array $request) {}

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
            ->subject(trans('hams/assets.request_subject', ['property' => $this->property]))
            ->line(trans('hams/assets.request_line', ['name' => $this->requestedBy, 'property' => $this->property]))
            ->line(trans('hams/assets.model').': '.$this->request['model'])
            ->line(trans('hams/assets.maker').': '.(($this->request['maker'] ?? null) ?: '-'))
            ->line(trans('hams/assets.request_details').': '.(($this->request['details'] ?? null) ?: '-'));
    }
}
