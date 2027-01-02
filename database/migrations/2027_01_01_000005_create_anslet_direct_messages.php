<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_direct_message_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->unsignedSmallInteger('recent_days')->default(30);
        });

        Schema::create('anslet_direct_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('user_id');
            $table->string('recipient_id');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['section_id', 'user_id', 'created_at'], 'anslet_dm_sent');
            $table->index(['section_id', 'recipient_id', 'created_at'], 'anslet_dm_received');
            $table->index(['section_id', 'user_id', 'recipient_id', 'id'], 'anslet_dm_pair');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_direct_messages');
        Schema::dropIfExists('anslet_direct_message_settings');
    }
};
