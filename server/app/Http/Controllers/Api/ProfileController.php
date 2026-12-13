<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Le compte connecté (« /moi ») : consultation, modification et suppression.
 */
class ProfileController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();

        $user->fill(array_filter([
            'first_name' => $request->has('prenom') ? trim($request->string('prenom')->toString()) : null,
            'last_name' => $request->has('nom') ? trim($request->string('nom')->toString()) : null,
            'locale' => $request->input('langue'),
        ], fn (?string $value): bool => $value !== null))->save();

        if ($user->clientProfile !== null) {
            $fields = [
                'pays_residence' => 'country_of_residence',
                'ville' => 'city',
                'devise' => 'display_currency',
                'whatsapp' => 'whatsapp',
            ];
            $changes = [];
            foreach ($fields as $input => $column) {
                if ($request->has($input)) {
                    $changes[$column] = $request->input($input);
                }
            }
            $user->clientProfile->update($changes);
        }

        return new UserResource($user->refresh());
    }

    /**
     * Suppression du compte depuis l'app (exigence des stores). Réservée aux clients :
     * les comptes du personnel sont gérés par l'admin.
     */
    public function destroy(Request $request): Response
    {
        $user = $request->user();

        abort_if($user->clientProfile === null, 403, "Votre compte est géré par GSF Service. Demandez sa suppression à l'administrateur.");

        $user->deleteAndAnonymize();

        return response()->noContent();
    }
}
