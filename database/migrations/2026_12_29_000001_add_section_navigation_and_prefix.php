<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anslet_sections', function (Blueprint $table) {
            $table->boolean('show_in_navigation')->default(true);
            $table->string('navigation')->default('full');
            $table->string('prefix', 256)->nullable();
        });

        DB::table('anslet_sections')->where('type', 'documentation')->update(['navigation' => 'collapsed']);
    }

    public function down(): void
    {
        Schema::table('anslet_sections', function (Blueprint $table) {
            $table->dropColumn(['show_in_navigation', 'navigation', 'prefix']);
        });
    }
};
