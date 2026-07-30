<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_schedule_id')->unique()->constrained('pickup_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('mitra_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('active'); // active | closed
            $table->string('closed_reason', 30)->nullable(); // completed | cancelled | manual
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index('user_id', 'idx_chat_rooms_user');
            $table->index('mitra_id', 'idx_chat_rooms_mitra');
            $table->index('status', 'idx_chat_rooms_status');
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->string('sender_type', 10); // user | mitra | system
            $table->unsignedBigInteger('sender_id');
            $table->string('message_type', 20)->default('text'); // text | image | system_event
            $table->text('message_text')->nullable();
            $table->text('attachment_url')->nullable();
            $table->json('metadata')->nullable();
            $table->string('status', 15)->default('sent'); // sent | delivered | read
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['room_id', 'sent_at'], 'idx_chat_messages_room_sent');
            $table->index(['sender_type', 'sender_id'], 'idx_chat_messages_sender');
        });

        Schema::create('chat_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('room_id');
            $table->string('participant_type', 10); // user | mitra
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestamp('last_read_at')->nullable();
            $table->integer('unread_count')->default(0);
            $table->boolean('is_muted')->default(false);
            $table->timestamps();

            $table->primary(['room_id', 'participant_type', 'participant_id']);
            $table->foreign('room_id')->references('id')->on('chat_rooms')->cascadeOnDelete();
            $table->index(['participant_id', 'unread_count'], 'idx_chat_participants_unread');
        });

        Schema::table('chat_rooms', function (Blueprint $table) {
            $table->foreign('last_message_id')->references('id')->on('chat_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chat_rooms', function (Blueprint $table) {
            $table->dropForeign(['last_message_id']);
        });

        Schema::dropIfExists('chat_participants');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_rooms');
    }
};
