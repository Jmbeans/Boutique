<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'service_type',
        'event_date',
        'gown_id',
        'gown_name',
        'contact_name',
        'contact_phone',
        'payment_reference',
        'notes',
        'staff_reply',
        'status',
        'source',
        'quoted_amount',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date:Y-m-d',
            'quoted_amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rental(): HasOne
    {
        return $this->hasOne(Rental::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(ReservationDetail::class);
    }
}
