<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('anslet_feed_replies', 'message') && ! Schema::hasColumn('anslet_feed_replies', 'body')) {
            Schema::table('anslet_feed_replies', fn (Blueprint $table) => $table->renameColumn('message', 'body'));
        }
    }

    public function down(): void
    {
        // Fresh installations already use body in the original create migration.
    }
};
