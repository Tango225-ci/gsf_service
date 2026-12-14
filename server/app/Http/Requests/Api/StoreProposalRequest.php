<?php

namespace App\Http\Requests\Api;

use App\Enums\PricingUnit;
use App\Enums\Role;
use App\Models\Attachment;
use App\Models\PartnerProperty;
use App\Models\PartnerVehicle;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestItem;
use App\Models\Zone;
use App\Support\ClientWishes;
use App\Support\VehicleBrands;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Propositions de l'agent pour une prestation de sa demande.
 *
 * - Service « À partir de » (résidence, véhicule) : une ou plusieurs options au choix (« options »), chacune avec
 *   un bien du partenaire ou une description, prix unitaire × quantité et ses frais GSF. Jamais sous le budget
 *   du client, et un bien du partenaire doit correspondre à ses choix (App\Support\ClientWishes).
 * - Service « Sur devis » : un devis (« lignes » : prestation, option, frais officiels) et ses frais GSF.
 *
 * Frais de service GSF : toujours un montant fixe, jamais un pourcentage. Acompte en % et validité communs.
 */
class StoreProposalRequest extends FormRequest
{
    /** Nombre d'options envoyées en une fois. */
    public const MAX_OPTIONS = 5;

    /** Nombre de photos par option. */
    public const MAX_PHOTOS = 8;

    private ?ServiceRequest $serviceRequest = null;

    private ?ServiceRequestItem $item = null;

