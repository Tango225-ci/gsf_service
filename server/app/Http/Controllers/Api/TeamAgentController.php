<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\TeamAgentResource;
use App\Models\ServiceRequest;
use App\Support\RequestAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Les agents de l'équipe, pour le coordinateur (« /equipe/agents »).
 * Avec « ?demande= », les agents compétents pour tous les services de la demande sont suggérés,
 * les moins chargés d'abord (App\Support\RequestAssignment, comme dans le back-office).
 */
class TeamAgentController extends Controller
{
    public function index(Request $request, RequestAssignment $assignment): AnonymousResourceCollection
    {
        abort_unless($request->user()->hasRole(Role::Coordinator->value), 403, 'Réservé au coordinateur.');

        $request->validate(['demande' => ['nullable', 'uuid']]);

        $serviceRequest = $request->filled('demande')
            ? ServiceRequest::query()->findOrFail($request->string('demande')->toString())
            : null;

        return TeamAgentResource::collection($assignment->agents($serviceRequest));
    }
}
