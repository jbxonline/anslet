<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_roles', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 16);
            // The optional host package can use integer, UUID or ULID keys.
            $table->string('spatie_role_id', 64)->nullable()->unique();
            $table->string('display_name');
            $table->string('color', 7);
            $table->string('icon', 32);
            $table->timestamps();
        });

        Schema::create('anslet_role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('anslet_roles')->cascadeOnDelete();
            $provider = config('auth.guards.'.config('auth.defaults.guard').'.provider');
            $model = config("auth.providers.$provider.model");
            if (is_subclass_of($model, Model::class)) {
                $table->foreignIdFor($model, 'user_id');
            } else {
                $table->unsignedBigInteger('user_id');
            }
            $table->primary(['role_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anslet_role_user');
        Schema::dropIfExists('anslet_roles');
    }
};
