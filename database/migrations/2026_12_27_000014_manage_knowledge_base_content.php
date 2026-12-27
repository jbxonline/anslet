<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_knowledge_base_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->json('author_roles');
        });

        // Existing snapshots remain readable. A display byline is never proof of ownership.
        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->string('created_by')->nullable();
            $table->string('storage_disk')->nullable();
            $table->string('storage_path')->nullable();
            $table->string('intro_path')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('anslet_knowledge_base_articles')->whereNotNull('storage_path')->exists()) {
            throw new RuntimeException('Move knowledge base content to database storage before rolling back.');
        }

        if (DB::table('anslet_knowledge_base_articles')->where('published', false)->exists()) {
            throw new RuntimeException('Resolve knowledge base drafts before rolling back. Older versions would expose drafts.');
        }

        Schema::table('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->dropColumn(['created_by', 'storage_disk', 'storage_path', 'intro_path']);
        });
        Schema::dropIfExists('anslet_knowledge_base_settings');
    }
};
