<?php

namespace App\Filament\Resources\Employees;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\Employee;
use App\Models\User;
use App\Support\LoginIdentifier;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Comptes du personnel GSF (agents, géomètres, coordinateur, managers, admins).
 * Créés par l'admin uniquement (lot 1, tâche 1.3). Les compétences et zones viendront au lot 2 (tâche 2.7).
 */
class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'membre du personnel';

    protected static ?string $pluralModelLabel = 'personnel';

    protected static ?string $navigationLabel = 'Personnel';

    protected static ?string $slug = 'personnel';

    /**
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        $staff = [Role::Agent, Role::Coordinator, Role::Manager, Role::Admin];

        return collect($staff)->mapWithKeys(fn (Role $role): array => [$role->value => $role->label()])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identité et connexion')
                    ->description("Les agents et le coordinateur se connectent à l'app avec un code reçu sur leur téléphone ou leur email.")
                    ->columns(2)
                    ->schema([
                        TextInput::make('first_name')->label('Prénom')->required()->maxLength(100),
                        TextInput::make('last_name')->label('Nom')->required()->maxLength(100),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->rules(fn (?Employee $record): array => [Rule::unique('users', 'email')->ignore($record?->user_id)]),
                        TextInput::make('phone')
                            ->label('Téléphone')
                            ->tel()
                            ->placeholder('+225 07 00 00 00 00')
                            ->helperText("Avec l'indicatif du pays.")
                            ->dehydrateStateUsing(fn (?string $state): ?string => blank($state) ? null : LoginIdentifier::normalizePhone($state))
                            ->rules(fn (?Employee $record): array => [
                                function (string $attribute, mixed $value, Closure $fail): void {
                                    if (filled($value) && ! LoginIdentifier::isValidPhone((string) $value)) {
                                        $fail("Ce numéro n'est pas valide. Indiquez-le avec l'indicatif du pays.");
                                    }
                                },
                                function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                    if (blank($value)) {
                                        return;
                                    }
                                    $taken = User::query()
                                        ->where('phone', LoginIdentifier::normalizePhone((string) $value))
                                        ->when($record, fn (Builder $query) => $query->whereKeyNot($record->user_id))
                                        ->exists();
                                    if ($taken) {
                                        $fail('Ce numéro est déjà utilisé par un autre compte.');
                                    }
                                },
                            ]),
                    ]),
                Section::make('Rôle')
                    ->columns(2)
                    ->schema([
                        Select::make('role')
                            ->label('Rôle')
                            ->options(self::roleOptions())
                            ->required()
                            ->live()
                            ->disabled(fn (?Employee $record): bool => $record !== null && $record->user_id === auth()->id())
                            ->helperText('Un géomètre du cabinet est un agent.'),
                        TextInput::make('job_title')->label('Poste')->placeholder('Agent, Géomètre…')->maxLength(100),
                        Toggle::make('active')
                            ->label('Disponible pour les affectations')
                            ->helperText("Décoché : l'agent (absent ou parti) n'est plus proposé au coordinateur.")
                            ->default(true),
                    ]),
                Section::make('Back-office')
                    ->description('Le coordinateur, les managers et les admins se connectent au back-office avec leur email et un mot de passe, puis la double authentification.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('password')
                            ->label(fn (string $operation): string => $operation === 'create' ? 'Mot de passe' : 'Nouveau mot de passe')
                            ->password()
                            ->revealable()
                            ->minLength(10)
                            ->required(fn (string $operation, Get $get): bool => $operation === 'create' && self::usesBackOffice($get('role')))
                            ->helperText(fn (string $operation): string => $operation === 'create'
                                ? 'Au moins 10 caractères. À transmettre en main propre ; à changer depuis le profil.'
                                : 'Laisser vide pour garder le mot de passe actuel.'),
                        Select::make('status')
                            ->label('Compte')
                            ->options([UserStatus::Active->value => UserStatus::Active->label(), UserStatus::Suspended->value => UserStatus::Suspended->label()])
                            ->default(UserStatus::Active->value)
                            ->required()
                            ->helperText("Suspendu : plus d'accès à l'app ni au back-office.")
                            ->disabled(fn (?Employee $record): bool => $record !== null && $record->user_id === auth()->id())
                            ->hiddenOn(CreateRecord::class),
                    ]),
            ]);
    }

    public static function usesBackOffice(?string $role): bool
    {
        return in_array(Role::tryFrom((string) $role), Role::backOffice(), true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user.roles'))
            ->columns([
                TextColumn::make('user.first_name')
                    ->label('Nom')
                    ->formatStateUsing(fn (Employee $record): string => $record->user->fullName())
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('role')
                    ->label('Rôle')
                    ->state(fn (Employee $record): string => $record->user->role()?->label() ?? '—')
                    ->badge(),
                TextColumn::make('job_title')->label('Poste'),
                TextColumn::make('user.email')->label('Email')->searchable(),
                TextColumn::make('user.phone')->label('Téléphone')->searchable(),
                TextColumn::make('user.status')
                    ->label('Compte')
                    ->formatStateUsing(fn (UserStatus $state): string => $state->label())
                    ->badge()
                    ->color(fn (UserStatus $state): string => $state === UserStatus::Active ? 'success' : 'danger'),
                IconColumn::make('user.two_factor_enabled')->label('Double auth.')->boolean(),
                IconColumn::make('active')->label('Disponible')->boolean(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Rôle')
                    ->options(self::roleOptions())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'],
                        fn (Builder $query, string $role) => $query->whereHas('user.roles', fn (Builder $roles) => $roles->where('name', $role)),
                    )),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
