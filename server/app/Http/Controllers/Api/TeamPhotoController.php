<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Envoi d'une photo par l'équipe (« POST /equipe/photos »), avant la proposition qui l'utilisera.
 * La photo reste sans propriétaire jusqu'à ce que la proposition la rattache (voir TeamProposalController).
 */
class TeamPhotoController extends Controller
{
    /** Taille maximale d'une photo, en kilo-octets. */
    public const MAX_KB = 8192;

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::Agent->value), 403, 'Réservé aux agents.');

        $request->validate(
            ['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic', 'max:'.self::MAX_KB]],
            [
                'photo.required' => 'Choisissez une photo.',
                'photo.mimes' => 'Envoyez une photo (JPG, PNG, WEBP ou HEIC).',
                'photo.max' => 'La photo dépasse 8 Mo.',
            ],
        );

        $file = $request->file('photo');
        $key = $file->storeAs('photos/'.now()->format('Y/m'), Str::uuid7().'.'.strtolower($file->getClientOriginalExtension() ?: 'jpg'));

        $attachment = Attachment::query()->create([
            'uploaded_by_id' => $request->user()->id,
            'kind' => 'photo',
            'storage_key' => $key,
            'mime_type' => $file->getMimeType() ?? 'image/jpeg',
            'size_bytes' => $file->getSize(),
        ]);

        return response()->json(['id' => $attachment->id, 'url' => route('api.files.show', $attachment)], 201);
    }
}
