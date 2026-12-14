<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Un terrain du client (« Mes biens »). Ses documents viendront avec les pièces jointes (tâche 3.5).
 */
class ClientAssetRequest extends FormRequest
{
    /** Titres possibles d'un terrain : clé de l'app → valeur enregistrée. */
    public const TITLE_TYPES = [
        'attestation_villageoise' => 'village_certificate',
        'lettre_attribution' => 'allocation_letter',
        'acd' => 'acd',
        'titre_foncier' => 'land_title',
        'aucun' => 'none',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'libelle' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['terrain', 'construction'])],
            'zone' => ['nullable', 'string', Rule::exists('zones', 'id')],
            'localite' => ['nullable', 'string', 'max:150'],
            'lot' => ['nullable', 'string', 'max:50'],
            'ilot' => ['nullable', 'string', 'max:50'],
            'surface' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'titre' => ['required', Rule::in(array_keys(self::TITLE_TYPES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'libelle.required' => 'Donnez un nom à ce terrain (ex. « Mon terrain de Bingerville »).',
            'zone.exists' => 'Choisissez une commune de la liste.',
            'surface.integer' => 'La surface est un nombre de m².',
            'titre.required' => 'Indiquez le document du terrain.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        return [
            'label' => trim($this->string('libelle')->toString()),
            'type' => $this->input('type') === 'construction' ? 'building' : 'land',
            'zone_id' => $this->input('zone'),
            'locality' => $this->input('localite'),
            'lot_number' => $this->input('lot'),
            'block_number' => $this->input('ilot'),
            'area_m2' => $this->input('surface'),
            'title_type' => self::TITLE_TYPES[$this->input('titre')],
            'notes' => $this->input('notes'),
        ];
    }
}
