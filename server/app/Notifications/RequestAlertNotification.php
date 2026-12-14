<?php

namespace App\Notifications;

use App\Models\ServiceRequest;
use Illuminate\Notifications\Notification;

/**
 * Notification dans l'app : une alerte sur une demande (retard, propositions qui expirent…),
 * pour l'équipe ou un rappel pour le client. Le push viendra s'ajouter à ce canal (lot 6).
 */
class RequestAlertNotification extends Notification
{
    public function __construct(public ServiceRequest $serviceRequest, public string $text) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, request_id: string, number: string, title: string|null, text: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'alerte',
            'request_id' => $this->serviceRequest->id,
            'number' => $this->serviceRequest->number,
            'title' => $this->serviceRequest->title,
            'text' => $this->text,
        ];
    }
}
