<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anslet_forum_topics', function (Blueprint $table) {
            $table->boolean('is_pinned')->default(false);
            $table->unsignedBigInteger('accepted_message_id')->nullable();
            $table->unsignedInteger('revision')->default(0);
        });
        Schema::table('anslet_forum_messages', function (Blueprint $table) {
            $table->boolean('is_hidden')->default(false);
        });

        Schema::create('anslet_forum_readers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained('anslet_forum_topics')->cascadeOnDelete();
            $table->string('user_id');
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->boolean('is_subscribed')->default(false);
            $table->unique(['topic_id', 'user_id']);
            $table->index(['user_id', 'is_subscribed']);
        });

        Schema::create('anslet_forum_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('anslet_forum_messages')->cascadeOnDelete();
            $table->string('user_id');
            $table->string('reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_forum_reports');
        Schema::dropIfExists('anslet_forum_readers');
        Schema::table('anslet_forum_messages', fn (Blueprint $table) => $table->dropColumn('is_hidden'));
        Schema::table('anslet_forum_topics', fn (Blueprint $table) => $table->dropColumn(['is_pinned', 'accepted_message_id', 'revision']));
    }
};
