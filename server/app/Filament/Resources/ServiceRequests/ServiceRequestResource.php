<?php

namespace App\Filament\Resources\ServiceRequests;

use App\Enums\Role;
use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Models\Employee;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\RequestAssignment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Demandes des clients dans le back-office (lot 4, tâche 4.1) : la liste, les plus urgentes en haut, et
 * l'affectation (ou la réaffectation) à un agent, comme dans l'app du coordinateur (App\Support\RequestAssignment).
 * Les demandes arrivent par l'app : pas de création ici. La fiche complète viendra avec la tâche 6.6.
 */
class ServiceRequestResource extends Resource
{
    protected static ?string $model = ServiceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $modelLabel = 'demande';

    protected static ?string $pluralModelLabel = 'demandes';

    protected static ?string $navigationLabel = 'Demandes';

    protected static ?string $slug = 'demandes';

    protected static ?int $navigationSort = -1;

    /** Rôles qui affectent : le coordinateur, et l'admin pour le remplacer. Les managers consultent. */
    public static function canAssign(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user?->hasAnyRole([Role::Coordinator->value, Role::Admin->value]) ?? false;
    }

    /** Nombre de demandes à affecter, à côté du menu. */
    public static function getNavigationBadge(): ?string
    {
        $count = ServiceRequest::query()->where('status', ServiceRequestStatus::Submitted)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Demandes à affecter';
    }

