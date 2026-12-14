<?php

namespace App\Notifications;

use App\Models\Message;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Notification dans l'app : un nouveau message dans le fil d'une demande.
 * Le push viendra s'ajouter à ce canal (lot 6).
 */
class NewMessageNotification extends Notification
{
    public function __construct(public ServiceRequest $serviceRequest, public Message $message, public User $sender) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, request_id: string, number: string, title: string|null, message_id: string, text: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'message',
            'request_id' => $this->serviceRequest->id,
            'number' => $this->serviceRequest->number,
            'title' => $this->serviceRequest->title,
            'message_id' => $this->message->id,
            'text' => 'Message de '.$this->sender->fullName().' : '.Str::limit((string) $this->message->text, 120),
        ];
    }
}
