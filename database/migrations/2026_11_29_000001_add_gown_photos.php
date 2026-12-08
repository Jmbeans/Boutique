<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gowns', function (Blueprint $table) {
            if (! Schema::hasColumn('gowns', 'image_path')) {
                $table->string('image_path')->nullable();
            }
            if (Schema::hasColumn('gowns', 'color_name')) {
                $table->string('color_name', 40)->nullable()->change();
            }
            if (Schema::hasColumn('gowns', 'color_hex')) {
                $table->string('color_hex', 7)->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        DB::table('gowns')->whereNull('color_name')->update(['color_name' => '']);
        DB::table('gowns')->whereNull('color_hex')->update(['color_hex' => '']);

        Schema::table('gowns', function (Blueprint $table) {
            if (Schema::hasColumn('gowns', 'image_path')) {
                $table->dropColumn('image_path');
            }
            if (Schema::hasColumn('gowns', 'color_name')) {
                $table->string('color_name', 40)->nullable(false)->change();
            }
            if (Schema::hasColumn('gowns', 'color_hex')) {
                $table->string('color_hex', 7)->nullable(false)->change();
            }
        });
    }
};
