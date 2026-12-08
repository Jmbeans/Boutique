<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reservation_details')) {
            return;
        }

        Schema::create('reservation_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedTinyInteger('gown_id');
            $table->foreign('gown_id')->references('id')->on('gowns')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('gown_name', 80);
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
            $table->unique(['reservation_id', 'gown_id'], 'uq_reservation_detail_gown');
        });

        DB::table('reservations')
            ->join('gowns', 'gowns.id', '=', 'reservations.gown_id')
            ->where('reservations.service_type', 'Gown rental')
            ->whereNotNull('reservations.gown_id')
            ->orderBy('reservations.id')
            ->select([
                'reservations.id as reservation_id',
                'gowns.id as gown_id',
                'gowns.name as gown_name',
                'gowns.rental_price as unit_price',
            ])
            ->chunk(100, function ($reservations) {
                $now = now();
                DB::table('reservation_details')->insert(
                    $reservations->map(fn ($reservation) => [
                        ...get_object_vars($reservation),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_details');
    }
};
