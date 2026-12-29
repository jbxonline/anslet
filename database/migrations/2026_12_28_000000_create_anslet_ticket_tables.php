<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_ticket_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->json('posting_roles');
            $table->json('agent_roles');
            $table->unsignedSmallInteger('inactivity_days');
        });

        Schema::create('anslet_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('title');
            $table->string('poster_id');
            $table->string('assignee_id')->nullable();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->dateTime('last_activity_at');
            $table->dateTime('warned_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->index(['section_id', 'poster_id', 'closed_at']);
            $table->index(['section_id', 'assignee_id', 'closed_at']);
            $table->index(['section_id', 'closed_at', 'last_activity_at']);
        });

        Schema::create('anslet_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('anslet_tickets')->cascadeOnDelete();
            $table->string('user_id')->nullable();
            $table->text('body');
            $table->timestamps();
            $table->index(['ticket_id', 'id']);
        });

        Schema::create('anslet_ticket_readers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('anslet_tickets')->cascadeOnDelete();
            $table->string('user_id');
            $table->unsignedBigInteger('last_read_message_id');
            $table->unique(['ticket_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_ticket_readers');
        Schema::dropIfExists('anslet_ticket_messages');
        Schema::dropIfExists('anslet_tickets');
        Schema::dropIfExists('anslet_ticket_settings');
    }
};
