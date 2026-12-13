<?php

namespace App\Enums;

/**
 * État d'un compte. Un compte supprimé depuis l'app est anonymisé (docs/SCHEMA-BDD.md § 1).
 */
enum UserStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Deleted = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Suspended => 'Suspendu',
            self::Deleted => 'Supprimé',
        };
    }
}
