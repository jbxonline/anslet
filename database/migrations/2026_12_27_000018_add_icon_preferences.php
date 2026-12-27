<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anslet_sections', function (Blueprint $table) {
            $table->string('icon', 100)->nullable();
            $table->char('icon_color', 7)->nullable();
        });
        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->char('icon_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->dropColumn('icon_color');
        });
        Schema::table('anslet_sections', function (Blueprint $table) {
            $table->dropColumn(['icon', 'icon_color']);
        });
    }
};
