<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anslet_ticket_settings', function (Blueprint $table) {
            $table->boolean('email_enabled')->default(false);
            $table->text('sla_message')->nullable();
        });
        Schema::table('anslet_ticket_messages', function (Blueprint $table) {
            $table->char('email_message_hash', 64)->nullable();
            $table->unique(['ticket_id', 'email_message_hash'], 'anslet_ticket_email_unique');
        });
    }

    public function down(): void
    {
        Schema::table('anslet_ticket_messages', function (Blueprint $table) {
            $table->dropUnique('anslet_ticket_email_unique');
            $table->dropColumn('email_message_hash');
        });
        Schema::table('anslet_ticket_settings', function (Blueprint $table) {
            $table->dropColumn(['email_enabled', 'sla_message']);
        });
    }
};
