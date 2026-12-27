<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_knowledge_base_images', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->text('path');
            $table->longText('data_uri');
        });

        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            // Scout's database driver uses LIKE on each searchable column, including tags.
            $table->text('tags')->nullable();
            $table->date('publish_date')->nullable();
            $table->boolean('published')->default(true);
            $table->char('featured_image_id', 64)->nullable();
            $table->text('inline_images')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->dropColumn(['tags', 'publish_date', 'published', 'featured_image_id', 'inline_images']);
        });

        Schema::dropIfExists('anslet_knowledge_base_images');
    }
};
