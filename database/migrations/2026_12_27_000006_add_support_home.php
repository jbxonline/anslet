<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_support_home', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('heading')->nullable();
            $table->json('shortcuts')->nullable();
        });

        // Also provides a row to lock when the very first section is added.
        DB::table('anslet_support_home')->insert(['id' => 1]);

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            // MySQL has no filtered indexes. Only Home produces a non-null key.
            Schema::table('anslet_sections', function (Blueprint $table) {
                $table->unsignedTinyInteger('home_key')
                    ->virtualAs("case when type = 'support_home' then 1 end")->unique();
            });
        } else {
            // Blueprint has no filtered index API. Quote the host's prefixed identifiers.
            $grammar = DB::connection()->getQueryGrammar();
            $type = $grammar->wrap('type');
            DB::statement(implode(' ', [
                'create unique index', $grammar->wrapTable('anslet_one_support_home'),
                'on', $grammar->wrapTable('anslet_sections'),
                "($type) where $type = 'support_home'",
            ]));
        }
    }

    public function down(): void
    {
        // Earlier releases cannot hydrate a section with the support_home enum value.
        if (DB::table('anslet_sections')->where('type', 'support_home')->delete()) {
            DB::table('anslet_sections')->where('position', '>', 0)->decrement('position');
        }

        Schema::table('anslet_sections', function (Blueprint $table) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
                $table->dropUnique(['home_key']);
                $table->dropColumn('home_key');
            } else {
                $table->dropIndex(DB::connection()->getTablePrefix().'anslet_one_support_home');
            }
        });
        Schema::dropIfExists('anslet_support_home');
    }
};
