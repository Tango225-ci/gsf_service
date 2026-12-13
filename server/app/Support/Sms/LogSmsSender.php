<?php

namespace App\Support\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Développement : le SMS n'est pas envoyé, il est écrit dans le journal du serveur.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info("SMS pour {$phone} : {$message}");
    }
}
