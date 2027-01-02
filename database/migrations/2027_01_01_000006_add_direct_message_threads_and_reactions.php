<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anslet_direct_message_settings', function (Blueprint $table) {
            $table->boolean('allow_reactions')->default(true);
            $table->boolean('allow_replies')->default(true);
        });
        Schema::table('anslet_direct_messages', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('anslet_direct_messages')->cascadeOnDelete();
            $table->index(['parent_id', 'id'], 'anslet_dm_thread');
        });
        Schema::create('anslet_direct_reactions', function (Blueprint $table) {
            $table->foreignId('message_id')->constrained('anslet_direct_messages')->cascadeOnDelete();
            $table->string('user_id');
            // Use ASCII hex so database collations never merge distinct emoji sequences.
            $table->string('reaction', 128);
            $table->primary(['message_id', 'user_id', 'reaction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_direct_reactions');
        Schema::table('anslet_direct_messages', function (Blueprint $table) {
            $table->dropIndex('anslet_dm_thread');
            $table->dropConstrainedForeignId('parent_id');
        });
        Schema::table('anslet_direct_message_settings', function (Blueprint $table) {
            $table->dropColumn(['allow_reactions', 'allow_replies']);
        });
    }
};
