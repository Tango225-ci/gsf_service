<?php

namespace App\Notifications;

use App\Models\ServiceRequest;
use App\Models\TimelineEvent;
use Illuminate\Notifications\Notification;

/**
 * Notification dans l'app : la demande du client a changé (prise en charge, proposition reçue…).
 * Créée pour chaque événement du suivi visible du client. Le push viendra s'ajouter à ce canal (lot 6).
 */
class RequestUpdatedNotification extends Notification
{
    public function __construct(public ServiceRequest $serviceRequest, public TimelineEvent $event) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{request_id: string, number: string, title: string|null, event_id: string, text: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'request_id' => $this->serviceRequest->id,
            'number' => $this->serviceRequest->number,
            'title' => $this->serviceRequest->title,
            'event_id' => $this->event->id,
            'text' => (string) $this->event->comment,
        ];
    }
}
