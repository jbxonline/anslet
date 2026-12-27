<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_forum_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('visibility', 16);
            $table->json('roles');
            $table->boolean('allow_user_topics')->default(false);
        });

        Schema::create('anslet_forum_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('title');
            $table->boolean('is_read_only')->default(false);
            $table->boolean('is_archived')->default(false);
            $table->timestamps();
            $table->index(['section_id', 'is_archived']);
        });

        Schema::create('anslet_forum_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained('anslet_forum_topics')->cascadeOnDelete();
            $table->string('user_id');
            $table->text('body');
            $table->timestamps();
            $table->index(['topic_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_forum_messages');
        Schema::dropIfExists('anslet_forum_topics');
        Schema::dropIfExists('anslet_forum_settings');
    }
};
