<?php

namespace App\Enums;

/**
 * Moyen d'envoi d'un code de connexion.
 */
enum LoginChannel: string
{
    case Sms = 'sms';
    case Email = 'email';
}
