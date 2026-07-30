<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tracking_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('pickup_schedules')->onDelete('cascade');
            $table->foreignId('mitra_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->float('accuracy')->nullable()->comment('GPS accuracy in meters');
            $table->float('speed')->nullable()->comment('Speed in m/s');
            $table->float('bearing')->nullable()->comment('Direction in degrees (0-360)');
            $table->float('altitude')->nullable()->comment('Altitude in meters');
            
            $table->enum('status', ['on_the_way', 'arrived', 'completed'])->default('on_the_way');
            $table->float('distance_to_destination')->nullable()->comment('Distance in meters');
            
            $table->timestamps();
            
            // Indexes
            $table->index(['schedule_id', 'created_at'], 'idx_schedule_tracking');
            $table->index(['mitra_id', 'created_at'], 'idx_mitra_tracking');
            $table->index(['user_id', 'created_at'], 'idx_user_tracking');
            $table->index(['latitude', 'longitude'], 'idx_gps_location');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tracking_logs');
    }
};
