<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AssignRequestRequest;
use App\Http\Resources\TeamRequestResource;
use App\Models\Employee;
use App\Models\ServiceRequest;
use App\Support\RequestAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Demandes vues par l'équipe GSF (« /equipe/demandes ») : le coordinateur voit toutes les demandes
 * en cours et les affecte ; l'agent ne voit que celles qui lui sont affectées.
 */
class TeamRequestController extends Controller
{
    /** Relations nécessaires à TeamRequestResource. */
    public const WITH = [
        'items.service.category',
        'items.service.fields',
        'items.priceRule',
        'items.selectedOptions',
        'items.asset',
        'assignedAgent.user',
        'clientProfile.user',
        'beneficiary',
        'assignments.assignedBy.user',
        'items.proposals.lines',
        'items.proposals.property.zone',
        'items.proposals.zone',
        'items.proposals.vehicle',
        'items.proposals.photos',
    ];

    /**
     * Demandes en cours, les plus urgentes en haut : échéance la plus proche, puis la plus ancienne.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $requests = $this->visibleTo($request)
            ->with(self::WITH)
            ->whereNotIn('status', RequestAssignment::FINISHED)
            ->orderByRaw('due_at asc nulls last')
            ->orderBy('submitted_at')
            ->get();

        return TeamRequestResource::collection($requests);
    }

    public function show(Request $request, string $demande): TeamRequestResource
    {
        return new TeamRequestResource(
            $this->visibleTo($request)->with([...self::WITH, 'timeline'])->findOrFail($demande)
        );
    }

    /**
     * Affectation ou réaffectation par le coordinateur : un seul agent par demande.
     * L'affectation précédente est close, le client voit qui prend sa demande en charge.
     */
    public function assign(AssignRequestRequest $request, RequestAssignment $assignment, string $demande): TeamRequestResource
    {
        $serviceRequest = ServiceRequest::query()->findOrFail($demande);
        $agent = Employee::query()->with('user')->findOrFail($request->validated('agent'));

        $assignment->assign($serviceRequest, $agent, $request->user(), $request->validated('note'));

        return new TeamRequestResource($serviceRequest->fresh()->load([...self::WITH, 'timeline']));
    }

    /**
     * Le coordinateur voit toutes les demandes, l'agent seulement les siennes ; les autres rôles rien.
     *
     * @return Builder<ServiceRequest>
     */
    private function visibleTo(Request $request): Builder
    {
        $user = $request->user();
        $query = ServiceRequest::query();

        if ($user->hasRole(Role::Coordinator->value)) {
            return $query;
        }

        abort_unless($user->hasRole(Role::Agent->value) && $user->employee !== null, 403, "Réservé à l'équipe GSF.");

        return $query->where('assigned_agent_id', $user->employee->id);
    }
}
