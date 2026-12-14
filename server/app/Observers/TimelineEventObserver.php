<?php

namespace App\Observers;

use App\Models\TimelineEvent;
use App\Notifications\RequestUpdatedNotification;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Chaque événement du suivi visible du client lui envoie une notification,
 * sauf s'il en est l'auteur (sa propre demande envoyée, par exemple).
 * Après validation de la transaction : pas de notification pour un changement annulé.
 */
class TimelineEventObserver implements ShouldHandleEventsAfterCommit
{
    public function created(TimelineEvent $event): void
    {
        if (! $event->visible_to_client || blank($event->comment)) {
            return;
        }

        $serviceRequest = $event->serviceRequest()->with('clientProfile.user')->first();
        $client = $serviceRequest?->clientProfile?->user;

        if ($client === null || $client->id === $event->author_id) {
            return;
        }

        $client->notify(new RequestUpdatedNotification($serviceRequest, $event));
    }
}
