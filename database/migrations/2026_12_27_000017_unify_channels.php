<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anslet_channel_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('posting', 16)->default('readers');
            $table->json('posting_roles')->nullable();
            $table->string('publishing_key')->nullable()->unique();
            $table->boolean('allow_system')->default(false);
            $table->boolean('allow_reactions')->default(false);
            $table->boolean('allow_replies')->default(false);
        });

        // Keep update IDs, threads and reactions in place. Human posts point to the
        // original message so mention links and the stored Markdown stay intact.
        if (DB::getDriverName() === 'sqlite') {
            // Adding the constraint inline avoids rebuilding a table with cascading children.
            $grammar = DB::connection()->getQueryGrammar();
            DB::statement(implode(' ', [
                'alter table', $grammar->wrapTable('anslet_feed_entries'),
                'add column', $grammar->wrap('chat_message_id'), 'integer references',
                $grammar->wrapTable('anslet_chat_messages').'(id)', 'on delete cascade',
            ]));
        } else {
            Schema::table('anslet_feed_entries', function (Blueprint $table) {
                $table->foreignId('chat_message_id')->nullable()->constrained('anslet_chat_messages')->cascadeOnDelete();
            });
        }
        Schema::table('anslet_feed_entries', fn (Blueprint $table) => $table->unique('chat_message_id'));
        Schema::table('anslet_chat_readers', fn (Blueprint $table) => $table->unsignedBigInteger('last_read_update_id')->default(0));

        DB::transaction(function () {
            $sections = DB::table('anslet_sections');
            $settings = DB::table('anslet_channel_settings');
            $settings->insertUsing(['section_id'], (clone $sections)->where('type', 'chat')->select('id'));
            $settings->insertUsing(['section_id', 'posting', 'publishing_key', 'allow_system', 'allow_reactions', 'allow_replies'],
                DB::table('anslet_feed_settings')->selectRaw("section_id, 'nobody', channel, true, allow_reactions, allow_replies"));
            $settings->insertUsing(['section_id', 'posting'], (clone $sections)->where('type', 'system_feed')
                ->whereNotIn('id', DB::table('anslet_feed_settings')->select('section_id'))->selectRaw("id, 'nobody'"));
            (clone $sections)->where('type', 'system_feed')->whereNull('visibility')->update(['visibility' => 'hidden']);
            (clone $sections)->whereIn('type', ['chat', 'system_feed'])->update(['type' => 'channel']);

            DB::table('anslet_feed_entries')->insertUsing(['section_id', 'chat_message_id', 'message', 'created_at', 'updated_at'],
                DB::table('anslet_chat_messages')->selectRaw("section_id, id, '', created_at, updated_at")->orderBy('id'));
            $this->mapReadPositions('chat_message_id', 'id');
        });

        Schema::drop('anslet_feed_settings');
    }

    public function down(): void
    {
        // Older versions cannot enforce limited posting, or keep both kinds of post together.
        $chats = DB::table('anslet_channel_settings')->where('posting', 'readers')
            ->where('allow_system', false)->whereNull('publishing_key')
            ->where('allow_reactions', false)->where('allow_replies', false)->select('section_id');
        $feeds = DB::table('anslet_channel_settings')->where('posting', 'nobody')->where('allow_system', true)
            ->whereNotNull('publishing_key')->select('section_id');
        $placeholders = DB::table('anslet_channel_settings')->where('posting', 'nobody')->where('allow_system', false)
            ->whereNull('publishing_key')->where('allow_reactions', false)->where('allow_replies', false)->select('section_id');
        $humanPosts = DB::table('anslet_feed_entries')->whereNotNull('chat_message_id');
        if (DB::table('anslet_sections')->where('type', 'channel')->whereNotIn('id', $chats)->whereNotIn('id', $feeds)->whereNotIn('id', $placeholders)->exists()
            || (clone $humanPosts)->whereNotIn('section_id', $chats)->exists()
            || DB::table('anslet_feed_entries')->whereNull('chat_message_id')->whereNotIn('section_id', $feeds)->exists()
            || DB::table('anslet_feed_replies')->whereIn('entry_id', (clone $humanPosts)->select('id'))->exists()
            || DB::table('anslet_feed_reactions')->whereIn('entry_id', (clone $humanPosts)->select('id'))->exists()) {
            throw new RuntimeException('The previous version cannot represent these channels. Resolve mixed history, posting restrictions and chat interactions before rollback.');
        }

        Schema::create('anslet_feed_settings', function (Blueprint $table) {
            $table->foreignId('section_id')->primary()->constrained('anslet_sections')->cascadeOnDelete();
            $table->string('channel')->unique();
            $table->boolean('allow_reactions')->default(false);
            $table->boolean('allow_replies')->default(false);
        });
        DB::table('anslet_feed_settings')->insertUsing(['section_id', 'channel', 'allow_reactions', 'allow_replies'],
            DB::table('anslet_channel_settings')->whereIn('section_id', $feeds)->select('section_id', 'publishing_key', 'allow_reactions', 'allow_replies'));
        DB::table('anslet_sections')->whereIn('id', $feeds)->orWhereIn('id', $placeholders)->update(['type' => 'system_feed']);
        DB::table('anslet_sections')->whereIn('id', $chats)->update(['type' => 'chat']);
        $this->mapReadPositions('id', 'chat_message_id');
        DB::table('anslet_chat_readers')->whereIn('section_id', $feeds)->delete();
        $humanPosts->delete();
        Schema::table('anslet_feed_entries', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['chat_message_id']);
            }
            $table->dropUnique(['chat_message_id']);
            $table->dropColumn('chat_message_id');
        });
        Schema::table('anslet_chat_readers', fn (Blueprint $table) => $table->dropColumn('last_read_update_id'));
        Schema::drop('anslet_channel_settings');
    }

    private function mapReadPositions(string $from, string $to): void
    {
        $position = DB::table('anslet_feed_entries')->select($to)
            ->whereColumn($from, 'anslet_chat_readers.last_read_message_id')
            ->whereColumn('section_id', 'anslet_chat_readers.section_id');
        DB::table('anslet_chat_readers')->update(['last_read_message_id' => DB::raw('coalesce(('.$position->toSql().'), 0)')]);
    }
};
