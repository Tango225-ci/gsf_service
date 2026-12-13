<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * Compte de connexion, quel que soit le rôle. Le rôle est porté par spatie/laravel-permission
 * (voir App\Enums\Role) ; les détails sont dans ClientProfile ou Employee.
 *
 * Connexion : par code SMS ou email dans l'app ; par mot de passe et double authentification
 * (application d'authentification) au back-office.
 */
#[Fillable(['first_name', 'last_name', 'phone', 'email', 'password', 'locale', 'google_id', 'apple_id', 'two_factor_enabled', 'status'])]
#[Hidden(['password', 'remember_token', 'google_id', 'apple_id', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_enabled' => 'boolean',
            'status' => UserStatus::class,
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Rôle principal du compte (un compte n'a qu'un rôle).
     */
    public function role(): ?Role
    {
        $name = $this->getRoleNames()->first();

        return $name === null ? null : Role::tryFrom($name);
    }

    /**
     * L'app mobile est réservée aux clients, agents et coordinateurs.
     */
    public function canUseMobileApp(): bool
    {
        return $this->hasAnyRole(array_map(fn (Role $role): string => $role->value, Role::mobile()));
    }

    /**
     * Le back-office est réservé au coordinateur, aux managers et aux admins.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isActive()
            && $this->hasAnyRole(array_map(fn (Role $role): string => $role->value, Role::backOffice()));
    }

    /**
     * Suppression du compte (exigence des stores). Les données personnelles sont effacées ;
     * les demandes et les paiements sont gardés, sans nom, pour la comptabilité.
     */
    public function deleteAndAnonymize(): void
    {
        DB::transaction(function (): void {
            $this->tokens()->delete();
            $this->devices()->delete();

            if ($this->clientProfile !== null) {
                $this->clientProfile->beneficiaries()->delete();
                $this->clientProfile->update(['city' => null, 'whatsapp' => null]);
            }

            $this->forceFill([
                'first_name' => 'Compte',
                'last_name' => 'supprimé',
                'phone' => null,
                'email' => null,
                'email_verified_at' => null,
                'password' => null,
                'google_id' => null,
                'apple_id' => null,
                'remember_token' => null,
                'app_authentication_secret' => null,
                'app_authentication_recovery_codes' => null,
                'two_factor_enabled' => false,
                'status' => UserStatus::Deleted,
            ])->save();

            $this->delete();
        });
    }

    public function getFilamentName(): string
    {
        return $this->fullName();
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->two_factor_enabled = filled($secret);
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email ?? $this->fullName();
    }

    /**
     * @return array<string>|null
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  array<string>|null  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    /**
     * @return HasOne<ClientProfile, $this>
     */
    public function clientProfile(): HasOne
    {
        return $this->hasOne(ClientProfile::class);
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
}
