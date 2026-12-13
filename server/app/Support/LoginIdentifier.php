<?php

namespace App\Support;

use App\Enums\LoginChannel;

/**
 * Ce que l'utilisateur saisit pour se connecter : un numéro de téléphone ou une adresse email.
 * Les numéros sont ramenés au format international sans espaces (« +2250700000011 »),
 * les emails en minuscules, pour être comparés à ceux des comptes.
 */
final readonly class LoginIdentifier
{
    public function __construct(
        public LoginChannel $channel,
        public string $destination,
    ) {}

    public static function parse(string $value): self
    {
        $value = trim($value);

        if (str_contains($value, '@')) {
            return new self(LoginChannel::Email, mb_strtolower($value));
        }

        return new self(LoginChannel::Sms, self::normalizePhone($value));
    }

    /**
     * « +225 07 00 00 00 11 » ou « 00225 07… » → « +2250700000011 ».
     */
    public static function normalizePhone(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (str_starts_with($phone, '00')) {
            $digits = substr($digits, 2);
        }

        return '+'.$digits;
    }

    /**
     * Un numéro international plausible : indicatif compris, 8 à 15 chiffres.
     */
    public static function isValidPhone(string $phone): bool
    {
        return (bool) preg_match('/^\+[1-9]\d{7,14}$/', self::normalizePhone($phone));
    }
}
