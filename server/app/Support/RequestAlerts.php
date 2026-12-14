<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\ServiceRequestStatus;
use App\Models\Proposal;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\RequestAlertNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tâche 4.6 : expiration automatique des propositions et alertes de retard (commande demandes:alertes).
 *
 * Chaque alerte n'est envoyée qu'une fois : elle laisse dans le suivi un événement interne (type « alert »),
 * jamais montré au client, qui sert aussi d'historique à l'équipe.
 */
class RequestAlerts
{
    /** Heures sans affectation avant d'alerter les coordinateurs. */
    public const UNASSIGNED_HOURS = 24;

    /** Jours avant l'échéance où une demande sans proposition devient une alerte (comme le jaune de l'app). */
    public const NEAR_DAYS = 3;

    /** Heures avant l'expiration des propositions où le client reçoit un rappel. */
    public const REMINDER_HOURS = 24;

    /** Statuts où rien n'a encore été proposé au client. */
    private const BEFORE_PROPOSALS = [ServiceRequestStatus::Submitted, ServiceRequestStatus::Assigned, ServiceRequestStatus::Searching];

    /** Statuts avant le paiement : au-delà, l'échéance (l'arrivée, le rendez-vous) est le début de la prestation. */
    private const BEFORE_PAYMENT = [...self::BEFORE_PROPOSALS, ServiceRequestStatus::ProposalsSent, ServiceRequestStatus::ProposalAccepted];

    /**
     * Tout ce qu'il y a à faire à un instant donné.
     *
     * @return array{expired: int, alerts: int}
     */
    public function run(): array
    {
        $expired = $this->expireProposals();

        return ['expired' => $expired, 'alerts' => $this->unassigned() + $this->nearDeadline() + $this->late() + $this->expiringSoon()];
    }

    /**
     * Les propositions envoyées dont la validité est passée deviennent « expirées ». Le client le voit dans son
     * suivi (et en est notifié) ; l'agent et les coordinateurs sont alertés. Sans proposition encore valable,
     * la demande revient à « Prise en charge » : l'agent doit proposer à nouveau.
     *
     * @return int Nombre de propositions expirées
     */
    public function expireProposals(): int
    {
        $proposals = Proposal::query()
            ->where('status', 'sent')
            ->where('valid_until', '<', now())
            ->with('item.service', 'item.serviceRequest')
            ->get();

        $proposals->groupBy(fn (Proposal $proposal) => $proposal->item->service_request_id)->each(function (Collection $expired): void {
            /** @var ServiceRequest $serviceRequest */
            $serviceRequest = $expired->first()->item->serviceRequest;
            $summary = $expired->groupBy(fn (Proposal $proposal) => $proposal->item->service->name)
                ->map(fn (Collection $group, string $service): string => $service.' ('.$group->pluck('label')->sort()->join(', ').')')
                ->join(', ');

            DB::transaction(function () use ($serviceRequest, $expired, $summary): void {
                Proposal::query()->whereKey($expired->pluck('id'))->update(['status' => 'expired']);

                $stillOpen = Proposal::query()
                    ->whereHas('item', fn ($query) => $query->where('service_request_id', $serviceRequest->id))
                    ->where('status', 'sent')
                    ->exists();
                if (! $stillOpen && $serviceRequest->status === ServiceRequestStatus::ProposalsSent) {
                    $serviceRequest->update(['status' => ServiceRequestStatus::Assigned]);
                }

                $serviceRequest->timeline()->create([
                    'type' => 'proposal',
                    'comment' => (count($expired) > 1 ? 'Propositions expirées : ' : 'Proposition expirée : ').$summary,
                    'visible_to_client' => true,
                    'occurred_at' => now(),
                ]);
            });

            $this->alertTeam($serviceRequest, 'Propositions expirées sans choix du client : '.$summary.'. Proposez à nouveau ou relancez le client.', withAgent: true);
        });

        return $proposals->count();
    }

    /**
     * Demandes pas encore affectées après UNASSIGNED_HOURS heures : alerte aux coordinateurs.
     */
    public function unassigned(): int
    {
        return $this->each(
            ServiceRequest::query()->where('status', ServiceRequestStatus::Submitted)->where('submitted_at', '<', now()->subHours(self::UNASSIGNED_HOURS)),
            fn (ServiceRequest $serviceRequest): string => 'À affecter depuis plus de '.self::UNASSIGNED_HOURS.' h',
            withAgent: false,
        );
    }

