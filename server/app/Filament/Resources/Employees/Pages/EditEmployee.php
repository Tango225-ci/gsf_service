<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Enums\UserStatus;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Modification d'un compte du personnel. Pas de suppression : on suspend le compte,
 * pour garder l'historique de ses demandes.
 */
class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetTwoFactor')
                ->label('Réinitialiser la double authentification')
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription("À utiliser si la personne a perdu son téléphone. Elle devra configurer à nouveau son application d'authentification à sa prochaine connexion.")
                ->visible(fn (Employee $record): bool => $record->user->two_factor_enabled)
                ->action(function (Employee $record): void {
                    $record->user->saveAppAuthenticationSecret(null);
                    $record->user->saveAppAuthenticationRecoveryCodes(null);
                    Notification::make()->title('Double authentification réinitialisée')->success()->send();
                }),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Employee $employee */
        $employee = $this->getRecord();
        $user = $employee->user;

        return [
            ...$data,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role()?->value,
            'status' => $user->status->value,
        ];
    }

    /**
     * @param  Employee  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Employee {
            $user = $record->user;
            $isSelf = $user->id === auth()->id();

            $user->fill([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
            ]);
            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
            }
            if (! $isSelf && isset($data['status'])) {
                $user->status = UserStatus::from($data['status']);
            }
            $user->save();

            if (! $isSelf && isset($data['role'])) {
                $user->syncRoles([$data['role']]);
            }

            if (! $user->isActive()) {
                $user->tokens()->delete();
            }

            $record->update([
                'job_title' => $data['job_title'] ?? null,
                'active' => $data['active'] ?? true,
            ]);

            return $record;
        });
    }
}
