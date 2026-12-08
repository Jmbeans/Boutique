<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 20)->default('customer');
            });
        }

        if (! Schema::hasColumn('users', 'is_active')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_active')->default(true);
            });
        }

        if (! Schema::hasColumn('reservations', 'source')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->string('source', 20)->default('online');
            });
        }

        if (! Schema::hasColumn('reservations', 'quoted_amount')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->decimal('quoted_amount', 10, 2)->default(0);
            });
        }

        if (Schema::hasIndex('reservations', 'uq_rental_gown_event')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropUnique('uq_rental_gown_event');
            });
        }

        if (! Schema::hasTable('gowns')) {
            Schema::create('gowns', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->string('name', 80);
                $table->string('category', 40);
                $table->string('silhouette', 20);
                $table->string('color_name', 40);
                $table->string('color_hex', 7);
                $table->string('size', 10);
                $table->decimal('rental_price', 10, 2);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $now = now();
        $gowns = [
            [0, 'Marisol', 'Wedding', 'ball', 'Ivory', '#f4e9ee', 'M', 6500],
            [1, 'Celestine', 'Wedding', 'mermaid', 'Champagne', '#efe3d2', 'S', 6000],
            [2, 'Aurelia', 'Evening', 'mermaid', 'Wine', '#7a1f4b', 'M', 3800],
            [3, 'Noelle', 'Evening', 'aline', 'Navy', '#1f3a5f', 'L', 3200],
            [4, 'Isadora', 'Pageant', 'ball', 'Fuchsia', '#c2255c', 'S', 5200],
            [5, 'Valencia', 'Pageant', 'mermaid', 'Gold', '#d4a017', 'M', 5500],
            [6, 'Liway', 'Graduation', 'aline', 'Emerald', '#2f6f5e', 'S', 1800],
            [7, 'Camia', 'Graduation', 'aline', 'Blush', '#e8a5bd', 'M', 1800],
            [8, 'Dalisay', 'Party', 'aline', 'Violet', '#6b3fa0', 'XS', 2200],
            [9, 'Rosalinda', 'Party', 'ball', 'Coral', '#e0555f', 'L', 2600],
            [10, 'Perlita', 'Wedding', 'aline', 'White', '#fafafa', 'L', 4800],
            [11, 'Amihan', 'Evening', 'ball', 'Teal', '#0f6b78', 'M', 3600],
        ];

        foreach ($gowns as [$id, $name, $category, $silhouette, $colorName, $colorHex, $size, $price]) {
            DB::table('gowns')->insertOrIgnore([
                'id' => $id,
                'name' => $name,
                'category' => $category,
                'silhouette' => $silhouette,
                'color_name' => $colorName,
                'color_hex' => $colorHex,
                'size' => $size,
                'rental_price' => $price,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('rentals')) {
            Schema::create('rentals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reservation_id')->unique()->constrained()->restrictOnDelete()->cascadeOnUpdate();
                $table->decimal('rental_price', 10, 2)->default(0);
                $table->date('pickup_date');
                $table->date('due_date');
                $table->timestamp('released_at')->nullable();
                $table->timestamp('returned_at')->nullable();
                $table->string('return_condition', 40)->nullable();
                $table->text('return_notes')->nullable();
                $table->decimal('late_fee', 10, 2)->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reservation_id')->constrained()->restrictOnDelete()->cascadeOnUpdate();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
                $table->decimal('amount', 10, 2);
                $table->string('payment_type', 30);
                $table->string('method', 30);
                $table->string('receipt_reference', 100)->nullable();
                $table->timestamp('paid_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('rentals');
        Schema::dropIfExists('gowns');

        if (Schema::hasColumn('reservations', 'quoted_amount')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('quoted_amount');
            });
        }

        if (Schema::hasColumn('reservations', 'source')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }

        if (Schema::hasColumn('users', 'is_active')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }

        if (Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }
};