    public static function statusColor(ServiceRequestStatus $status): string
    {
        return match ($status) {
            ServiceRequestStatus::Submitted => 'danger',
            ServiceRequestStatus::Assigned, ServiceRequestStatus::Searching => 'warning',
            ServiceRequestStatus::ProposalsSent, ServiceRequestStatus::ProposalAccepted => 'info',
            ServiceRequestStatus::Completed, ServiceRequestStatus::Closed => 'gray',
            ServiceRequestStatus::Cancelled, ServiceRequestStatus::Refunded, ServiceRequestStatus::Disputed => 'gray',
            default => 'success',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['clientProfile.user', 'assignedAgent.user', 'items.service'])
                ->orderByRaw('due_at asc nulls last')
                ->orderBy('submitted_at'))
            ->columns([
                TextColumn::make('number')->label('Numéro')->searchable()->fontFamily('mono'),
                TextColumn::make('title')->label('Demande')
                    ->description(fn (ServiceRequest $record): string => $record->items->map(fn ($item) => $item->service->name)->join(', ')),
                TextColumn::make('client')
                    ->label('Client')
                    ->state(fn (ServiceRequest $record): string => $record->clientProfile?->user?->fullName() ?? '—')
                    ->description(fn (ServiceRequest $record): ?string => $record->clientProfile?->user?->phone)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'clientProfile.user',
                        fn (Builder $users) => $users->where('first_name', 'ilike', "%{$search}%")->orWhere('last_name', 'ilike', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"),
                    )),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (ServiceRequestStatus $state): string => $state->label())
                    ->color(fn (ServiceRequestStatus $state): string => self::statusColor($state)),
                TextColumn::make('agent')
                    ->label('Agent')
                    ->state(fn (ServiceRequest $record): string => $record->assignedAgent?->user?->fullName() ?? 'À affecter')
                    ->badge(fn (ServiceRequest $record): bool => $record->assignedAgent === null)
                    ->color(fn (ServiceRequest $record): ?string => $record->assignedAgent === null ? 'danger' : null),
                TextColumn::make('due_at')
                    ->label('Échéance')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (ServiceRequest $record): ?string => match (true) {
                        $record->due_at === null || in_array($record->status, RequestAssignment::FINISHED, true) => null,
                        $record->due_at->isPast() => 'danger',
                        $record->due_at->lte(now()->addDay()->endOfDay()) => 'warning',
                        default => null,
                    }),
                TextColumn::make('submitted_at')->label('Envoyée')->since()->dateTimeTooltip('d/m/Y à H:i'),
            ])
            ->filters([
                Filter::make('open')
                    ->label('En cours seulement')
                    ->toggle()
                    ->default()
                    ->query(fn (Builder $query): Builder => $query->whereNotIn('status', RequestAssignment::FINISHED)),
                TernaryFilter::make('assigned')
                    ->label('Affectation')
                    ->placeholder('Toutes')
                    ->trueLabel('Affectées')
                    ->falseLabel('À affecter')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('assigned_agent_id'),
                        false: fn (Builder $query) => $query->whereNull('assigned_agent_id'),
                    ),
                SelectFilter::make('assigned_agent_id')
                    ->label('Agent')
                    ->options(fn (): array => Employee::query()->with('user')->whereHas('assignedRequests')->get()->mapWithKeys(fn (Employee $agent): array => [$agent->id => $agent->user->fullName()])->all()),
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(collect(ServiceRequestStatus::cases())->mapWithKeys(fn (ServiceRequestStatus $status): array => [$status->value => $status->label()])->all()),
            ])
            ->recordActions([
                self::assignAction(),
            ]);
    }

    /**
     * Affecter ou réaffecter : agents suggérés (compétents pour tous les services) puis les moins chargés.
     */
    public static function assignAction(): Action
    {
        return Action::make('assign')
            ->label(fn (ServiceRequest $record): string => $record->assigned_agent_id ? 'Réaffecter' : 'Affecter')
            ->icon(Heroicon::OutlinedUserPlus)
            ->color(fn (ServiceRequest $record): string => $record->assigned_agent_id ? 'gray' : 'primary')
            ->visible(fn (ServiceRequest $record): bool => self::canAssign() && ! in_array($record->status, RequestAssignment::FINISHED, true))
            ->modalHeading(fn (ServiceRequest $record): string => ($record->assigned_agent_id ? 'Réaffecter ' : 'Affecter ').$record->number)
            ->modalDescription(fn (ServiceRequest $record): string => $record->assigned_agent_id
                ? 'Actuellement : '.$record->assignedAgent->user->fullName().'. Le client verra le nom du nouvel agent.'
                : 'Un seul agent suit la demande, pour tous ses services. Le client verra qui la prend en charge.')
            ->modalSubmitActionLabel('Affecter')
            ->schema([
                Select::make('agent')
                    ->label('Agent')
                    ->required()
                    ->native(false)
                    ->options(fn (ServiceRequest $record): array => app(RequestAssignment::class)->agents($record)
                        ->reject(fn (Employee $agent): bool => $agent->id === $record->assigned_agent_id)
                        ->mapWithKeys(fn (Employee $agent): array => [$agent->id => self::agentLabel($agent)])
                        ->all())
                    ->helperText('★ : compétent pour tous les services de la demande. Les moins chargés en premier.'),
                Textarea::make('note')
                    ->label("Note pour l'agent (facultatif)")
                    ->placeholder('Ex. client joignable le soir')
                    ->maxLength(1000),
            ])
            ->action(function (ServiceRequest $record, array $data, Action $action): void {
                $agent = Employee::query()->with('user')->find($data['agent']);

                try {
                    throw_if($agent === null, ValidationException::withMessages(['agent' => 'Choisissez un agent actif de l\'équipe.']));
                    app(RequestAssignment::class)->assign($record, $agent, auth()->user(), $data['note'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Affectation impossible')->body(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title("{$record->number} affectée à {$agent->user->fullName()}")->send();
            });
    }

    /** « ★ Yao K. · Agent · 2 dossiers en cours ». */
    private static function agentLabel(Employee $agent): string
    {
        $files = $agent->open_requests_count;

        return ($agent->suggested ? '★ ' : '')
            .$agent->user->fullName()
            .($agent->job_title ? ' · '.$agent->job_title : '')
            .' · '.($files === 0 ? 'aucun dossier' : $files.' dossier'.($files > 1 ? 's' : '').' en cours');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServiceRequests::route('/'),
        ];
    }
}
