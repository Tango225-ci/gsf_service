<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lecture d'un fichier (« GET /fichiers/{id} »), toujours derrière la connexion : jamais d'adresse publique.
 * Une photo de proposition est visible de l'équipe (coordinateur, agent de la demande) et du client de la demande.
 */
class FileController extends Controller
{
    public function show(Request $request, Attachment $attachment): StreamedResponse
    {
        abort_unless($this->canSee($request->user(), $attachment), 404);
        abort_unless(Storage::exists($attachment->storage_key), 404);

        return Storage::response($attachment->storage_key, null, [
            'Content-Type' => $attachment->mime_type,
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function canSee(User $user, Attachment $attachment): bool
    {
        if ($attachment->uploaded_by_id === $user->id) {
            return true;
        }

        $owner = $attachment->owner;
        if (! $owner instanceof Proposal) {
            return false;
        }

        $serviceRequest = $owner->item->serviceRequest;

        return $user->hasRole(Role::Coordinator->value)
            || ($user->employee !== null && $serviceRequest->assigned_agent_id === $user->employee->id)
            || ($user->clientProfile !== null && $serviceRequest->client_profile_id === $user->clientProfile->id);
    }
}
