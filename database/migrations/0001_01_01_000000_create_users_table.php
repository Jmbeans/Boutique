<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('phone', 30);
                $table->string('email', 254)->unique('uq_users_email');
                $table->string('password_hash');
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (! Schema::hasTable('reservations')) {
            Schema::create('reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->restrictOnDelete()->cascadeOnUpdate();
                $table->string('service_type', 40);
                $table->date('event_date');
                $table->unsignedTinyInteger('gown_id')->nullable();
                $table->string('gown_name', 80)->nullable();
                $table->unsignedTinyInteger('rental_gown_id')
                    ->nullable()
                    ->storedAs("CASE WHEN service_type = 'Gown rental' THEN gown_id ELSE NULL END");
                $table->string('contact_name', 120);
                $table->string('contact_phone', 30);
                $table->text('notes');
                $table->string('status', 30)->default('pending');
                $table->timestamp('created_at')->useCurrent();
                $table->unique(['rental_gown_id', 'event_date'], 'uq_rental_gown_event');
            });
        }
    }

    public function down(): void
    {
        // This baseline may adopt pre-existing tables, so rolling it back must not delete customer data.
    }
};
