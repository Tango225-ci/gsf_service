<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BeneficiaryRequest;
use App\Http\Resources\BeneficiaryResource;
use App\Models\Beneficiary;
use App\Models\ClientProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Les proches du client sur place (« /moi/proches »). Réservé aux clients.
 */
class BeneficiaryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return BeneficiaryResource::collection(
            $this->profile($request)->beneficiaries()->orderBy('full_name')->get()
        );
    }

    public function store(BeneficiaryRequest $request): BeneficiaryResource
    {
        return new BeneficiaryResource(
            $this->profile($request)->beneficiaries()->create($request->attributesForModel())
        );
    }

    public function update(BeneficiaryRequest $request, string $proche): BeneficiaryResource
    {
        $beneficiary = $this->find($request, $proche);
        $beneficiary->update($request->attributesForModel());

        return new BeneficiaryResource($beneficiary);
    }

    public function destroy(Request $request, string $proche): Response
    {
        $this->find($request, $proche)->delete();

        return response()->noContent();
    }

    private function profile(Request $request): ClientProfile
    {
        $profile = $request->user()->clientProfile;
        abort_if($profile === null, 403, 'Réservé aux clients.');

        return $profile;
    }

    /**
     * Un proche du client connecté uniquement : celui d'un autre client donne « introuvable ».
     */
    private function find(Request $request, string $id): Beneficiary
    {
        return $this->profile($request)->beneficiaries()->findOrFail($id);
    }
}
