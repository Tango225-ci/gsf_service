<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;

/**
 * Catalogue de l'app client : catégories, services publiés avec leurs tarifs et leurs formulaires,
 * et zones (pour les champs « commune »). Le catalogue est petit : il est envoyé en une fois.
 */
class CatalogController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = ServiceCategory::query()
            ->orderBy('sort_order')
            ->with(['services' => fn (HasMany $query) => $query
                ->where('published', true)
                ->with([
                    'category',
                    'fields',
                    'officialFees',
                    'options',
                    'priceRules' => fn (HasMany $rules) => $rules->where('active', true)->orderBy('client_price'),
                ]),
            ])
            ->get()
            ->filter(fn (ServiceCategory $category): bool => $category->services->isNotEmpty());

        return response()->json([
            'categories' => $categories->map(fn (ServiceCategory $category): array => [
                'slug' => $category->slug,
                'nom' => $category->name,
                'services' => ServiceResource::collection($category->services)->resolve(),
            ])->values(),
            // Villes (ville = null) et leurs communes (ville = id de la ville), pour le choix « Ville » puis « Commune »
            'zones' => Zone::query()
                ->orderBy('name')
                ->get(['id', 'name', 'parent_id'])
                ->map(fn (Zone $zone): array => ['id' => $zone->id, 'nom' => $zone->name, 'ville' => $zone->parent_id]),
        ]);
    }

    public function show(string $slug): ServiceResource
    {
        $service = Service::query()
            ->where('slug', $slug)
            ->where('published', true)
            ->with([
                'category',
                'fields',
                'officialFees',
                'options',
                'priceRules' => fn (HasMany $rules) => $rules->where('active', true)->orderBy('client_price'),
            ])
            ->firstOrFail();

        return new ServiceResource($service);
    }
}
