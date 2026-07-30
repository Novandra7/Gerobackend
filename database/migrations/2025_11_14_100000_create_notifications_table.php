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
        // Schema::create('notifications', function (Blueprint $table) {
        //     $table->id();
        //     $table->foreignId('user_id')->constrained()->onDelete('cascade');
        //     $table->string('type', 50); // 'schedule', 'points', 'announcement', etc.
        //     $table->string('category', 50); // 'schedule_accepted', 'schedule_completed', etc.
        //     $table->string('title');
        //     $table->text('message');
        //     $table->string('icon', 100)->default('ic_notification');
        //     $table->string('priority', 20)->default('normal'); // 'low', 'normal', 'high'
        //     $table->boolean('is_read')->default(false);
        //     $table->json('data')->nullable(); // Additional metadata (schedule_id, points, etc.)
        //     $table->timestamp('read_at')->nullable();
        //     $table->timestamps();
            
        //     // Indexes for performance
        //     $table->index(['user_id', 'is_read', 'created_at']);
        //     $table->index(['user_id', 'type']);
        // });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
