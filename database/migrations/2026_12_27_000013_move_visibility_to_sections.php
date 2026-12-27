<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array SETTINGS = ['forum' => 'anslet_forum_settings', 'chat' => 'anslet_chat_settings', 'system_feed' => 'anslet_feed_settings'];

    public function up(): void
    {
        Schema::table('anslet_sections', function (Blueprint $table) {
            // Null retains the host's previous access rules until an audience is chosen.
            $table->string('visibility', 16)->nullable();
            $table->json('roles')->nullable();
        });

        foreach (self::SETTINGS as $type => $table) {
            DB::table($table)->eachById(function ($settings) use ($type) {
                // "Public" previously required sign-in. Never publish existing conversations.
                $visibility = match ($settings->visibility) {
                    'public' => 'registered',
                    'private' => json_decode($settings->roles, true) ? 'private' : 'hidden',
                    'host' => null,
                    default => 'hidden',
                };
                DB::table('anslet_sections')->where('id', $settings->section_id)->where('type', $type)
                    ->update(['visibility' => $visibility, 'roles' => $visibility === 'private' ? $settings->roles : null]);
            }, column: 'section_id');

            if ($type === 'chat') {
                Schema::drop($table);
            } else {
                Schema::table($table, fn (Blueprint $settings) => $settings->dropColumn(['visibility', 'roles']));
            }
        }

        DB::table('anslet_sections')->where('is_active', false)->orWhere(function ($query) {
            $query->where('type', 'system_feed')->whereNull('visibility');
        })->update(['visibility' => 'hidden', 'roles' => null]);
        Schema::table('anslet_sections', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }

    public function down(): void
    {
        Schema::table('anslet_sections', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        DB::table('anslet_sections')->where('visibility', 'hidden')->update(['is_active' => false]);
        // Older versions have no role checks for these sections. Fail closed on rollback.
        DB::table('anslet_sections')->whereIn('type', ['support_home', 'faq', 'knowledge_base'])
            ->where('visibility', 'private')->update(['is_active' => false]);

        foreach (self::SETTINGS as $type => $table) {
            $columns = function (Blueprint $settings) use ($type) {
                if ($type === 'chat') {
                    $settings->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
                }
                $settings->string('visibility', 16)->nullable();
                $settings->json('roles')->nullable();
            };
            if ($type === 'chat') {
                Schema::create($table, $columns);
            } else {
                Schema::table($table, $columns);
            }

            DB::table('anslet_sections')->where('type', $type)->eachById(function ($section) use ($type, $table) {
                $values = [
                    'visibility' => match ($section->visibility) {
                        'public', 'registered' => 'public',
                        null => 'host',
                        default => 'private',
                    },
                    'roles' => $section->visibility === 'private' ? ($section->roles ?? '[]') : '[]',
                ];
                if ($type === 'chat') {
                    DB::table($table)->insert(['section_id' => $section->id] + $values);
                } else {
                    DB::table($table)->where('section_id', $section->id)->update($values);
                }
            });
        }

        Schema::table('anslet_sections', fn (Blueprint $table) => $table->dropColumn(['visibility', 'roles']));
    }
};
