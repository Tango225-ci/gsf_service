<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Enums\ServiceRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Messagerie dans l'app : un fil par demande, entre le client et l'équipe GSF (son agent, le coordinateur).
 * Texte seulement pour l'instant ; photos, notes vocales et temps réel (Reverb) viendront avec la tâche 6.4.
 */
class MessageController extends Controller
{
    /** Longueur maximale d'un message. */
    public const MAX_LENGTH = 2000;

    /** Statuts d'une demande terminée : son fil reste lisible s'il a des messages. */
    private const FINISHED = [
        ServiceRequestStatus::Completed,
        ServiceRequestStatus::Closed,
        ServiceRequestStatus::Cancelled,
        ServiceRequestStatus::Refunded,
    ];

    /**
     * Les fils de l'utilisateur, le plus récent en haut. Client : ses demandes ; agent : celles qui lui
     * sont affectées ; coordinateur : celles qui ont des messages.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = $this->visibleTo($user);

        if ($user->hasRole(Role::Coordinator->value)) {
            $query->has('messages');
        } else {
            $query->where(fn (Builder $q) => $q->whereNotIn('status', self::FINISHED)->orWhereHas('messages'));
        }

        $threads = $query
            ->with(['lastMessage', 'assignedAgent.user', 'clientProfile.user'])
            ->withCount(['messages as unread_count' => fn (Builder $q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at')])
            ->get()
            ->sortByDesc(fn (ServiceRequest $serviceRequest) => $serviceRequest->lastMessage?->created_at ?? $serviceRequest->submitted_at ?? $serviceRequest->created_at)
            ->values();

        return response()->json($threads->map(fn (ServiceRequest $serviceRequest): array => [
            'id' => $serviceRequest->id,
            'numero' => $serviceRequest->number,
            'titre' => $serviceRequest->title,
            'avec' => $this->counterpart($user, $serviceRequest),
            'dernier' => $serviceRequest->lastMessage ? [
                'texte' => $serviceRequest->lastMessage->text,
                'deMoi' => $serviceRequest->lastMessage->sender_id === $user->id,
                'le' => $serviceRequest->lastMessage->created_at?->toIso8601String(),
            ] : null,
            'nonLus' => $user->hasRole(Role::Coordinator->value) ? 0 : (int) $serviceRequest->unread_count,
        ]));
    }

    /**
     * Le fil d'une demande. Les messages reçus sont marqués lus quand le client ou l'agent affecté l'ouvre.
     */
    public function show(Request $request, string $demande): JsonResponse
    {
        $user = $request->user();
        $serviceRequest = $this->find($user, $demande);

        if (! $user->hasRole(Role::Coordinator->value) || $this->isAssignedAgent($user, $serviceRequest)) {
            $serviceRequest->messages()->where('sender_id', '!=', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return response()->json($this->thread($user, $serviceRequest));
    }

    public function store(Request $request, string $demande): JsonResponse
    {
        $user = $request->user();
        $serviceRequest = $this->find($user, $demande);

        $validated = $request->validate(
            ['texte' => ['required', 'string', 'max:'.self::MAX_LENGTH]],
            ['texte.required' => 'Écrivez un message.', 'texte.max' => 'Message trop long : '.self::MAX_LENGTH.' caractères au plus.'],
        );

        $message = $serviceRequest->messages()->create(['sender_id' => $user->id, 'text' => trim($validated['texte'])]);
        Notification::send($this->recipients($user, $serviceRequest), new NewMessageNotification($serviceRequest, $message, $user));

        return response()->json($this->thread($user, $serviceRequest), 201);
    }

    /**
     * @return array{demande: array{id: string, numero: string, titre: string|null}, avec: string, messages: list<array<string, mixed>>}
     */
    private function thread(User $user, ServiceRequest $serviceRequest): array
    {
        $clientId = $serviceRequest->clientProfile->user_id;

        return [
            'demande' => ['id' => $serviceRequest->id, 'numero' => $serviceRequest->number, 'titre' => $serviceRequest->title],
            'avec' => $this->counterpart($user, $serviceRequest),
            'messages' => $serviceRequest->messages()->with('sender')->get()->map(fn (Message $message): array => [
                'id' => $message->id,
                'texte' => $message->text,
                'deMoi' => $message->sender_id === $user->id,
                'duClient' => $message->sender_id === $clientId,
                'auteur' => $message->sender?->fullName(),
                'lu' => $message->read_at !== null,
                'le' => $message->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Qui reçoit la notification : le client pour un message de l'équipe ; l'agent affecté (sinon les
     * coordinateurs) pour un message du client.
     *
     * @return iterable<User>
     */
    private function recipients(User $sender, ServiceRequest $serviceRequest): iterable
    {
        $client = $serviceRequest->clientProfile->user;
        if ($sender->id !== $client->id) {
            return [$client];
        }

        $agent = $serviceRequest->assignedAgent?->user;

        return $agent !== null ? [$agent] : User::query()->role(Role::Coordinator->value)->get();
    }

    /** Nom de l'autre partie, affiché en tête du fil. */
    private function counterpart(User $user, ServiceRequest $serviceRequest): string
    {
        if ($serviceRequest->clientProfile->user_id === $user->id) {
            return $serviceRequest->assignedAgent?->user?->fullName() ?? 'GSF Service';
        }

        return $serviceRequest->clientProfile->user->fullName();
    }

    private function find(User $user, string $demande): ServiceRequest
    {
        abort_unless(Str::isUuid($demande), 404);

        return $this->visibleTo($user)->with(['clientProfile.user', 'assignedAgent.user'])->findOrFail($demande);
    }

    private function isAssignedAgent(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->employee !== null && $serviceRequest->assigned_agent_id === $user->employee->id;
    }

    /**
     * Demandes dont l'utilisateur peut lire et écrire le fil.
     *
     * @return Builder<ServiceRequest>
     */
    private function visibleTo(User $user): Builder
    {
        $query = ServiceRequest::query();

        if ($user->hasRole(Role::Coordinator->value)) {
            return $query;
        }
        if ($user->hasRole(Role::Agent->value) && $user->employee !== null) {
            return $query->where('assigned_agent_id', $user->employee->id);
        }
        abort_if($user->clientProfile === null, 403, 'Messagerie réservée aux clients et à l\'équipe.');

        return $query->where('client_profile_id', $user->clientProfile->id);
    }
}
