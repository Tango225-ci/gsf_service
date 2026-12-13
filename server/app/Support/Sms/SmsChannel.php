<?php

namespace App\Support\Sms;

use Illuminate\Notifications\Notification;

/**
 * Canal de notification « sms » : la notification fournit le texte avec toSms().
 */
class SmsChannel
{
    public function __construct(private SmsSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable->routeNotificationFor('sms', $notification);

        if (blank($phone) || ! method_exists($notification, 'toSms')) {
            return;
        }

        $this->sender->send($phone, $notification->toSms($notifiable));
    }
}
