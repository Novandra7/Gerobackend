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
        // This migration is skipped - notifications table already created in 2025_09_25_000050
        // Drop old table
        // Schema::dropIfExists('notifications');
        
        // Create new table with updated structure
        // Schema::create('notifications', function (Blueprint $table) {
        //     $table->id();
        //     $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            
        //     // Notification Classification
        //     $table->enum('type', ['schedule', 'reminder', 'info', 'system', 'promo']);
        //     $table->string('category', 50);
            
        //     // Content
        //     $table->string('title', 255);
        //     $table->text('message');
        //     $table->string('icon', 50)->default('notifications');
            
        //     // Priority
        //     $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
            
        //     // Additional Data (JSON format)
        //     $table->json('data')->nullable();
            
        //     // Read Status
        //     $table->boolean('is_read')->default(false);
        //     $table->timestamp('read_at')->nullable();
            
        //     // Timestamps
        //     $table->timestamps();
        //     $table->softDeletes();
            
        //     // Indexes
        //     $table->index('user_id');
        //     $table->index('is_read');
        //     $table->index('created_at');
        //     $table->index(['type', 'category']);
        //     $table->index('priority');
        //     $table->index('deleted_at');
        // });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop new table
        Schema::dropIfExists('notifications');
        
        // Restore old table structure
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role_scope')->nullable();
            $table->string('title');
            $table->text('body');
            $table->string('type')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
};
