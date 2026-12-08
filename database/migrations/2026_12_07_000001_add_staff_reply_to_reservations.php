<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reservations', 'staff_reply')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->text('staff_reply')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reservations', 'staff_reply')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('staff_reply');
            });
        }
    }
};
