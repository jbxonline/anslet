<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_knowledge_base_folders', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->char('parent_id', 64)->nullable()->index();
            $table->text('path');
        });

        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->char('folder_id', 64)->nullable()->index();
            $table->string('slug')->nullable();
            $table->text('category')->nullable();
            $table->text('icon')->nullable();
            $table->text('intro')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->dropIndex(['folder_id']);
            $table->dropColumn(['folder_id', 'slug', 'category', 'icon', 'intro']);
        });

        Schema::dropIfExists('anslet_knowledge_base_folders');
    }
};
