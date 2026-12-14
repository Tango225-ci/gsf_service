<?php

namespace App\Support;

use App\Models\PartnerProperty;
use App\Models\PartnerVehicle;
use App\Models\ServiceRequestItem;
use App\Models\Zone;
use Illuminate\Support\Str;

/**
 * Ce que le client a demandé pour une résidence ou un véhicule, et que les propositions de l'agent
 * doivent respecter : jamais sous le budget choisi, et des biens conformes à ses choix
 * (chambres, occupants, équipements, lieu ; chauffeur, type de véhicule).
 */
class ClientWishes
{
    /**
     * @param  list<string>  $amenities
     */
    private function __construct(
        public readonly ?int $minUnitPrice,
        public readonly ?int $maxUnitPrice,
        public readonly ?int $bedrooms,
        public readonly ?int $people,
        public readonly array $amenities,
        public readonly ?Zone $zone,
        public readonly bool $driver,
        public readonly ?string $category,
    ) {}

    public static function of(ServiceRequestItem $item): self
    {
        $answers = $item->answers ?? [];
        [$min, $max] = self::budget($answers['budget'] ?? null);
        $occupants = $answers['occupants'] ?? null;
        $zoneId = $answers['lieu'] ?? null;

        return new self(
            minUnitPrice: $min,
            maxUnitPrice: $max,
            bedrooms: is_string($answers['chambres'] ?? null) && preg_match('/\d+/', $answers['chambres'], $m) ? (int) $m[0] : null,
            people: is_array($occupants) ? (int) ($occupants['adultes'] ?? 0) + (int) ($occupants['enfants'] ?? 0) : null,
            amenities: array_values(array_filter((array) ($answers['equipements'] ?? []), 'is_string')),
            zone: is_string($zoneId) && Str::isUuid($zoneId) ? Zone::query()->find($zoneId) : null,
            driver: ($answers['chauffeur'] ?? null) === 'Oui',
            category: is_string($answers['categorie'] ?? null) ? $answers['categorie'] : null,
        );
    }

    /**
     * Tranche de budget : « 50 000 à 75 000 F » → [50000, 75000] ; « Plus de 100 000 F » → [100000, null].
     *
     * @return array{0: ?int, 1: ?int}
     */
    private static function budget(mixed $answer): array
    {
        if (! is_string($answer) || ! preg_match_all('/\d[\d\s\x{202F}\x{00A0}]*\d|\d/u', $answer, $matches)) {
            return [null, null];
        }
        $amounts = array_map(fn (string $amount): int => (int) preg_replace('/\D/', '', $amount), $matches[0]);

        return [$amounts[0], $amounts[1] ?? null];
    }

    /**
     * Raisons pour lesquelles un prix ne convient pas au client (vide s'il convient).
     *
     * @return list<string>
     */
    public function priceIssues(int $unitPrice, ?string $unit): array
    {
        if ($this->minUnitPrice !== null && $unitPrice < $this->minUnitPrice) {
            return ['Le client a choisi un budget à partir de '.number_format($this->minUnitPrice, 0, ',', ' ').' F'.($unit ? " par {$unit}" : '').' : ne proposez pas moins.'];
        }

        return [];
    }

    /**
     * Raisons pour lesquelles un bien du partenaire ne correspond pas aux choix du client (vide s'il convient).
     *
     * @return list<string>
     */
    public function assetIssues(PartnerProperty|PartnerVehicle $asset): array
    {
        $issues = [];

        if ($asset instanceof PartnerProperty) {
            if ($this->bedrooms !== null && (int) $asset->bedrooms < $this->bedrooms) {
                $issues[] = "{$this->bedrooms} chambre".($this->bedrooms > 1 ? 's' : '').' minimum';
            }
            if ($this->people !== null && $asset->capacity !== null && $asset->capacity < $this->people) {
                $issues[] = "{$this->people} occupants";
            }
            $missing = array_diff($this->amenities, (array) ($asset->amenities ?? []));
            if ($missing !== []) {
                $issues[] = 'sans '.mb_strtolower(implode(', ', $missing));
            }
            array_push($issues, ...$this->zoneIssues($asset->zone));
        } else {
            if ($this->driver && ! $asset->driver_available) {
                $issues[] = 'sans chauffeur';
            }
            if ($this->category !== null && $asset->category !== null && $asset->category !== $this->category) {
                $issues[] = "pas un {$this->category}";
            }
        }

        return $issues;
    }

    /**
     * Le lieu d'une résidence doit être la commune choisie par le client, ou une commune de la ville choisie.
     *
     * @return list<string>
     */
    public function zoneIssues(?Zone $zone): array
    {
        if ($this->zone === null || $zone === null || $zone->id === $this->zone->id || $zone->parent_id === $this->zone->id) {
            return [];
        }

        return ["hors de {$this->zone->name}"];
    }

    /**
     * Les choix du client, pour l'app de l'agent.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'budgetMin' => $this->minUnitPrice,
            'budgetMax' => $this->maxUnitPrice,
            'chambres' => $this->bedrooms,
            'personnes' => $this->people,
            'equipements' => $this->amenities,
            'lieu' => $this->zone?->name,
            'chauffeur' => $this->driver,
            'categorie' => $this->category,
        ];
    }
}
