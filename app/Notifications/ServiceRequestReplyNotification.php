<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceRequestReplyNotification extends Notification
{
    public function __construct(
        public readonly Reservation $reservation,
        public readonly string $reply,
        public readonly bool $approved,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = $this->approved ? 'approved' : 'updated';

        return (new MailMessage)
            ->subject('RM Boutique: your '.$this->reservation->service_type.' request was '.$status)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->approved
                ? 'Your '.$this->reservation->service_type.' request has been approved.'
                : 'There is a reply to your '.$this->reservation->service_type.' request.')
            ->line('Event date: '.$this->reservation->event_date->toDateString())
            ->line('Reply from RM Boutique:')
            ->line($this->reply)
            ->line('Status: '.$status)
            ->action('View your account', url('/account'));
    }
}
