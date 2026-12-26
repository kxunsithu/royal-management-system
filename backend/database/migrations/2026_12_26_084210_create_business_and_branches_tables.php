<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_name')->nullable();
            $table->string('logo_path')->nullable();
            $table->json('phones')->nullable();
            $table->json('emails')->nullable();
            $table->text('address')->nullable();
            $table->string('registration_no')->nullable();
            $table->json('social_links')->nullable();
            $table->text('description')->nullable();
            $table->string('website')->nullable();
            $table->string('currency_code', 10)->default('MMK');
            $table->string('currency_symbol', 10)->nullable();
            $table->string('timezone')->default('Asia/Yangon');
            $table->json('settings')->nullable();
            $table->timestamp('setup_completed_at')->nullable();
            $table->foreignUuid('setup_completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['branch_id']);
        });
        Schema::dropIfExists('branches');
        Schema::dropIfExists('business_settings');
    }
};
