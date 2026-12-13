<?php

namespace App\Support;

use App\Enums\LoginChannel;
use App\Models\LoginCode;
use App\Notifications\LoginCodeNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/**
 * Création, envoi et vérification des codes de connexion à 6 chiffres.
 */
class LoginCodes
{
    /**
     * Crée un code pour cet identifiant, l'envoie et renvoie le code en clair
     * (affiché dans l'app en développement uniquement).
     *
     * Les codes précédents du même identifiant ne sont plus acceptés.
     *
     * @param  array<string, mixed>|null  $registration  Informations d'inscription à garder jusqu'à la confirmation
     */
    public function send(LoginIdentifier $identifier, ?array $registration = null): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        LoginCode::query()
            ->where('destination', $identifier->destination)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        LoginCode::query()->create([
            'channel' => $identifier->channel,
            'destination' => $identifier->destination,
            'code_hash' => Hash::make($code),
            'registration' => $registration,
            'expires_at' => now()->addMinutes(LoginCode::LIFETIME_MINUTES),
        ]);

        Notification::route($identifier->channel === LoginChannel::Sms ? 'sms' : 'mail', $identifier->destination)
            ->notify(new LoginCodeNotification($code, $identifier->channel, $registration !== null));

        return $code;
    }

    /**
     * Vérifie le code saisi. Renvoie le code utilisé (marqué comme tel), ou null si le code est
     * faux, expiré ou a déjà servi. Chaque erreur compte comme un essai.
     */
    public function verify(LoginIdentifier $identifier, string $code, bool $forRegistration = false): ?LoginCode
    {
        $loginCode = LoginCode::query()
            ->where('destination', $identifier->destination)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', LoginCode::MAX_ATTEMPTS)
            ->latest()
            ->first();

        if ($loginCode === null || ($loginCode->registration !== null) !== $forRegistration) {
            return null;
        }

        if (! Hash::check($code, $loginCode->code_hash)) {
            $loginCode->increment('attempts');

            return null;
        }

        $loginCode->update(['used_at' => now()]);

        return $loginCode;
    }
}
