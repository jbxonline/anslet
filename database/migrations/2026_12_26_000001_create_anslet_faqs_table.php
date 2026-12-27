<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('question', 255);
            $table->longText('answer');
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->index(['section_id', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_faqs');
    }
};