    /**
     * Seul l'agent affecté à la demande propose.
     */
    public function authorize(): bool
    {
        $employee = $this->user()?->employee;

        return $employee !== null
            && $this->user()->hasRole(Role::Agent->value)
            && $this->serviceRequest()?->assigned_agent_id === $employee->id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $detailed = $this->item()?->needsDetailedQuote() ?? false;
        $money = ['integer', 'min:0', 'max:1000000000'];

        return [
            'service' => ['required', 'uuid'],
            'acompte' => ['required', 'integer', 'min:0', 'max:100'],
            'valableJusquau' => ['required', 'date', 'after:now'],

            // Devis
            'lignes' => $detailed ? ['required', 'array', 'min:1', 'max:30'] : ['prohibited'],
            'lignes.*.libelle' => ['required', 'string', 'max:255'],
            'lignes.*.type' => ['required', Rule::in(['service', 'option', 'frais_officiels'])],
            'lignes.*.montant' => ['required', ...$money],
            'fraisGsf' => $detailed ? ['required', ...$money] : ['prohibited'],
            'description' => ['nullable', 'string', 'max:2000'],

            // Options au choix
            'options' => $detailed ? ['prohibited'] : ['required', 'array', 'min:1', 'max:'.self::MAX_OPTIONS],
            'options.*.bien' => ['nullable', 'uuid'],
            'options.*.description' => ['nullable', 'string', 'max:2000'],
            'options.*.prixUnitaire' => ['required', 'integer', 'min:1', 'max:100000000'],
            'options.*.quantite' => ['required', 'integer', 'min:1', 'max:366'],
            'options.*.coutPartenaire' => ['nullable', ...$money],
            'options.*.fraisGsf' => ['required', ...$money],
            'options.*.marque' => ['nullable', Rule::in(VehicleBrands::ALL)],
            'options.*.serie' => ['nullable', 'string', 'max:120'],
            'options.*.lieu' => ['nullable', 'uuid'],
            'options.*.adresse' => ['nullable', 'string', 'max:255'],
            'options.*.carte' => ['nullable', 'url:http,https', 'max:500'],
            'options.*.photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'options.*.photos.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'service.required' => 'Choisissez la prestation concernée.',
            'acompte.min' => "L'acompte va de 0 à 100 %.",
            'acompte.max' => "L'acompte va de 0 à 100 %.",
            'valableJusquau.required' => "Indiquez jusqu'à quand la proposition est valable.",
            'valableJusquau.after' => 'La date de validité doit être dans le futur.',
            'lignes.required' => 'Ajoutez au moins une ligne au devis.',
            'lignes.prohibited' => 'Cette prestation se propose avec des options au choix, pas un devis.',
            'lignes.*.libelle.required' => 'Chaque ligne du devis a un libellé.',
            'lignes.*.montant.required' => 'Chaque ligne du devis a un montant.',
            'fraisGsf.required' => 'Indiquez les frais de service GSF (0 si aucun).',
            'options.required' => 'Ajoutez au moins une option.',
            'options.max' => 'Pas plus de '.self::MAX_OPTIONS.' options à la fois.',
            'options.prohibited' => 'Cette prestation se propose avec un devis détaillé.',
            'options.*.prixUnitaire.required' => 'Indiquez le tarif.',
            'options.*.prixUnitaire.min' => 'Le tarif doit être supérieur à 0.',
            'options.*.quantite.required' => 'Indiquez la quantité.',
            'options.*.fraisGsf.required' => 'Indiquez les frais de service GSF (0 si aucun).',
            'options.*.marque.in' => 'Choisissez une marque de la liste.',
            'options.*.carte.url' => 'Le lien de localisation doit être une adresse web (ex. lien Google Maps).',
            'options.*.photos.max' => 'Pas plus de '.self::MAX_PHOTOS.' photos par option.',
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $item = $this->item();
            if ($item === null) {
                $validator->errors()->add('service', "Cette prestation n'appartient pas à la demande.");

                return;
            }
            if (! $item->awaitsProposal()) {
                $validator->errors()->add('service', $item->needsProposal()
                    ? 'Le client a déjà accepté une proposition pour cette prestation.'
                    : 'Cette prestation a déjà un prix : elle ne passe pas par une proposition.');

                return;
            }

            if ($item->needsDetailedQuote()) {
                if (collect($this->input('lignes'))->sum('montant') <= 0) {
                    $validator->errors()->add('lignes', 'Le total du devis doit être supérieur à 0.');
                }

                return;
            }

            $wishes = ClientWishes::of($item);
            $unit = $item->service->unit?->label();
            $vehicle = $item->service->unit === PricingUnit::Day;
            $photos = collect($this->input('options'))->pluck('photos')->flatten()->filter();
            $ownPhotos = Attachment::query()
                ->whereIn('id', $photos)
                ->where('uploaded_by_id', $this->user()->id)
                ->where('kind', 'photo')
                ->whereNull('owner_id')
                ->pluck('id');

            if ($photos->duplicates()->isNotEmpty()) {
                $validator->errors()->add('options', 'Une même photo ne peut servir qu\'à une option.');
            }

            foreach ($this->input('options') as $index => $option) {
                foreach ($wishes->priceIssues((int) $option['prixUnitaire'], $unit) as $issue) {
                    $validator->errors()->add("options.{$index}.prixUnitaire", $issue);
                }
                if (collect($option['photos'] ?? [])->diff($ownPhotos)->isNotEmpty()) {
                    $validator->errors()->add("options.{$index}.photos", 'Une photo est introuvable : renvoyez-la.');
                }

                if (blank($option['bien'] ?? null)) {
                    // Véhicule hors partenaire : marque et série ; résidence : lieu et localisation ; autre bien : une description
                    if ($vehicle) {
                        if (blank($option['marque'] ?? null)) {
                            $validator->errors()->add("options.{$index}.marque", 'Choisissez la marque du véhicule.');
                        }
                        if (blank($option['serie'] ?? null)) {
                            $validator->errors()->add("options.{$index}.serie", 'Indiquez la série du véhicule (ex. RAV4, Tucson).');
                        }

                        continue;
                    }
                    if (blank($option['description'] ?? null)) {
                        $validator->errors()->add("options.{$index}.description", 'Choisissez un bien du partenaire ou décrivez ce que vous proposez.');
                    }
                    if ($item->service->unit === PricingUnit::Night) {
                        $zone = filled($option['lieu'] ?? null) ? Zone::query()->find($option['lieu']) : null;
                        if ($zone === null) {
                            $validator->errors()->add("options.{$index}.lieu", 'Indiquez la ville et la commune de la résidence.');
                        } elseif (($issues = $wishes->zoneIssues($zone)) !== []) {
                            $validator->errors()->add("options.{$index}.lieu", 'Ne correspond pas aux choix du client : '.implode(', ', $issues).'.');
                        }
                        if (blank($option['adresse'] ?? null)) {
                            $validator->errors()->add("options.{$index}.adresse", 'Indiquez la localisation : quartier, rue ou repère.');
                        }
                    }

                    continue;
                }

                $asset = $this->asset($option['bien']);
                if ($asset === null) {
                    $validator->errors()->add("options.{$index}.bien", 'Ce bien ne fait pas partie des biens actifs des partenaires.');
                } elseif (($issues = $wishes->assetIssues($asset)) !== []) {
                    $validator->errors()->add("options.{$index}.bien", 'Ne correspond pas aux choix du client : '.implode(', ', $issues).'.');
                }
            }
        }];
    }

    public function serviceRequest(): ?ServiceRequest
    {
        return $this->serviceRequest ??= ServiceRequest::query()->find($this->route('demande'));
    }

    public function item(): ?ServiceRequestItem
    {
        $id = $this->input('service');
        if ($this->item === null && is_string($id) && Str::isUuid($id) && $this->serviceRequest() !== null) {
            $this->item = $this->serviceRequest()->items()->with(['service', 'selectedOptions'])->whereKey($id)->first();
        }

        return $this->item;
    }

    /**
     * Bien actif d'un partenaire : une résidence pour un prix à la nuit, un véhicule pour un prix au jour.
     */
    public function asset(?string $id): PartnerProperty|PartnerVehicle|null
    {
        if ($id === null || ! Str::isUuid($id) || $this->item() === null) {
            return null;
        }

        return match ($this->item()->service->unit) {
            PricingUnit::Day => PartnerVehicle::query()->whereKey($id)->where('active', true)->first(),
            PricingUnit::Night => PartnerProperty::query()->with('zone')->whereKey($id)->where('active', true)->first(),
            default => null,
        };
    }
}
