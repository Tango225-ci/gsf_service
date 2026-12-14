<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClientAssetRequest;
use App\Http\Resources\ClientAssetResource;
use App\Models\ClientAsset;
use App\Models\ClientProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * « Mes biens » (« /moi/biens ») : les terrains du client, réutilisés par ses demandes foncières.
 */
class ClientAssetController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ClientAssetResource::collection(
            $this->profile($request)->assets()->with('zone')->withCount('requestItems')->orderBy('label')->get()
        );
    }

    public function store(ClientAssetRequest $request): JsonResponse
    {
        $asset = $this->profile($request)->assets()->create($request->attributesForModel());

        return (new ClientAssetResource($asset->load('zone')->loadCount('requestItems')))->response()->setStatusCode(201);
    }

    public function update(ClientAssetRequest $request, string $bien): ClientAssetResource
    {
        $asset = $this->find($request, $bien);
        $asset->update($request->attributesForModel());

        return new ClientAssetResource($asset->load('zone')->loadCount('requestItems'));
    }

    /**
     * Un terrain visé par une demande ne se supprime pas : il garde l'historique de ses demandes.
     */
    public function destroy(Request $request, string $bien): Response
    {
        $asset = $this->find($request, $bien);
        abort_if($asset->requestItems()->exists(), 409, 'Ce terrain est lié à une demande : il ne peut pas être supprimé.');
        $asset->delete();

        return response()->noContent();
    }

    private function profile(Request $request): ClientProfile
    {
        $profile = $request->user()->clientProfile;
        abort_if($profile === null, 403, 'Réservé aux clients.');

        return $profile;
    }

    private function find(Request $request, string $id): ClientAsset
    {
        return $this->profile($request)->assets()->findOrFail($id);
    }
}
