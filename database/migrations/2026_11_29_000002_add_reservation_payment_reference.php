<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reservations', 'payment_reference')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->string('payment_reference', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reservations', 'payment_reference')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('payment_reference');
            });
        }
    }
};
