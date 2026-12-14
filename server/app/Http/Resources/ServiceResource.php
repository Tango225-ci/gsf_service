<?php

namespace App\Http\Resources;

use App\Enums\PricingMode;
use App\Models\OfficialFee;
use App\Models\PriceRule;
use App\Models\Service;
use App\Models\ServiceField;
use App\Models\ServiceOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Un service du catalogue, tel que l'app client l'affiche (fiche service et formulaire de demande).
 * Jamais de coût interne ni de marge : seulement les prix client.
 *
 * @mixin Service
 */
class ServiceResource extends JsonResource
{
    /** Types de champ du serveur → types de champ de l'app. */
    private const FIELD_TYPES = [
        'text' => 'texte',
        'number' => 'nombre',
        'date' => 'date',
        'date_range' => 'periode',
        'select' => 'choix',
        'multi_select' => 'choixMultiple',
        'file' => 'fichier',
        'flight' => 'vol',
        'zone' => 'zone',
        'asset' => 'terrain',
        'people' => 'personnes',
    ];

    /** Modes de tarification du serveur → modes de l'app. */
    private const MODES = [
        'fixed' => 'fixe',
        'per_unit' => 'unite',
        'from' => 'des',
        'quote' => 'devis',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'nom' => $this->name,
            'categorie' => $this->category->slug,
            'mode' => self::MODES[$this->pricing_mode->value],
            'unite' => $this->unit?->label(),
            'des' => $this->pricing_mode === PricingMode::Quote ? null : $this->display_price,
            'fraisGsf' => $this->fixed_service_fee,
            'acompte' => $this->pricing_mode->isPaidInFullAtOrder() ? null : ($this->deposit_percent ?? 30),
            'description' => $this->description,
            'inclus' => $this->included === null ? null : array_values(array_filter(array_map(
                fn (string $item): string => Str::ucfirst(trim($item)),
                explode(',', $this->included),
            ))),
            'bienRequis' => $this->requires_asset,
            'procurationRequise' => $this->requires_mandate,
            'formules' => $this->whenLoaded('priceRules', fn () => $this->priceRules->isEmpty() ? null : $this->priceRules->map(fn (PriceRule $rule): array => [
                'id' => $rule->id,
                'libelle' => $rule->label,
                'capacite' => $rule->capacity,
                'prix' => $rule->client_price,
            ])->values()),
            'options' => $this->whenLoaded('options', fn () => $this->options->isEmpty() ? null : $this->options->map(fn (ServiceOption $option): array => [
                'id' => $option->id,
                'libelle' => $option->label,
                'type' => match ($option->kind) {
                    'switch_to_quote' => 'devis',
                    'checkbox' => 'case',
                    default => 'supplement',
                },
                'montant' => $option->kind === 'switch_to_quote' ? null : $option->amount,
            ])->values()),
            'fraisOfficiels' => $this->whenLoaded('officialFees', fn () => $this->officialFees->isEmpty() ? null : $this->officialFees->map(fn (OfficialFee $fee): array => [
                'libelle' => $fee->label,
                'montant' => $fee->amount,
            ])->values()),
            'champs' => $this->whenLoaded('fields', fn () => $this->fields->map(fn (ServiceField $field): array => [
                'cle' => $field->key,
                'libelle' => $field->label,
                'aide' => $field->help_text,
                'type' => self::FIELD_TYPES[$field->type] ?? 'texte',
                'requis' => $field->required,
                'options' => $field->options,
            ])->values()),
        ];
    }
}
