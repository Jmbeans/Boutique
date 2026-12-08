<?php

namespace App\Services;

use App\Models\Reservation;
use App\Notifications\ReservationStatusNotification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ReservationStatusNotifier
{
    public function send(Reservation $reservation): ?bool
    {
        if (! in_array($reservation->status, ['pending', 'in_progress', 'completed'], true)) {
            return null;
        }

        $reservation->loadMissing(['user', 'details', 'rental']);
        $user = $reservation->user;

        if (! $user || ! $user->has_login || ! $user->hasVerifiedEmail()) {
            return null;
        }

        try {
            $user->notify(new ReservationStatusNotification($reservation));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return false;
        }

        return true;
    }
}
