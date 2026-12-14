<?php

namespace App\Http\Requests\Api;

use App\Enums\PricingMode;
use App\Models\ClientAsset;
use App\Models\PriceRule;
use App\Models\Service;
use App\Models\ServiceField;
use App\Models\ServiceOption;
use App\Models\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * Nouvelle demande du client : un ou plusieurs services, chacun avec les réponses à son formulaire
 * (champs du catalogue), sa formule et ses options. Les pièces jointes viendront à la tâche 3.5.
 */
class StoreServiceRequestRequest extends FormRequest
{
    /**
     * Services validés, prêts à être enregistrés.
     *
     * @var list<array{service: Service, price_rule: ?PriceRule, options: Collection<int, ServiceOption>, answers: array<string, mixed>, asset: ?ClientAsset, start_date: ?string, end_date: ?string, quantity: int}>
     */
    private array $prepared = [];

    /**
     * Seuls les clients envoient des demandes.
     */
    public function authorize(): bool
    {
        return $this->user()?->clientProfile !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'services' => ['required', 'array', 'min:1', 'max:6'],
            'services.*.service' => ['required', 'string', 'distinct'],
            'services.*.reponses' => ['nullable', 'array'],
            'services.*.formule' => ['nullable', 'string'],
            'services.*.options' => ['nullable', 'array'],
            'services.*.options.*' => ['string'],
            'proche' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'services.required' => 'Choisissez au moins un service.',
            'services.*.service.distinct' => 'Un même service ne peut pas figurer deux fois dans la demande.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $profile = $this->user()->clientProfile;

            if ($this->filled('proche') && ! $profile->beneficiaries()->whereKey($this->input('proche'))->exists()) {
                $validator->errors()->add('proche', 'Ce proche est introuvable.');
            }

            foreach ($this->input('services') as $index => $input) {
                $this->prepareService($validator, $index, $input);
            }
        }];
    }

    /**
     * @return list<array{service: Service, price_rule: ?PriceRule, options: Collection<int, ServiceOption>, answers: array<string, mixed>, asset: ?ClientAsset, start_date: ?string, end_date: ?string, quantity: int}>
     */
    public function prepared(): array
    {
        return $this->prepared;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function prepareService(Validator $validator, int $index, array $input): void
    {
        $prefix = "services.{$index}";
        $service = Service::query()
            ->where('slug', $input['service'])
            ->where('published', true)
            ->with(['category', 'fields', 'officialFees', 'options', 'priceRules' => fn (HasMany $rules) => $rules->where('active', true)])
            ->first();

        if ($service === null) {
            $validator->errors()->add("{$prefix}.service", "Ce service n'est plus proposé.");

            return;
        }

        $answers = is_array($input['reponses'] ?? null) ? $input['reponses'] : [];
        $clean = [];
        $asset = null;
        $start = null;
        $end = null;
        $quantity = 1;

        foreach ($service->fields as $field) {
            $value = $answers[$field->key] ?? null;
            $key = "{$prefix}.reponses.{$field->key}";
            $empty = $value === null || $value === '' || $value === [];

            // Les documents seront envoyés à part (tâche 3.5)
            if ($field->type === 'file') {
                continue;
            }
            if ($empty) {
                if ($field->required) {
                    $validator->errors()->add($key, "{$service->name} : « {$field->label} » est à remplir.");
                }

                continue;
            }

            $error = $this->fieldError($field, $value);
            if ($error !== null) {
                $validator->errors()->add($key, "{$service->name} : {$error}");

                continue;
            }

            if ($field->type === 'asset') {
                $asset = $this->user()->clientProfile->assets()->whereKey($value)->first();
                if ($asset === null) {
                    $validator->errors()->add($key, "{$service->name} : ce terrain est introuvable dans « Mes biens ».");
                }

                continue;
            }
            if ($field->type === 'date_range') {
                [$start, $end] = [$value['debut'], $value['fin']];
            }
            if ($field->type === 'date' && $start === null) {
                $start = substr((string) $value, 0, 10);
            }
            if ($field->type === 'number' && $quantity === 1 && $service->pricing_mode === PricingMode::PerUnit) {
                $quantity = (int) $value;
            }

            $clean[$field->key] = $value;
        }

        if ($service->pricing_mode === PricingMode::From && $start !== null && $end !== null) {
            $days = (int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end));
            $quantity = max(1, $service->unit?->value === 'day' ? $days + 1 : $days);
        }

        $priceRule = null;
        if (filled($input['formule'] ?? null)) {
            $priceRule = $service->priceRules->firstWhere('id', $input['formule']);
            if ($priceRule === null) {
                $validator->errors()->add("{$prefix}.formule", "{$service->name} : cette formule n'existe plus.");
            }
        } elseif ($service->priceRules->isNotEmpty() && ! $service->pricing_mode->needsProposal()) {
            $validator->errors()->add("{$prefix}.formule", "{$service->name} : choisissez une formule.");
        }

        $optionIds = $input['options'] ?? [];
        $options = $service->options->whereIn('id', $optionIds)->values();
        if ($options->count() !== count($optionIds)) {
            $validator->errors()->add("{$prefix}.options", "{$service->name} : une option n'existe plus.");
        }

        $this->prepared[] = [
            'service' => $service,
            'price_rule' => $priceRule,
            'options' => $options,
            'answers' => $clean,
            'asset' => $asset,
            'start_date' => $start,
            'end_date' => $end,
            'quantity' => $quantity,
        ];
    }

    /**
     * Contrôle d'une réponse selon le type du champ. Renvoie le message d'erreur, ou null.
     */
    private function fieldError(ServiceField $field, mixed $value): ?string
    {
        $label = "« {$field->label} »";
        $options = $field->options ?? [];

        return match ($field->type) {
            'text', 'flight' => is_string($value) && mb_strlen($value) <= 2000 ? null : "{$label} est trop long.",
            'number' => is_numeric($value) && (int) $value >= 1 && (int) $value <= 1000 ? null : "{$label} : indiquez un nombre.",
            'date' => $this->isFutureDate($value) ? null : "{$label} : indiquez une date à venir.",
            'date_range' => $this->rangeError($label, $value),
            'select' => in_array($value, $options, true) ? null : "{$label} : choisissez une des propositions.",
            'multi_select' => is_array($value) && array_diff($value, $options) === [] ? null : "{$label} : choisissez parmi les propositions.",
            'zone' => is_string($value) && Str::isUuid($value) && Zone::query()->whereKey($value)->exists() ? null : "{$label} : choisissez une commune.",
            'asset' => is_string($value) ? null : "{$label} : choisissez un terrain.",
            'people' => $this->peopleError($label, $value),
            default => null,
        };
    }

    /**
     * Nombre de personnes : au moins un adulte, enfants facultatifs.
     */
    private function peopleError(string $label, mixed $value): ?string
    {
        $adults = is_array($value) ? ($value['adultes'] ?? null) : null;
        $children = is_array($value) ? ($value['enfants'] ?? 0) : null;

        if (! is_int($adults) || $adults < 1 || $adults > 50) {
            return "{$label} : indiquez au moins un adulte.";
        }

        return is_int($children) && $children >= 0 && $children <= 50 ? null : "{$label} : nombre d'enfants incorrect.";
    }

    private function rangeError(string $label, mixed $value): ?string
    {
        if (! is_array($value) || ! $this->isFutureDate($value['debut'] ?? null) || ! $this->isFutureDate($value['fin'] ?? null)) {
            return "{$label} : indiquez les dates de début et de fin, à venir.";
        }

        return $value['fin'] < $value['debut'] ? "{$label} : la date de fin est avant la date de début." : null;
    }

    private function isFutureDate(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return false;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay()->gte(CarbonImmutable::today());
        } catch (Throwable) {
            return false;
        }
    }
}
