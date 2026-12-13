<?php

namespace App\Http\Resources;

use App\Models\Beneficiary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un proche du client sur place.
 *
 * @mixin Beneficiary
 */
class BeneficiaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom_complet' => $this->full_name,
            'telephone' => $this->phone,
            'relation' => $this->relation,
            'ville' => $this->city,
        ];
    }
}
