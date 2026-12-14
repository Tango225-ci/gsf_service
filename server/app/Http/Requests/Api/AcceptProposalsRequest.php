<?php

namespace App\Http\Requests\Api;

use App\Enums\ServiceRequestStatus;
use App\Models\Proposal;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Le client accepte ses propositions : une, et une seule, pour chaque prestation qui en attend.
 * Toutes en une fois, pour figer les montants de la demande (acompte, solde).
 */
class AcceptProposalsRequest extends FormRequest
{
    private ?ServiceRequest $serviceRequest = null;

    /**
     * Seul le client de la demande accepte.
     */
    public function authorize(): bool
    {
        $profile = $this->user()?->clientProfile;

        return $profile !== null && $this->serviceRequest()?->client_profile_id === $profile->id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'choix' => ['required', 'array', 'min:1'],
            'choix.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'choix.required' => 'Choisissez une proposition.',
            'choix.*.uuid' => 'Proposition inconnue.',
            'choix.*.distinct' => 'Proposition choisie deux fois.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $serviceRequest = $this->serviceRequest();
            if ($serviceRequest->status !== ServiceRequestStatus::ProposalsSent) {
                $validator->errors()->add('choix', 'Cette demande n\'attend pas votre choix.');

                return;
            }

            $chosen = $this->proposals();
            if ($chosen->count() !== count($this->input('choix'))) {
                $validator->errors()->add('choix', 'Une proposition choisie n\'existe plus.');

                return;
            }

            foreach ($chosen as $proposal) {
                if (! $proposal->isOpen()) {
                    $validator->errors()->add('choix', "« {$proposal->label} » ne peut plus être acceptée : elle a expiré ou a été retirée. Demandez-en une nouvelle à votre agent.");
                }
            }

            foreach ($serviceRequest->items->filter(fn (ServiceRequestItem $item): bool => $item->awaitsProposal()) as $item) {
                $count = $chosen->where('service_request_item_id', $item->id)->count();
                if ($count === 0) {
                    $validator->errors()->add('choix', "Choisissez une proposition pour « {$item->service->name} ».");
                } elseif ($count > 1) {
                    $validator->errors()->add('choix', "Une seule proposition pour « {$item->service->name} ».");
                }
            }
        }];
    }

    public function serviceRequest(): ?ServiceRequest
    {
        $id = (string) $this->route('demande');
        if (! Str::isUuid($id)) {
            return null;
        }

        return $this->serviceRequest ??= ServiceRequest::query()->with(['items.service', 'items.proposals.lines'])->find($id);
    }

    /**
     * Les propositions choisies, parmi celles des prestations de la demande.
     *
     * @return Collection<int, Proposal>
     */
    public function proposals(): Collection
    {
        $ids = (array) $this->input('choix', []);

        return $this->serviceRequest()->items
            ->flatMap(fn (ServiceRequestItem $item) => $item->proposals)
            ->filter(fn (Proposal $proposal): bool => in_array($proposal->id, $ids, true))
            ->values();
    }
}
