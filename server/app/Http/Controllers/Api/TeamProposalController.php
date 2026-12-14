<?php

namespace App\Http\Controllers\Api;

use App\Enums\PricingUnit;
use App\Enums\Role;
use App\Enums\ServiceRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreProposalRequest;
use App\Http\Resources\TeamRequestResource;
use App\Models\Attachment;
use App\Models\PartnerProperty;
use App\Models\PartnerVehicle;
use App\Models\Proposal;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Propositions et devis de l'agent (lot 4, tâche 4.3). Une proposition part chez le client dès qu'elle est
 * créée ; l'agent peut la retirer tant que le client ne l'a pas acceptée.
 */
class TeamProposalController extends Controller
{
    /** Statuts à partir desquels l'envoi d'une proposition fait passer la demande à « Propositions envoyées ». */
    private const BEFORE_PROPOSALS = [
        ServiceRequestStatus::Submitted,
        ServiceRequestStatus::Assigned,
        ServiceRequestStatus::Searching,
    ];

    /**
     * Envoi d'un devis, ou de une à cinq options au choix d'un coup (Option A, B…), chacune avec ses frais GSF.
     */
    public function store(StoreProposalRequest $request, string $demande): TeamRequestResource
    {
        $serviceRequest = $request->serviceRequest();
        $item = $request->item();
        $detailed = $item->needsDetailedQuote();

        DB::transaction(function () use ($request, $serviceRequest, $item, $detailed): void {
            $common = [
                'created_by_id' => $request->user()->employee->id,
                'deposit_percent' => (int) $request->validated('acompte'),
                'valid_until' => $request->validated('valableJusquau'),
                'status' => 'sent',
            ];
            $labels = $item->proposals()->pluck('label')->all();
            $sent = [];

            if ($detailed) {
                $lines = collect($request->validated('lignes'));
                $total = (int) $lines->sum('montant');
                $proposal = $item->proposals()->create([
                    ...$common,
                    'label' => $this->label($labels, true),
                    'description' => $request->validated('description'),
                    'unit_price' => $total,
                    'quantity' => 1,
                    'total' => $total,
                    'service_fee' => (int) $request->validated('fraisGsf'),
                ]);
                $lines->each(fn (array $line) => $proposal->lines()->create([
                    'label' => $line['libelle'],
                    'kind' => $line['type'] === 'frais_officiels' ? 'official_fee' : $line['type'],
                    'amount' => (int) $line['montant'],
                ]));
                $sent[] = $proposal->label;
            } else {
                foreach ($request->validated('options') as $option) {
                    $asset = $request->asset($option['bien'] ?? null);
                    $label = $this->label($labels, false);
                    $labels[] = $label;
                    $proposal = $item->proposals()->create([
                        ...$common,
                        'label' => $label,
                        'partner_property_id' => $asset instanceof PartnerProperty ? $asset->id : null,
                        'partner_vehicle_id' => $asset instanceof PartnerVehicle ? $asset->id : null,
                        // Marque et série : seulement pour un véhicule hors partenaire
                        'vehicle_brand' => $asset === null && $item->service->unit === PricingUnit::Day ? ($option['marque'] ?? null) : null,
                        'vehicle_series' => $asset === null && $item->service->unit === PricingUnit::Day ? ($option['serie'] ?? null) : null,
                        // Lieu et localisation : seulement pour une résidence hors partenaire
                        'zone_id' => $asset === null && $item->service->unit === PricingUnit::Night ? ($option['lieu'] ?? null) : null,
                        'address' => $asset === null && $item->service->unit === PricingUnit::Night ? ($option['adresse'] ?? null) : null,
                        'map_url' => $item->service->unit === PricingUnit::Night ? ($option['carte'] ?? null) : null,
                        'description' => $option['description'] ?? null,
                        'unit_price' => (int) $option['prixUnitaire'],
                        'quantity' => (int) $option['quantite'],
                        'total' => (int) $option['prixUnitaire'] * (int) $option['quantite'],
                        'partner_cost' => $asset === null ? null : ($option['coutPartenaire'] ?? null),
                        'service_fee' => (int) $option['fraisGsf'],
                    ]);
                    // Les photos envoyées avant (POST /equipe/photos) sont rattachées à l'option
                    Attachment::query()->whereIn('id', $option['photos'] ?? [])->update(['owner_type' => $proposal->getMorphClass(), 'owner_id' => $proposal->id]);
                    $sent[] = $label;
                }
            }

            if (in_array($serviceRequest->status, self::BEFORE_PROPOSALS, true)) {
                $serviceRequest->update(['status' => ServiceRequestStatus::ProposalsSent]);
            }

            $serviceRequest->timeline()->create([
                'service_request_item_id' => $item->id,
                'type' => 'proposal',
                'comment' => ($detailed ? 'Devis reçu' : (count($sent) > 1 ? 'Propositions reçues' : 'Proposition reçue'))
                    ." : {$item->service->name} (".implode(', ', $sent).')',
                'visible_to_client' => true,
                'author_id' => $request->user()->id,
                'occurred_at' => now(),
            ]);
        });

        return $this->fresh($serviceRequest);
    }

