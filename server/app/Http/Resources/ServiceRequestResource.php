<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use App\Models\Proposal;
use App\Models\ProposalLine;
use App\Models\ServiceField;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestItem;
use App\Models\TimelineEvent;
use App\Models\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Une demande, telle que le client la voit. Jamais de coût interne, de prix partenaire
 * ni de note interne.
 *
 * @mixin ServiceRequest
 */
class ServiceRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $items = $this->items;
        $quote = $items->contains(fn (ServiceRequestItem $item): bool => $item->awaitsProposal());

        return [
            'id' => $this->id,
            'numero' => $this->number,
            'titre' => $this->title,
            'statut' => $this->status->value,
            'statutLibelle' => $this->status->label(),
            'enAttente' => $this->on_hold,
            'envoyeeLe' => $this->submitted_at?->toIso8601String(),
            'echeance' => $this->due_at?->toDateString(),
            'agent' => $this->assignedAgent === null ? null : ['nom' => $this->assignedAgent->user->fullName()],
            'montants' => [
                'sousTotal' => $this->subtotal,
                'fraisGsf' => $this->fee_amount,
                'total' => $this->total,
                'acompte' => $this->deposit_amount,
                'solde' => $this->balance_amount,
                'complet' => ! $quote,
            ],
            'services' => $items->map(fn (ServiceRequestItem $item): array => [
                'id' => $item->id,
                'slug' => $item->service->slug,
                'nom' => $item->service->name,
                'categorie' => $item->service->category->slug,
                'surDevis' => $item->awaitsProposal(),
                'montant' => $item->amount,
                'fraisOfficiels' => $item->official_fees,
                'debut' => $item->start_date?->toDateString(),
                'fin' => $item->end_date?->toDateString(),
                'quantite' => $item->quantity,
                'formule' => $item->priceRule?->label,
                'options' => $item->selectedOptions->pluck('label')->values(),
                'terrain' => $item->asset === null ? null : ['id' => $item->asset->id, 'libelle' => $item->asset->label],
                'reponses' => $this->answers($item),
                // Propositions envoyées ou acceptée ; les retirées et les déclinées ne sont plus montrées
                'propositions' => $item->relationLoaded('proposals')
                    ? $item->proposals->whereIn('status', ['sent', 'accepted'])->sortBy('created_at')->map(fn (Proposal $proposal): array => $this->proposal($proposal))->values()
                    : [],
                'propositionAcceptee' => $item->accepted_proposal_id,
            ])->values(),
            'suivi' => $this->whenLoaded('timeline', fn () => $this->timeline
                ->where('visible_to_client', true)
                ->sortBy('occurred_at')
                ->map(fn (TimelineEvent $event): array => [
                    'type' => $event->type,
                    'commentaire' => $event->comment,
                    'date' => $event->occurred_at->toIso8601String(),
                ])->values()),
        ];
    }

    /**
     * Réponses au formulaire, lisibles : libellé du champ et valeur mise en forme.
     *
     * @return list<array{libelle: string, valeur: string}>
     */
    private function answers(ServiceRequestItem $item): array
    {
        $answers = $item->answers ?? [];
        $lines = [];

        foreach ($item->service->fields as $field) {
            if (! array_key_exists($field->key, $answers)) {
                continue;
            }
            $lines[] = ['libelle' => $field->label, 'valeur' => $this->format($field, $answers[$field->key])];
        }

        return $lines;
    }

    /**
     * « 2 adultes, 1 enfant ».
     */
    private function people(int $adults, int $children): string
    {
        $text = $adults.' adulte'.($adults > 1 ? 's' : '');

        return $children > 0 ? $text.', '.$children.' enfant'.($children > 1 ? 's' : '') : $text;
    }

    private function format(ServiceField $field, mixed $value): string
    {
        $date = fn (string $d): string => CarbonImmutable::parse($d)->format('d/m/Y');

        return match (true) {
            $field->type === 'date_range' && is_array($value) && isset($value['debut'], $value['fin']) => $date($value['debut']).' → '.$date($value['fin']),
            $field->type === 'date' && is_string($value) => strlen((string) $value) > 10
                ? CarbonImmutable::parse((string) $value)->format('d/m/Y à H:i')
                : $date((string) $value),
            $field->type === 'zone' && is_string($value) && Str::isUuid($value) => Zone::query()->whereKey($value)->value('name') ?? '—',
            $field->type === 'multi_select' => implode(', ', (array) $value),
            $field->type === 'people' && is_array($value) => $this->people((int) ($value['adultes'] ?? 0), (int) ($value['enfants'] ?? 0)),
            default => is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value,
        };
    }

    /**
     * Une proposition, telle que le client la voit : jamais de prix partenaire ni de marge.
     * expiree : envoyée mais plus valable, le client ne peut plus l'accepter.
     *
     * @return array<string, mixed>
     */
    protected function proposal(Proposal $proposal): array
    {
        return [
            'id' => $proposal->id,
            'libelle' => $proposal->label,
            'statut' => $proposal->status,
            'expiree' => $proposal->status === 'sent' && ! $proposal->isOpen(),
            'description' => $proposal->description,
            'bien' => match (true) {
                $proposal->property !== null => ['type' => 'residence', 'nom' => $proposal->property->name],
                $proposal->vehicle !== null => ['type' => 'vehicule', 'nom' => $proposal->vehicle->model],
                $proposal->vehicle_brand !== null => ['type' => 'vehicule', 'nom' => trim($proposal->vehicle_brand.' '.$proposal->vehicle_series)],
                default => null,
            },
            'prixUnitaire' => $proposal->unit_price,
            'quantite' => $proposal->quantity,
            'total' => $proposal->total,
            'fraisGsf' => $proposal->service_fee,
            'acompte' => $proposal->deposit_percent,
            'valableJusquau' => $proposal->valid_until?->toIso8601String(),
            'envoyeeLe' => $proposal->created_at->toIso8601String(),
            // Résidence : commune et localisation, reprises de la fiche du partenaire ou saisies par l'agent
            'lieu' => ($proposal->property?->zone ?? $proposal->zone)?->name,
            'adresse' => $proposal->property?->address ?? $proposal->address,
            'carte' => $proposal->map_url,
            'marque' => $proposal->vehicle_brand,
            'serie' => $proposal->vehicle_series,
            'photos' => $proposal->photos->map(fn (Attachment $photo): array => ['id' => $photo->id, 'url' => route('api.files.show', $photo)])->values(),
            'lignes' => $proposal->lines->map(fn (ProposalLine $line): array => [
                'libelle' => $line->label,
                'type' => $line->kind === 'official_fee' ? 'frais_officiels' : $line->kind,
                'montant' => $line->amount,
            ])->values(),
        ];
    }
}
