<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('root_redirect_enabled')->default(true);
            $table->foreignId('root_redirect_section_id')->nullable()->constrained('anslet_sections')->nullOnDelete();
        });

        DB::table('anslet_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_settings');
    }
};
