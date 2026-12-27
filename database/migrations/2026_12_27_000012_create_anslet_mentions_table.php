<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_mentions', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->foreignId('chat_message_id')->nullable()->constrained('anslet_chat_messages')->cascadeOnDelete();
            $table->foreignId('forum_message_id')->nullable()->constrained('anslet_forum_messages')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('read_at')->nullable();
            $table->unique(['chat_message_id', 'user_id']);
            $table->unique(['forum_message_id', 'user_id']);
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_mentions');
    }
};
