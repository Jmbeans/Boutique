<?php

namespace App\Services;

use App\Models\Gown;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Builder;

class GownAvailability
{
    public function isAvailable(int $gownId, string $start, string $end, ?int $exceptReservationId = null): bool
    {
        $gown = Gown::query()->find($gownId);
        if (! $gown || (! $gown->is_active && $exceptReservationId === null)) {
            return false;
        }

        $conflict = Reservation::query()
            ->where('service_type', 'Gown rental')
            ->where(function (Builder $query) use ($gownId) {
                $query->whereHas('details', fn (Builder $details) => $details->where('gown_id', $gownId))
                    ->orWhere(function (Builder $withoutDetails) use ($gownId) {
                        $withoutDetails->whereDoesntHave('details')->where('gown_id', $gownId);
                    });
            })
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->when($exceptReservationId, fn (Builder $query) => $query->whereKeyNot($exceptReservationId))
            ->whereDate('event_date', '<=', $end)
            ->where(function (Builder $query) use ($start) {
                $query->whereHas('rental', fn (Builder $rental) => $rental->whereDate('due_date', '>=', $start))
                    ->orWhere(function (Builder $withoutRental) use ($start) {
                        $withoutRental->whereDoesntHave('rental')->whereDate('event_date', '>=', $start);
                    });
            })
            ->exists();

        return ! $conflict;
    }
}
