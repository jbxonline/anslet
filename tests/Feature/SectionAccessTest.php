<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\Anslet;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\ForumTopic;
use Anslet\Models\Section;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->loadLaravelMigrations();
    Schema::table('users', fn (Blueprint $table) => $table->string('handle')->nullable());
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    $this->admin = User::query()->forceCreate([
        'name' => 'Alex', 'handle' => 'alex', 'email' => 'admin@example.test', 'password' => 'unused',
    ]);
    $this->reader = User::query()->forceCreate([
        'name' => 'Sam', 'handle' => 'sam', 'email' => 'sam@example.test', 'password' => 'unused',
    ]);
});

it('applies each supported audience to the menu, entry point and direct links', /** @throws Throwable */ function (SectionType $type) {
    $team = AnsletRoles::create(['display_name' => 'Team']);
    $details = ['name' => 'Support', 'slug' => 'support', 'type' => $type->value];
    $url = '/anslet/support';
    $this->actingAs($this->admin)->get('/anslet/dashboard')->assertOk()
        ->assertSeeInOrder(['Who can view this section?', 'Public', 'Registered users', 'Private', 'Hidden'])
        ->assertSee('value="hidden" selected', false)->assertDontSee('name="is_active"', false);
    if ($type === SectionType::DirectMessages) {
        $this->post(route('anslet.sections.store'), $details + ['visibility' => 'public'])->assertSessionHasErrors('visibility');
        $this->post(route('anslet.sections.store'), $details + ['visibility' => 'registered'])->assertSessionMissing('errors');
        $this->actingAsGuest()->get('/anslet')->assertRedirect('/sign-in');
    } else {
        $this->post(route('anslet.sections.store'), $details + ['visibility' => 'public'])->assertSessionMissing('errors');
        $this->actingAsGuest()->get('/anslet')->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('aria-label="Sections"', false)->assertSeeText('Sign in')
            ->assertDontSee('href="'.route('anslet.dashboard').'"', false)->assertDontSee('name="message"', false);
    }
    $section = Section::query()->sole();
    $edit = route('anslet.sections.update', $section);
    $this->get('/anslet/dashboard')->assertRedirect('/sign-in');
    $this->actingAs($this->admin)->put($edit, $details + ['visibility' => 'registered'])->assertSessionMissing('errors');
    $this->actingAsGuest()->get($url)->assertRedirect('/sign-in');
    $this->getJson($url)->assertUnauthorized();
    $this->actingAs($this->reader)->get($url)->assertOk();

    $this->actingAs($this->admin)->put($edit, $details + ['visibility' => 'private', 'roles' => [$team->key()]])
        ->assertSessionMissing('errors');
    $this->get($edit.'/edit')->assertOk()->assertSee('value="private" selected', false)
        ->assertSee('value="'.$team->key().'" checked', false);
    $this->actingAsGuest()->get($url)->assertRedirect('/sign-in');
    $this->actingAs($this->reader)->get($url)->assertForbidden();
    AnsletRoles::assign($this->reader, $team);
    $this->get('/anslet')->assertRedirect($url);
    $this->get($url)->assertOk();
    AnsletRoles::remove($this->reader, $team);
    $this->get($url)->assertForbidden();

    $this->actingAs($this->admin)->put($edit, $details + ['visibility' => 'hidden', 'roles' => [$team->key()]])
        ->assertSessionMissing('errors');
    expect($section->refresh()->roles)->toBe([]);
    $this->get($url)->assertOk();
    $this->get('/anslet')->assertRedirect('/anslet/dashboard');
    $this->get('/anslet/dashboard')->assertSee('href="'.url($url).'"', false);
    AnsletRoles::assign($this->reader, $team);
    Gate::define('anslet.view-section', fn () => true);
    Gate::define('anslet.read-section', fn () => true);
    $this->actingAs($this->reader)->get($url)->assertForbidden();
    $this->get('/anslet')->assertForbidden();
    $this->actingAsGuest()->get($url)->assertRedirect('/sign-in');
})->with(array_filter(SectionType::cases(), fn ($type) => $type !== SectionType::SupportTickets));