    /**
     * Échéance dans NEAR_DAYS jours ou moins et rien proposé au client : alerte à l'agent et aux coordinateurs.
     */
    public function nearDeadline(): int
    {
        return $this->each(
            ServiceRequest::query()
                ->whereIn('status', self::BEFORE_PROPOSALS)
                ->whereBetween('due_at', [now(), now()->addDays(self::NEAR_DAYS)->endOfDay()]),
            fn (ServiceRequest $serviceRequest): string => 'Échéance le '.$serviceRequest->due_at->format('d/m/Y').' et rien n\'a encore été proposé au client',
            withAgent: true,
        );
    }

    /**
     * Échéance dépassée avant le paiement : alerte à l'agent et aux coordinateurs.
     */
    public function late(): int
    {
        return $this->each(
            ServiceRequest::query()->whereIn('status', self::BEFORE_PAYMENT)->where('due_at', '<', now()),
            fn (ServiceRequest $serviceRequest): string => 'En retard : échéance dépassée ('.$serviceRequest->due_at->format('d/m/Y').')',
            withAgent: true,
        );
    }

    /**
     * Propositions qui expirent dans REMINDER_HOURS heures sans choix du client : rappel au client.
     */
    public function expiringSoon(): int
    {
        $count = 0;
        ServiceRequest::query()
            ->where('status', ServiceRequestStatus::ProposalsSent)
            ->whereHas('items.proposals', fn ($query) => $query->where('status', 'sent')->whereBetween('valid_until', [now(), now()->addHours(self::REMINDER_HOURS)]))
            ->with('clientProfile.user', 'items.proposals')
            ->get()
            ->each(function (ServiceRequest $serviceRequest) use (&$count): void {
                $first = $serviceRequest->items->flatMap->proposals->where('status', 'sent')->min('valid_until');
                $key = 'Rappel au client : propositions à choisir avant le '.$first->format('d/m/Y à H:i');
                if ($this->once($serviceRequest, $key)) {
                    $serviceRequest->clientProfile->user->notify(new RequestAlertNotification(
                        $serviceRequest,
                        'Vos propositions expirent le '.$first->format('d/m/Y à H:i').' : choisissez avant, ou demandez-en d\'autres à votre agent.',
                    ));
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Alerte l'équipe pour chaque demande de la requête, une seule fois par texte.
     *
     * @param  Builder<ServiceRequest>  $query
     * @param  callable(ServiceRequest): string  $text
     */
    private function each($query, callable $text, bool $withAgent): int
    {
        $count = 0;
        $query->with('assignedAgent.user')->get()->each(function (ServiceRequest $serviceRequest) use ($text, $withAgent, &$count): void {
            $message = $text($serviceRequest);
            if ($this->once($serviceRequest, $message)) {
                $this->alertTeam($serviceRequest, $message, $withAgent, recordEvent: false);
                $count++;
            }
        });

        return $count;
    }

    /**
     * Enregistre l'alerte dans le suivi interne si elle n'y est pas déjà. Vrai si elle est nouvelle.
     */
    private function once(ServiceRequest $serviceRequest, string $text): bool
    {
        if ($serviceRequest->timeline()->where('type', 'alert')->where('comment', $text)->exists()) {
            return false;
        }

        $serviceRequest->timeline()->create(['type' => 'alert', 'comment' => $text, 'visible_to_client' => false, 'occurred_at' => now()]);

        return true;
    }

    /**
     * Notifie l'agent affecté (si demandé) et les coordinateurs.
     */
    private function alertTeam(ServiceRequest $serviceRequest, string $text, bool $withAgent, bool $recordEvent = true): void
    {
        if ($recordEvent) {
            $serviceRequest->timeline()->create(['type' => 'alert', 'comment' => $text, 'visible_to_client' => false, 'occurred_at' => now()]);
        }

        $recipients = User::query()->role(Role::Coordinator->value)->get();
        $agent = $serviceRequest->assignedAgent?->user;
        if ($withAgent && $agent !== null) {
            $recipients->push($agent);
        }

        Notification::send($recipients->unique('id'), new RequestAlertNotification($serviceRequest, $text));
    }
}
