<?php

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationStatusNotification extends Notification
{
    public function __construct(public Reservation $reservation)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = match ($this->reservation->status) {
            'pending' => [
                'Pending',
                'We received your request. Our team will review it and contact you with any updates.',
            ],
            'in_progress' => [
                'In progress',
                'Our team has started working on your request.',
            ],
            'completed' => $this->reservation->service_type === 'Gown rental'
                ? ['Returned', 'Your gown return has been recorded. Thank you for renting with us.']
                : ['Completed', 'Your request has been marked as completed.'],
            default => ['Updated', 'There is an update to your boutique request.'],
        };

        $message = (new MailMessage)
            ->subject('RM Boutique request update: '.$status[0])
            ->greeting('Hello '.$notifiable->name.',')
            ->line($status[1])
            ->line('Service: '.$this->reservation->service_type)
            ->line('Event date: '.$this->reservation->event_date->toDateString())
            ->line('Status: '.$status[0]);

        $gownNames = $this->reservation->details->pluck('gown_name')->implode(', ');
        if ($gownNames !== '') {
            $message->line('Gown(s): '.$gownNames);
        }

        if ($this->reservation->rental) {
            $message->line('Scheduled return date: '.$this->reservation->rental->due_date->toDateString());
        }

        return $message->action('View your account', url('/account'));
    }
}
