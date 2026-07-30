<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Normalized database schema sesuai USER_TABLE_NORMALIZATION.md v2.1
 *
 * Tables created:
 * 1. users           - Base table (12 kolom, tanpa subscription)
 * 2. user_addresses   - Multiple addresses per user + subscription per address
 * 3. mitra_profiles   - Data spesifik mitra
 * 4. mitra_ratings    - Rating system (FK ke mitra_profiles)
 * 5. user_points_history - Audit trail points
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Base Table: users (12 kolom)
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->enum('role', ['end_user', 'mitra', 'admin'])->default('end_user');
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->string('profile_picture')->nullable();

            // Points (subscription dipindah ke user_addresses)
            $table->integer('points_cache')->default(0);
            $table->timestamp('points_last_updated')->nullable();

            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index('role', 'idx_role');
        });

        // 2. User Addresses (1:N, each with own subscription)
        Schema::create('user_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Address Details
            $table->string('label', 100)->nullable();
            $table->string('address');
            $table->text('address_text')->nullable();
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);

            // Subscription per Address
            $table->string('subscription_status')->nullable();
            $table->timestamp('subscription_start_date')->nullable();
            $table->timestamp('subscription_end_date')->nullable();

            // Address Metadata
            $table->boolean('is_default')->default(false);
            $table->boolean('is_verified')->default(false);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'is_default'], 'idx_user_default');
            $table->index(['latitude', 'longitude'], 'idx_location');
            $table->index('subscription_status', 'idx_subscription');
        });

        // 3. Mitra Profiles
        Schema::create('mitra_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // Employment
            $table->string('employee_id', 50)->unique()->nullable();
            $table->string('vehicle_type', 100)->nullable();
            $table->string('vehicle_plate', 20)->nullable();
            $table->string('work_area', 100)->nullable();
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');

            // Real-time GPS
            $table->decimal('current_latitude', 10, 8)->nullable();
            $table->decimal('current_longitude', 11, 8)->nullable();
            $table->timestamp('last_location_update')->nullable();

            // Cached Metrics
            $table->decimal('rating_cache', 4, 2)->nullable();
            $table->integer('total_collections_cache')->default(0);
            $table->timestamp('cache_last_updated')->nullable();

            $table->timestamps();

            $table->index('employee_id', 'idx_employee_id');
            $table->index('status', 'idx_status');
        });

        // 4. Mitra Ratings
        Schema::create('mitra_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mitra_profile_id')->constrained('mitra_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('pickup_schedule_id')->nullable();
            $table->tinyInteger('rating');
            $table->text('review')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['pickup_schedule_id', 'user_id'], 'unique_rating');
            $table->index('mitra_profile_id', 'idx_mitra');
        });

        // 5. User Points History
        Schema::create('user_points_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('points');
            $table->integer('balance_before')->nullable();
            $table->integer('balance_after')->nullable();
            $table->enum('type', ['earned', 'redeemed', 'expired', 'adjusted']);
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'type'], 'idx_user_type');
        });

        // Laravel default tables
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_points_history');
        Schema::dropIfExists('mitra_ratings');
        Schema::dropIfExists('mitra_profiles');
        Schema::dropIfExists('user_addresses');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
