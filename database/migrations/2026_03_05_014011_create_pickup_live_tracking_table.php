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
        Schema::create('pickup_live_tracking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_schedule_id')->unique()->constrained('pickup_schedules')->cascadeOnDelete();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->timestamp('last_update')->nullable();
            $table->timestamp('estimated_arrival_time')->nullable();
            $table->integer('distance_to_user_meters')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pickup_live_tracking');
    }
};
