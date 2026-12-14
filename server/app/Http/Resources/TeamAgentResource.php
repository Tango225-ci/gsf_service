<?php

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\ServiceCategory;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un agent de l'équipe, pour le coordinateur : compétences, zones et charge (demandes en cours).
 * « suggere » est calculé par le contrôleur quand on affecte une demande précise.
 *
 * @mixin Employee
 */
class TeamAgentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->user->fullName(),
            'poste' => $this->job_title,
            'competences' => $this->skills->map(fn (ServiceCategory $category): array => ['slug' => $category->slug, 'nom' => $category->name])->values(),
            'zones' => $this->zones->map(fn (Zone $zone): string => $zone->name)->values(),
            'dossiers' => (int) $this->open_requests_count,
            'suggere' => (bool) ($this->suggested ?? false),
        ];
    }
}
