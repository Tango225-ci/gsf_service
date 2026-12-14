<?php

namespace App\Http\Controllers\Api;

use App\Enums\ServiceRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AcceptProposalsRequest;
use App\Http\Requests\Api\StoreServiceRequestRequest;
use App\Http\Resources\ServiceRequestResource;
use App\Models\ClientProfile;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\RequestPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Demandes du client (« /demandes ») : envoi, liste et détail.
 * Les montants sont recalculés ici, jamais repris de l'app.
 */
class ServiceRequestController extends Controller
{
    /** Relations nécessaires à ServiceRequestResource. */
    private const WITH = [
        'items.service.category',
        'items.service.fields',
        'items.priceRule',
        'items.selectedOptions',
        'items.asset',
        'items.proposals.lines',
        'items.proposals.property.zone',
        'items.proposals.zone',
        'items.proposals.vehicle',
        'items.proposals.photos',
        'assignedAgent.user',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        return ServiceRequestResource::collection(
            $this->profile($request)->serviceRequests()->with(self::WITH)->latest('submitted_at')->get()
        );
    }

    public function show(Request $request, string $demande): ServiceRequestResource
    {
        return new ServiceRequestResource(
            $this->profile($request)->serviceRequests()->with([...self::WITH, 'timeline'])->findOrFail($demande)
        );
    }

    public function store(StoreServiceRequestRequest $request, RequestPricing $pricing): JsonResponse
    {
        $profile = $this->profile($request);
        $prepared = $request->prepared();

        $lines = array_map(fn (array $item): array => $pricing->item($item['service'], $item['price_rule'], $item['options'], $item['quantity']), $prepared);
        $totals = $pricing->totals($lines);

        $serviceRequest = DB::transaction(function () use ($request, $profile, $prepared, $lines, $totals): ServiceRequest {
            $starts = array_filter(array_column($prepared, 'start_date'));

            $serviceRequest = $profile->serviceRequests()->create([
                'number' => $this->nextNumber(),
                'beneficiary_id' => $request->input('proche'),
                'title' => $this->title($prepared),
                'status' => ServiceRequestStatus::Submitted,
                'due_at' => $starts === [] ? null : min($starts),
                'subtotal' => $totals['subtotal'],
                'fee_amount' => $totals['fee_amount'],
                'total' => $totals['total'],
                'deposit_amount' => $totals['deposit_amount'],
                'balance_amount' => $totals['balance_amount'],
                'submitted_at' => now(),
            ]);

            foreach ($prepared as $index => $item) {
                $requestItem = $serviceRequest->items()->create([
                    'service_id' => $item['service']->id,
                    'client_asset_id' => $item['asset']?->id,
                    'price_rule_id' => $item['price_rule']?->id,
                    'answers' => $item['answers'],
                    'start_date' => $item['start_date'],
                    'end_date' => $item['end_date'],
                    'quantity' => $item['quantity'],
                    'amount' => $lines[$index]['amount'],
                    'official_fees' => $lines[$index]['official_fees'],
                ]);
                $requestItem->selectedOptions()->sync($item['options']->pluck('id'));
            }

            $serviceRequest->timeline()->create([
                'type' => 'status',
                'comment' => 'Demande envoyée',
                'visible_to_client' => true,
                'author_id' => $request->user()->id,
                'occurred_at' => now(),
            ]);

            return $serviceRequest;
        });

        return (new ServiceRequestResource($serviceRequest->load([...self::WITH, 'timeline'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Le client accepte une proposition par prestation (tâche 4.4). Les autres propositions de ces prestations
     * sont déclinées, et les montants de la demande sont figés : prestations, frais officiels et frais GSF
     * des propositions s'ajoutent à ceux des prestations à prix fixe. Le paiement de l'acompte vient au lot 5.
     */
    public function accept(AcceptProposalsRequest $request, RequestPricing $pricing, string $demande): ServiceRequestResource
    {
        $serviceRequest = $request->serviceRequest();
        $chosen = $request->proposals();

        DB::transaction(function () use ($request, $serviceRequest, $chosen, $pricing): void {
            $added = $pricing->totals($chosen->map(fn (Proposal $proposal): array => $pricing->proposal($proposal))->all());

            foreach ($chosen as $proposal) {
                $item = $serviceRequest->items->firstWhere('id', $proposal->service_request_item_id);
                $item->proposals()->whereKeyNot($proposal->id)->where('status', 'sent')->update(['status' => 'declined']);
                $proposal->update(['status' => 'accepted']);
                $item->update([
                    'accepted_proposal_id' => $proposal->id,
                    'amount' => $proposal->servicesAmount(),
                    'official_fees' => $proposal->officialFees(),
                ]);
            }

            $serviceRequest->update([
                'status' => ServiceRequestStatus::ProposalAccepted,
                'subtotal' => $serviceRequest->subtotal + $added['subtotal'],
                'fee_amount' => $serviceRequest->fee_amount + $added['fee_amount'],
                'total' => $serviceRequest->total + $added['total'],
                'deposit_amount' => $serviceRequest->deposit_amount + $added['deposit_amount'],
                'balance_amount' => $serviceRequest->balance_amount + $added['balance_amount'],
            ]);

            $serviceRequest->timeline()->create([
                'type' => 'status',
                'comment' => 'Proposition acceptée : '.$chosen->map(fn (Proposal $proposal): string => $serviceRequest->items->firstWhere('id', $proposal->service_request_item_id)->service->name.' ('.$proposal->label.')')->join(', '),
                'visible_to_client' => true,
                'author_id' => $request->user()->id,
                'occurred_at' => now(),
            ]);
        });

        return new ServiceRequestResource(
            $this->profile($request)->serviceRequests()->with([...self::WITH, 'timeline'])->findOrFail($serviceRequest->id)
        );
    }

    private function profile(Request $request): ClientProfile
    {
        $profile = $request->user()->clientProfile;
        abort_if($profile === null, 403, 'Réservé aux clients.');

        return $profile;
    }

    /**
     * Numéro de la demande : GSF-2026-0142. Suite propre à chaque année.
     */
    private function nextNumber(): string
    {
        $prefix = 'GSF-'.now()->year.'-';
        $last = ServiceRequest::query()->where('number', 'like', $prefix.'%')->orderByDesc('number')->lockForUpdate()->value('number');
        $next = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Titre : le nom du service, ou « Séjour et mobilité » pour un séjour à plusieurs services.
     *
     * @param  list<array{service: Service}>  $prepared
     */
    private function title(array $prepared): string
    {
        if (count($prepared) === 1) {
            return $prepared[0]['service']->name;
        }

        $categories = array_values(array_unique(array_map(fn (array $item): string => $item['service']->category->name, $prepared)));

        return count($categories) === 1 ? $categories[0] : implode(', ', array_map(fn (array $item): string => $item['service']->name, $prepared));
    }
}
