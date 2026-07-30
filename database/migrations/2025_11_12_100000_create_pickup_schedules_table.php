<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_schedules', function (Blueprint $table) {
            $table->id();

            // User yang buat jadwal
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // Lokasi penjemputan
            $table->text('pickup_address')->comment('Alamat lengkap dari profil user');
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->foreignId('address_id')->nullable()->constrained('user_addresses')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_phone')->nullable();

            // Jadwal
            $table->enum('schedule_day', ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu']);
            $table->string('waste_type_scheduled')->comment('Jenis sampah sesuai hari');
            $table->decimal('scheduled_weight', 8, 2)->nullable()->comment('Perkiraan berat sampah (kg)');
            $table->json('estimated_weights')->nullable()->comment('Estimasi berat per jenis sampah');
            $table->boolean('is_scheduled_active')->default(false);
            $table->time('pickup_time_start')->default('06:00:00');
            $table->time('pickup_time_end')->default('08:00:00');
            $table->timestamp('scheduled_pickup_at')->nullable();

            // Sampah tambahan & catatan
            $table->json('additional_wastes')->nullable()->comment('Array: [{type, estimated_weight}]');
            $table->text('notes')->nullable();
            $table->string('waste_image')->nullable()->comment('Foto sampah yang diupload user saat membuat jadwal');

            // Status — 6 values (Gend-14 refactoring)
            $table->enum('status', ['pending', 'assigned', 'on_the_way', 'arrived', 'completed', 'cancelled'])->default('pending');

            // Assignment
            $table->foreignId('assigned_mitra_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('on_the_way_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();

            // Hasil pickup
            $table->json('actual_weights')->nullable()->comment('Berat aktual yang diangkut');
            $table->decimal('total_weight', 8, 2)->nullable()->comment('Total berat (kg)');
            $table->integer('total_points')->nullable()->comment('Poin yang didapat (total_weight * 10)');
            $table->json('pickup_photos')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('schedule_day');
            $table->index('status');
            $table->index('scheduled_pickup_at');
            $table->index(['user_id', 'status'], 'idx_user_status');
            $table->index(['assigned_mitra_id', 'status'], 'idx_assigned_mitra_status');
            $table->index(['assigned_mitra_id', 'status', 'completed_at'], 'idx_assigned_mitra_completed');
        });

        Schema::table('user_points_history', function (Blueprint $table) {
            $table->foreign('reference_id')
                ->references('id')
                ->on('pickup_schedules')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_points_history', function (Blueprint $table) {
            $table->dropForeign(['reference_id']);
        });

        Schema::dropIfExists('pickup_schedules');
    }
};
