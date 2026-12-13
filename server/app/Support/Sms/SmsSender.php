<?php

namespace App\Support\Sms;

/**
 * Envoi d'un SMS. Le fournisseur n'est pas encore choisi : en attendant, LogSmsSender
 * écrit les messages dans le journal du serveur (storage/logs/laravel.log).
 */
interface SmsSender
{
    public function send(string $phone, string $message): void;
}