    /**
     * Retrait d'une proposition pas encore acceptée : elle reste dans l'historique avec le statut « withdrawn ».
     * Sans autre proposition en attente, la demande revient à « Prise en charge ».
     */
    public function destroy(Request $request, string $proposition): TeamRequestResource
    {
        $proposal = Proposal::query()->with('item.serviceRequest', 'item.service')->findOrFail($proposition);
        $serviceRequest = $proposal->item->serviceRequest;
        $employee = $request->user()->employee;

        abort_unless(
            $request->user()->hasRole(Role::Agent->value) && $employee !== null && $serviceRequest->assigned_agent_id === $employee->id,
            403,
            "Seul l'agent de la demande peut retirer ses propositions.",
        );
        abort_if($proposal->status !== 'sent', 422, 'Cette proposition ne peut plus être retirée.');

        DB::transaction(function () use ($request, $proposal, $serviceRequest): void {
            $proposal->update(['status' => 'withdrawn']);

            $stillWaiting = Proposal::query()
                ->whereIn('service_request_item_id', $serviceRequest->items()->select('id'))
                ->where('status', 'sent')
                ->exists();
            if (! $stillWaiting && $serviceRequest->status === ServiceRequestStatus::ProposalsSent) {
                $serviceRequest->update(['status' => ServiceRequestStatus::Assigned]);
            }

            $serviceRequest->timeline()->create([
                'service_request_item_id' => $proposal->service_request_item_id,
                'type' => 'proposal',
                'comment' => "Proposition retirée : {$proposal->item->service->name} ({$proposal->label})",
                'visible_to_client' => true,
                'author_id' => $request->user()->id,
                'occurred_at' => now(),
            ]);
        });

        return $this->fresh($serviceRequest);
    }

    /**
     * « Option A », « Option B »… pour des choix ; « Devis », « Devis 2 »… pour un devis.
     * Suit le dernier libellé utilisé, pour ne pas réutiliser celui d'une proposition retirée.
     *
     * @param  list<string>  $existing
     */
    private function label(array $existing, bool $detailed): string
    {
        if ($detailed) {
            $numbers = array_map(fn (string $label): int => (int) (trim(substr($label, 5)) ?: 1), preg_grep('/^Devis/', $existing));

            return $numbers === [] ? 'Devis' : 'Devis '.(max($numbers) + 1);
        }

        $letters = array_map(fn (string $label): int => ord(substr($label, -1)), preg_grep('/^Option [A-Z]$/', $existing));

        return 'Option '.chr(min($letters === [] ? ord('A') : max($letters) + 1, ord('Z')));
    }

    private function fresh(ServiceRequest $serviceRequest): TeamRequestResource
    {
        return new TeamRequestResource($serviceRequest->fresh()->load([...TeamRequestController::WITH, 'timeline']));
    }
}
