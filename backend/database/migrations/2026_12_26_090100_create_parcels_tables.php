<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tracking_number', 50)->unique();
            $table->foreignUuid('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignUuid('sender_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignUuid('sender_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->foreignUuid('receiver_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignUuid('receiver_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->string('description')->nullable();
            $table->decimal('weight_kg', 8, 3)->nullable();
            $table->decimal('length_cm', 8, 2)->nullable();
            $table->decimal('width_cm', 8, 2)->nullable();
            $table->decimal('height_cm', 8, 2)->nullable();
            $table->decimal('declared_value', 15, 2)->nullable();
            $table->decimal('delivery_fee', 15, 2)->default(0);
            $table->decimal('cod_amount', 15, 2)->default(0);
            $table->string('currency_code', 10)->default('MMK');
            $table->string('status', 40)->default('pending')->index();
            $table->text('remarks')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['branch_id', 'status']);
        });

        Schema::create('parcel_status_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parcel_id')->constrained('parcels')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('note')->nullable();
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['parcel_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcel_status_histories');
        Schema::dropIfExists('parcels');
    }
};
