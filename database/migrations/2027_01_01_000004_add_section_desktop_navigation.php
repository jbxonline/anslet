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
            $table->boolean('show_on_desktop')->default(true);
        });

        DB::table('anslet_sections')->where('show_in_navigation', false)->update(['show_on_desktop' => false]);
    }

    public function down(): void
    {
        Schema::table('anslet_sections', function (Blueprint $table) {
            $table->dropColumn('show_on_desktop');
        });
    }
};
