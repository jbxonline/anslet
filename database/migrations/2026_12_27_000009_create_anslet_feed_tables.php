<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_feed_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('channel')->unique();
            $table->string('visibility', 16);
            $table->json('roles');
            $table->boolean('allow_reactions')->default(false);
            $table->boolean('allow_replies')->default(false);
        });

        Schema::create('anslet_feed_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('event_id')->nullable();
            $table->text('message');
            $table->timestamps();
            $table->unique(['section_id', 'event_id']);
            $table->index(['section_id', 'id']);
        });

        Schema::create('anslet_feed_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('anslet_feed_entries')->cascadeOnDelete();
            $table->string('user_id');
            $table->text('body');
            $table->timestamps();
            $table->index(['entry_id', 'id']);
        });

        Schema::create('anslet_feed_reactions', function (Blueprint $table) {
            $table->foreignId('entry_id')->constrained('anslet_feed_entries')->cascadeOnDelete();
            $table->string('reaction', 16);
            $table->string('user_id');
            $table->primary(['entry_id', 'reaction', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_feed_reactions');
        Schema::dropIfExists('anslet_feed_replies');
        Schema::dropIfExists('anslet_feed_entries');
        Schema::dropIfExists('anslet_feed_settings');
    }
};
