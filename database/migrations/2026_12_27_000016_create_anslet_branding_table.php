<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_branding', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('app_title', 100)->default('Anslet');
            $table->char('primary_light', 7)->default('#5746dc');
            $table->char('primary_dark', 7)->default('#6857e5');
            $table->char('accent_light', 7)->default('#5746dc');
            $table->char('accent_dark', 7)->default('#b6abff');
            $table->uuid('logo_id')->nullable();
            $table->string('logo_type')->nullable();
            $table->mediumText('logo_data')->nullable();
        });

        DB::table('anslet_branding')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_branding');
    }
};
