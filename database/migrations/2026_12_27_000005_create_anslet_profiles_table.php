<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_profiles', function (Blueprint $table) {
            // Host authentication identifiers can be integers, UUIDs or other strings.
            $table->string('user_id')->primary();
            $table->string('display_name', 100)->nullable();
            $table->string('handle', 30)->nullable()->unique();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_profiles');
    }
};
