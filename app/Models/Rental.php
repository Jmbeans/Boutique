<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rental extends Model
{
    protected $fillable = [
        'reservation_id',
        'rental_price',
        'pickup_date',
        'due_date',
        'released_at',
        'returned_at',
        'return_condition',
        'return_notes',
        'late_fee',
    ];

    protected function casts(): array
    {
        return [
            'rental_price' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'pickup_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'released_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'reservation_id', 'reservation_id');
    }
}
