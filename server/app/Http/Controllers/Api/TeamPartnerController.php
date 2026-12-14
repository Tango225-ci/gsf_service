<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\PartnerProperty;
use App\Models\PartnerVehicle;
use App\Models\ServiceRequestItem;
use App\Support\ClientWishes;
use App\Support\VehicleBrands;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Résidences et véhicules actifs des partenaires (« /equipe/partenaires »), pour que l'agent les propose.
 * Avec le prix partenaire : réservé à l'équipe, jamais envoyé au client. Avec « ?service= », chaque bien
 * indique ce qui l'écarte des choix du client pour cette prestation.
 */
class TeamPartnerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole([Role::Agent->value, Role::Coordinator->value]), 403, "Réservé à l'équipe GSF.");

        $request->validate(['service' => ['nullable', 'uuid']]);
        // Avec « ?service= » : pour chaque bien, ce qui l'écarte des choix du client (vide s'il convient)
        $wishes = $request->filled('service') ? ClientWishes::of(ServiceRequestItem::query()->findOrFail($request->string('service')->toString())) : null;

        $properties = PartnerProperty::query()->with(['partner', 'zone'])->where('active', true)->orderBy('name')->get();
        $vehicles = PartnerVehicle::query()->with('partner')->where('active', true)->orderBy('model')->get();

        return response()->json([
            'residences' => $properties->map(fn (PartnerProperty $property): array => [
                'id' => $property->id,
                'nom' => $property->name,
                'partenaire' => $property->partner->name,
                'lieu' => $property->zone?->name,
                'zone' => $property->zone_id,
                'adresse' => $property->address,
                'chambres' => $property->bedrooms,
                'capacite' => $property->capacity,
                'equipements' => $property->amenities ?? [],
                'prixClient' => $property->client_price_per_night,
                'prixPartenaire' => $property->partner_price_per_night,
                'ecarts' => $wishes?->assetIssues($property) ?? [],
            ])->values(),
            // Marques proposées quand le véhicule ne vient pas d'un partenaire
            'marques' => VehicleBrands::ALL,
            'vehicules' => $vehicles->map(fn (PartnerVehicle $vehicle): array => [
                'id' => $vehicle->id,
                'nom' => $vehicle->model,
                'partenaire' => $vehicle->partner->name,
                'categorie' => $vehicle->category,
                'places' => $vehicle->seats,
                'chauffeur' => (bool) $vehicle->driver_available,
                'prixClient' => $vehicle->client_price_per_day,
                'prixPartenaire' => $vehicle->partner_price_per_day,
                'prixChauffeur' => $vehicle->driver_price_per_day,
                'ecarts' => $wishes?->assetIssues($vehicle) ?? [],
            ])->values(),
        ]);
    }
}
