<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_user_settings', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('theme', 32)->default('default');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_user_settings');
    }
};
