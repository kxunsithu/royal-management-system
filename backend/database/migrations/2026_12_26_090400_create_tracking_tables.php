<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_tracking_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('duty_session_id')->constrained('duty_sessions')->restrictOnDelete();
            $table->foreignUuid('delivery_id')->constrained('deliveries')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['delivery_id', 'status']);
            $table->index(['duty_session_id', 'status']);
        });

        Schema::create('staff_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('duty_session_id')->constrained('duty_sessions')->restrictOnDelete();
            $table->foreignUuid('delivery_tracking_session_id')->nullable()->constrained('delivery_tracking_sessions')->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->decimal('speed_mps', 8, 2)->nullable();
            $table->decimal('heading', 6, 2)->nullable();
            $table->decimal('altitude_m', 10, 2)->nullable();
            $table->string('client_event_id', 100)->nullable();
            $table->dateTime('recorded_at', 3);
            $table->dateTime('received_at', 3);
            $table->timestamps();
            $table->unique(['user_id', 'client_event_id']);
            $table->index(['duty_session_id', 'recorded_at']);
            $table->index(['delivery_tracking_session_id', 'recorded_at']);
            $table->index(['user_id', 'recorded_at']);
        });

        Schema::create('tracking_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->nullable()->unique()->constrained('branches')->cascadeOnDelete();
            $table->boolean('duty_tracking_enabled')->default(true);
            $table->boolean('delivery_tracking_enabled')->default(true);
            $table->unsignedInteger('update_interval_seconds')->default(30);
            $table->decimal('minimum_accuracy_meters', 8, 2)->default(50);
            $table->unsignedInteger('offline_max_delay_minutes')->default(60);
            $table->unsignedInteger('history_retention_days')->default(90);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_settings');
        Schema::dropIfExists('staff_locations');
        Schema::dropIfExists('delivery_tracking_sessions');
    }
};
