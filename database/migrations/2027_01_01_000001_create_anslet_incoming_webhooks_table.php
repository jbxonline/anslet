<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_incoming_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_channel_settings', 'section_id')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('icon', 100)->nullable();
            $table->string('icon_color', 7)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Keep the sender shown on a post even after its webhook is edited or revoked.
        Schema::table('anslet_feed_entries', fn (Blueprint $table) => $table->json('webhook_sender')->nullable());
    }

    public function down(): void
    {
        Schema::table('anslet_feed_entries', fn (Blueprint $table) => $table->dropColumn('webhook_sender'));
        Schema::drop('anslet_incoming_webhooks');
    }
};
