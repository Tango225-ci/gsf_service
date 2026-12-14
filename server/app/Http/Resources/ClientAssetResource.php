<?php

namespace App\Http\Resources;

use App\Http\Requests\Api\ClientAssetRequest;
use App\Models\ClientAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un terrain du client (« Mes biens »).
 *
 * @mixin ClientAsset
 */
class ClientAssetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'libelle' => $this->label,
            'type' => $this->type === 'building' ? 'construction' : 'terrain',
            'zone' => $this->zone === null ? null : ['id' => $this->zone->id, 'nom' => $this->zone->name],
            'localite' => $this->locality,
            'lot' => $this->lot_number,
            'ilot' => $this->block_number,
            'surface' => $this->area_m2,
            'titre' => array_search($this->title_type, ClientAssetRequest::TITLE_TYPES, true) ?: 'aucun',
            'notes' => $this->notes,
            'demandes' => $this->whenCounted('requestItems'),
        ];
    }
}
