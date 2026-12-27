<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_knowledge_base_articles', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->index('section_id');
            $table->text('path');
            $table->text('title');
            $table->longText('body');
            $table->longText('markdown');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_knowledge_base_articles');
    }
};
