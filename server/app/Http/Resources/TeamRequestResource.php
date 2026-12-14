<?php

namespace App\Http\Resources;

use App\Models\Assignment;
use App\Models\Proposal;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestItem;
use App\Models\Setting;
use App\Models\TimelineEvent;
use App\Support\ClientWishes;
use Illuminate\Http\Request;

/**
 * Une demande, telle que l'équipe GSF la voit : ce que voit le client, plus ses coordonnées,
 * le proche sur place, la note du coordinateur et tout le suivi (y compris ce qui est caché au client).
 * Avec le coût partenaire des propositions, pour l'agent ; jamais montré au client.
 *
 * @mixin ServiceRequest
 */
class TeamRequestResource extends ServiceRequestResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $client = $this->clientProfile;
        /** @var Assignment|null $assignment */
        $assignment = $this->assignments->firstWhere('ended_at', null);
        $base = parent::toArray($request);

        return [
            ...$base,
            'agent' => $this->assignedAgent === null ? null : [
                'id' => $this->assignedAgent->id,
                'nom' => $this->assignedAgent->user->fullName(),
            ],
            'services' => collect($base['services'])->map(function (array $service): array {
                /** @var ServiceRequestItem $item */
                $item = $this->items->firstWhere('id', $service['id']);

                return [
                    ...$service,
                    'unite' => $item->service->unit?->label(),
                    'aProposer' => $item->awaitsProposal(),
                    'devisDetaille' => $item->needsDetailedQuote(),
                    'choixClient' => $item->needsDetailedQuote() ? null : ClientWishes::of($item)->toArray(),
                    'acompteParDefaut' => $item->service->deposit_percent ?? (int) Setting::get('default_deposit_percent', 30),
                    'propositions' => $item->proposals->sortBy('created_at')->map(fn (Proposal $proposal): array => $this->proposal($proposal))->values(),
                ];
            })->values(),
            'client' => [
                'nom' => $client->user->fullName(),
                'telephone' => $client->user->phone,
                'whatsapp' => $client->whatsapp,
                'email' => $client->user->email,
                'pays' => $client->country_of_residence,
                'ville' => $client->city,
            ],
            'proche' => $this->beneficiary === null ? null : [
                'nom' => $this->beneficiary->full_name,
                'telephone' => $this->beneficiary->phone,
                'lien' => $this->beneficiary->relation,
                'ville' => $this->beneficiary->city,
            ],
            'affectation' => $assignment === null ? null : [
                'note' => $assignment->note,
                'par' => $assignment->assignedBy?->user->fullName(),
                'le' => $assignment->assigned_at->toIso8601String(),
            ],
            'suivi' => $this->whenLoaded('timeline', fn () => $this->timeline
                ->sortBy('occurred_at')
                ->map(fn (TimelineEvent $event): array => [
                    'type' => $event->type,
                    'commentaire' => $event->comment,
                    'date' => $event->occurred_at->toIso8601String(),
                    'visibleClient' => $event->visible_to_client,
                ])->values()),
        ];
    }

    /**
     * Une proposition vue par l'équipe : avec le coût partenaire, jamais montré au client.
     *
     * @return array<string, mixed>
     */
    protected function proposal(Proposal $proposal): array
    {
        $base = parent::proposal($proposal);

        return [
            ...$base,
            'bien' => $base['bien'] === null ? null : [...$base['bien'], 'partenaire' => $proposal->property !== null || $proposal->vehicle !== null],
            'coutPartenaire' => $proposal->partner_cost,
        ];
    }
}
