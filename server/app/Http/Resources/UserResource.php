<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le compte connecté, tel que l'app mobile le reçoit (clés en français, comme dans l'app).
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->clientProfile;

        return [
            'id' => $this->id,
            'prenom' => $this->first_name,
            'nom' => $this->last_name,
            'telephone' => $this->phone,
            'email' => $this->email,
            'langue' => $this->locale,
            'role' => match ($this->role()) {
                Role::Agent => 'agent',
                Role::Coordinator => 'coordinateur',
                default => 'client',
            },
            'profil' => $profile === null ? null : [
                'pays_residence' => $profile->country_of_residence,
                'ville' => $profile->city,
                'devise' => $profile->display_currency,
                'whatsapp' => $profile->whatsapp,
            ],
        ];
    }
}
