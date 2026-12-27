<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_chat_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('visibility', 16);
            $table->json('roles');
        });

        Schema::create('anslet_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('user_id');
            $table->text('body');
            $table->timestamps();
            $table->index(['section_id', 'id']);
        });

        Schema::create('anslet_chat_readers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('user_id');
            $table->unsignedBigInteger('last_read_message_id');
            $table->unique(['section_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_chat_readers');
        Schema::dropIfExists('anslet_chat_messages');
        Schema::dropIfExists('anslet_chat_settings');
    }
};
