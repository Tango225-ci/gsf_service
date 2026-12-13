<?php

namespace App\Notifications;

use App\Enums\LoginChannel;
use App\Models\LoginCode;
use App\Support\Sms\SmsChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Le code de connexion, envoyé par SMS ou par email. Envoyé tout de suite (pas de file d'attente) :
 * l'utilisateur attend son code devant l'écran.
 */
class LoginCodeNotification extends Notification
{
    public function __construct(
        #[SensitiveParameter] public string $code,
        public LoginChannel $channel,
        public bool $isRegistration = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [$this->channel === LoginChannel::Sms ? SmsChannel::class : 'mail'];
    }

    public function toSms(object $notifiable): string
    {
        $minutes = LoginCode::LIFETIME_MINUTES;

        return "GSF Service : votre code est {$this->code}. Il expire dans {$minutes} minutes. Ne le communiquez à personne.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Votre code GSF Service : {$this->code}")
            ->greeting('Bonjour,')
            ->line($this->isRegistration ? 'Voici le code pour confirmer votre compte GSF Service :' : 'Voici votre code de connexion à GSF Service :')
            ->line("**{$this->code}**")
            ->line('Il expire dans '.LoginCode::LIFETIME_MINUTES.' minutes. Ne le communiquez à personne, même à un agent GSF.')
            ->line("Si vous n'avez rien demandé, ignorez cet email.")
            ->salutation('L\'équipe GSF Service');
    }
}
