<?php

namespace App\Models;

use App\Enums\LoginChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un code à 6 chiffres envoyé par SMS ou email. Seule son empreinte est stockée.
 * Pour une inscription, `registration` garde les informations saisies jusqu'à la confirmation.
 */
#[Fillable(['channel', 'destination', 'code_hash', 'attempts', 'registration', 'expires_at', 'used_at'])]
#[Hidden(['code_hash'])]
class LoginCode extends Model
{
    use HasUuids, MassPrunable;

    /** Durée de validité d'un code, en minutes. */
    public const LIFETIME_MINUTES = 10;

    /** Nombre d'essais avant que le code ne soit plus accepté. */
    public const MAX_ATTEMPTS = 5;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => LoginChannel::class,
            'registration' => 'encrypted:array',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * Les codes de plus d'un jour sont effacés (commande model:prune, chaque jour).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDay());
    }
}
