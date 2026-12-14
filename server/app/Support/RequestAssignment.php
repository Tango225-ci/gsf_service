<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\ServiceRequestStatus;
use App\Enums\UserStatus;
use App\Models\Employee;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affectation d'une demande à un agent, la même pour l'app du coordinateur et le back-office :
 * un seul agent par demande, l'affectation précédente est close, le client voit qui suit sa demande.
 */
class RequestAssignment
{
    /** Statuts d'une demande terminée : plus d'affectation possible. */
    public const FINISHED = [
        ServiceRequestStatus::Completed,
        ServiceRequestStatus::Closed,
        ServiceRequestStatus::Cancelled,
        ServiceRequestStatus::Refunded,
    ];

    /**
     * Agents actifs, avec leur nombre de dossiers en cours (open_requests_count). Pour une demande, ceux qui ont
     * les compétences de tous ses services sont suggérés (suggested), puis les moins chargés d'abord.
     *
     * @return Collection<int, Employee>
     */
    public function agents(?ServiceRequest $serviceRequest = null): Collection
    {
        $agents = Employee::query()
            ->with(['user', 'skills', 'zones'])
            ->where('active', true)
            ->whereHas('user', fn ($user) => $user->role(Role::Agent->value)->where('status', UserStatus::Active))
            ->withCount(['assignedRequests as open_requests_count' => fn ($query) => $query->whereNotIn('status', self::FINISHED)])
            ->get();

        $categories = $serviceRequest === null
            ? collect()
            : $serviceRequest->loadMissing('items.service')->items->pluck('service.service_category_id')->unique();

        $agents->each(fn (Employee $agent) => $agent->setAttribute(
            'suggested',
            $categories->isNotEmpty() && $categories->diff($agent->skills->pluck('id'))->isEmpty(),
        ));

        return $agents->sortBy([
            fn (Employee $a, Employee $b): int => (int) $b->suggested <=> (int) $a->suggested,
            fn (Employee $a, Employee $b): int => $a->open_requests_count <=> $b->open_requests_count,
        ])->values();
    }

    public function isAssignable(Employee $agent): bool
    {
        return $this->agents()->contains('id', $agent->id);
    }

    /**
     * @throws ValidationException Agent inactif, déjà sur la demande, ou demande terminée.
     */
    public function assign(ServiceRequest $serviceRequest, Employee $agent, User $by, ?string $note = null): void
    {
        if (! $this->isAssignable($agent)) {
            throw ValidationException::withMessages(['agent' => 'Choisissez un agent actif de l\'équipe.']);
        }
        if ($serviceRequest->assigned_agent_id === $agent->id) {
            throw ValidationException::withMessages(['agent' => "{$agent->user->fullName()} suit déjà cette demande."]);
        }
        if (in_array($serviceRequest->status, self::FINISHED, true)) {
            throw ValidationException::withMessages(['agent' => 'Cette demande est terminée.']);
        }

        DB::transaction(function () use ($serviceRequest, $agent, $by, $note): void {
            $reassignment = $serviceRequest->assigned_agent_id !== null;

            $serviceRequest->assignments()->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'Réaffectée']);
            $serviceRequest->assignments()->create([
                'agent_id' => $agent->id,
                'assigned_by_id' => $by->employee?->id,
                'note' => blank($note) ? null : $note,
                'assigned_at' => now(),
            ]);

            $serviceRequest->update([
                'assigned_agent_id' => $agent->id,
                'status' => $serviceRequest->status === ServiceRequestStatus::Submitted ? ServiceRequestStatus::Assigned : $serviceRequest->status,
            ]);

            $serviceRequest->timeline()->create([
                'type' => 'assignment',
                'comment' => ($reassignment ? 'Nouvel agent : ' : 'Prise en charge par ').$agent->user->fullName(),
                'visible_to_client' => true,
                'author_id' => $by->id,
                'occurred_at' => now(),
            ]);
        });
    }
}
