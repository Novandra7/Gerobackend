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
        Schema::create('pickup_tracking_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_schedule_id')
                ->constrained()
                ->onDelete('cascade')
                ->comment('Reference to pickup schedule');
            
            $table->foreignId('mitra_id')
                ->constrained('users')
                ->onDelete('cascade')
                ->comment('Reference to mitra (in users table)');
            
            // Location data
            $table->decimal('latitude', 10, 8)->comment('GPS latitude');
            $table->decimal('longitude', 11, 8)->comment('GPS longitude');
            
            // GPS quality metrics
            $table->decimal('accuracy', 8, 2)->nullable()
                ->comment('GPS accuracy in meters');
            $table->decimal('speed', 8, 2)->nullable()
                ->comment('Speed in km/h');
            $table->decimal('heading', 8, 2)->nullable()
                ->comment('Direction in degrees (0-360)');
            
            // Device info
            $table->integer('battery_level')->nullable()
                ->comment('Device battery percentage (0-100)');
            
            $table->timestamp('created_at')->useCurrent()
                ->comment('Timestamp when location was recorded');
            
            // Indexes untuk performa query
            $table->index('pickup_schedule_id');
            $table->index('mitra_id');
            $table->index('created_at');
            $table->index(['pickup_schedule_id', 'created_at'], 'idx_schedule_time');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pickup_tracking_logs');
    }
};
