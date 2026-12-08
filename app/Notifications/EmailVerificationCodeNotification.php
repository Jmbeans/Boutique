<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationCodeNotification extends Notification
{
    public function __construct(public readonly string $code)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your RM Boutique verification code')
            ->greeting('Verify your email address')
            ->line('Your 6-digit verification code is: '.$this->code)
            ->line('Enter this code on RM Boutique to verify your email. It expires in 10 minutes.')
            ->line('If you did not request this code, you can ignore this email.');
    }
}