it('allows public history and search without exposing member actions, writing reader records or listing accounts', /** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'host']);
    $this->actingAs($this->admin);
    $store = route('anslet.sections.store');
    $this->post($store, ['name' => 'Forum', 'type' => 'forum', 'visibility' => 'public', 'forum' => ['allow_user_topics' => 1]]);
    $this->post($store, ['name' => 'Chat', 'type' => 'channel', 'visibility' => 'public']);
    $this->post($store, ['name' => 'News', 'type' => 'channel', 'visibility' => 'public',
        'channel' => ['posting' => 'nobody', 'allow_system' => true, 'publishing_key' => 'news', 'allow_replies' => 1, 'allow_reactions' => 1]]);
    $this->post('/anslet/forum/topics', ['title' => 'Discussion', 'message' => 'Forum history']);
    $topic = '/anslet/forum/topics/'.ForumTopic::query()->sole()->id;
    $this->post('/anslet/chat/messages', ['message' => 'Chat history']);
    $thread = '/anslet/news/updates/'.Anslet::alert('news', 'News history')->id;
    $this->post($thread.'/replies', ['message' => 'News reply']);
    $this->post($thread.'/reactions', ['reaction' => 'Like']);

    $this->actingAsGuest()->get('/anslet/forum?query=history')->assertOk()->assertSeeText('Discussion')
        ->assertDontSeeText('New topic')->assertDontSeeText('Following')->assertDontSee('class="status unread"', false);
    $this->get($topic)->assertOk()->assertSeeText('Forum history')->assertSeeText('Alex')
        ->assertDontSee('name="message"', false)->assertDontSee('name="is_subscribed"', false)->assertDontSeeText('Report');
    $this->getJson($topic.'/messages?after=0')->assertOk()->assertJsonPath('open', false);
    $this->get('/anslet/chat')->assertOk()->assertSeeText('Chat history')->assertSeeText('Alex')->assertDontSeeText('admin@example.test');
    $this->getJson('/anslet/chat/messages?after=0')->assertOk();
    $this->get($thread)->assertOk()->assertSeeText('News reply')->assertSeeText('News history')->assertSeeText('👍')
        ->assertDontSee('name="reaction"', false)->assertDontSee('name="message"', false);
    $this->getJson($thread.'/replies?after=0')->assertOk()->assertJsonPath('open', false);
    $this->assertDatabaseCount('anslet_chat_readers', 0);
    $this->assertDatabaseCount('anslet_forum_readers', 0);
    foreach (['/anslet/chat/mentions', '/anslet/forum/mentions', '/anslet/forum/topics/create', '/anslet/forum/topics/reports'] as $url) {
        $this->getJson($url)->assertUnauthorized();
    }
    foreach (['/anslet/chat/messages', '/anslet/forum/topics', $topic.'/messages', $topic.'/messages/1/report', $thread.'/reactions', $thread.'/replies'] as $url) {
        $this->postJson($url, ['message' => 'No', 'reaction' => 'Love'])->assertUnauthorized();
    }
    $this->putJson($topic.'/subscription', ['is_subscribed' => 1])->assertUnauthorized();
    $this->patchJson($topic.'/messages/1/answer', ['accepted' => 1])->assertUnauthorized();
    $this->assertDatabaseCount('anslet_feed_reactions', 1);
    $this->assertDatabaseCount('anslet_forum_messages', 1);
    $this->assertDatabaseCount('anslet_chat_messages', 1);

    Section::query()->update(['visibility' => 'registered']);
    foreach ([$topic, $topic.'/messages?after=0', '/anslet/chat/messages?after=0', $thread, $thread.'/replies?after=0'] as $url) {
        $this->getJson($url)->assertUnauthorized();
    }
});

it('upgrades existing permissions without publishing history and retains the forum and feed options', function () {
    $migration = require __DIR__.'/../../database/migrations/2026_12_27_000013_move_visibility_to_sections.php';
    $channels = require __DIR__.'/../../database/migrations/2026_12_27_000017_unify_channels.php';
    $channels->down();
    $migration->down();
    foreach (['forum', 'chat', 'system_feed', 'faq', 'knowledge_base', 'support_home'] as $type) {
        $ids[$type] = DB::table('anslet_sections')->insertGetId([
            'type' => $type, 'name' => $type, 'slug' => $type, 'is_active' => $type !== 'faq',
        ]);
    }
    DB::table('anslet_forum_settings')->insert([
        'section_id' => $ids['forum'], 'visibility' => 'private', 'roles' => '["custom-12"]', 'allow_user_topics' => true,
    ]);
    DB::table('anslet_chat_settings')->insert(['section_id' => $ids['chat'], 'visibility' => 'public', 'roles' => '[]']);
    DB::table('anslet_feed_settings')->insert([
        'section_id' => $ids['system_feed'], 'visibility' => 'public', 'roles' => '[]', 'channel' => 'news', 'allow_replies' => true,
    ]);
    $migration->up();
    $channels->up();

    expect(Schema::hasColumn('anslet_sections', 'is_active'))->toBeFalse();
    $sections = Section::query()->get()->keyBy('slug');
    expect($sections['forum']->visibility)->toBe(SectionVisibility::Private)
        ->and($sections['forum']->roles)->toBe(['custom-12'])
        ->and($sections['forum']->forumSettings->allow_user_topics)->toBeTrue()
        ->and($sections['chat']->visibility)->toBe(SectionVisibility::Registered)
        ->and($sections['system_feed']->visibility)->toBe(SectionVisibility::Registered)
        ->and($sections['system_feed']->channelSettings->publishing_key)->toBe('news')
        ->and($sections['system_feed']->channelSettings->allow_replies)->toBeTrue()
        ->and($sections['faq']->visibility)->toBe(SectionVisibility::Hidden);
    $this->get('/anslet/chat')->assertRedirect('/sign-in');
    $this->get('/anslet/system_feed')->assertRedirect('/sign-in');
    Gate::define('anslet.read-section', fn () => true);
    $this->actingAs($this->reader)->get('/anslet/faq')->assertForbidden();
    $this->get('/anslet/knowledge_base')->assertOk();
    $this->get('/anslet/support_home')->assertOk();

    $channels->down();
    $migration->down();
    $this->assertDatabaseHas('anslet_chat_settings', ['section_id' => $ids['chat'], 'visibility' => 'public']);
    $this->assertDatabaseHas('anslet_sections', ['id' => $ids['faq'], 'is_active' => false]);
    $migration->up();
    $channels->up();
});

it('honours host restrictions on public sections for guests as well as members', /** @throws Throwable */ function () {
    $section = Section::add('Help', SectionType::Faq, visibility: SectionVisibility::Public);
    Gate::define('anslet.read-section', fn (User $user) => true);
    $this->get('/anslet/help')->assertRedirect('/sign-in');
    $this->actingAs($this->reader)->get('/anslet/help')->assertOk();
    Gate::define('anslet.read-section', fn (?User $user, Section $source) => ! $user && $section->is($source));
    $this->get('/anslet/help')->assertForbidden();
    $this->actingAsGuest()->get('/anslet/help')->assertOk();
});
