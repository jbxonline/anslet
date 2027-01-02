<?php

use Anslet\Enums\SectionType;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\ChatMessage;
use Anslet\Models\ForumSettings;
use Anslet\Models\ForumTopic;
use Anslet\Models\Mention;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    Schema::table('users', fn (Blueprint $table) => $table->string('handle')->nullable());
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['alex@example.test']]);
    $this->alex = User::query()->forceCreate(['name' => 'Alex <Staff>', 'handle' => 'alex', 'email' => 'alex@example.test', 'password' => 'unused']);
    $this->lee = User::query()->forceCreate(['name' => 'Lee Jones', 'handle' => '@Lee_2', 'email' => 'lee@example.test', 'password' => 'unused']);
    $this->sam = User::query()->forceCreate(['name' => 'Sam <Smith>', 'handle' => 'sam', 'email' => 'sam@example.test', 'password' => 'unused']);
    $this->chat = Section::add('Lounge', SectionType::Channel);
    $this->chat->update(['visibility' => 'public']);
    $this->forum = Section::add('Feedback', SectionType::Forum);
    $this->forum->update(['visibility' => 'public']);
    $this->forum->forumSettings()->save(new ForumSettings(['allow_user_topics' => true]));
    $this->channel = '/customer/help/lounge';
    $this->topics = '/customer/help/feedback/topics';
    $this->bell = '/customer/help/account/notifications';
    $this->actingAs($this->alex);
});

it('offers only support names and handles in all three composers and checks the requesting account', /** @throws Throwable */ function () {
    $url = $this->channel.'/mentions';
    $this->get($this->channel)->assertOk()->assertSee(url($url));
    $this->get($this->topics.'/create')->assertOk()->assertSee(url('/customer/help/feedback/mentions'));
    $this->post($this->topics, ['title' => 'Question', 'message' => 'Hello'])->assertSessionMissing('errors');
    $this->get($this->topics.'/1')->assertOk()->assertSee(url('/customer/help/feedback/mentions'));
    $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
        ['name' => 'Lee Jones', 'handle' => 'Lee_2'], ['name' => 'Sam <Smith>', 'handle' => 'sam'],
    ]);
    $this->getJson($url.'?query=JoN')->assertExactJson([['name' => 'Lee Jones', 'handle' => 'Lee_2']]);
    $this->getJson('/customer/help/feedback/mentions?query=ee_2')->assertJsonCount(1)->assertJsonPath('0.handle', 'Lee_2');
    $this->getJson($url.'?query=example')->assertExactJson([]);
    $this->getJson($url.'?query[]=bad')->assertUnprocessable();
    Section::add('Articles', SectionType::Faq);
    $this->getJson('/customer/help/articles/mentions')->assertNotFound();
    $this->chat->update(['visibility' => 'hidden']);
    $this->actingAs($this->lee)->getJson($url)->assertForbidden();
    $this->actingAsGuest()->getJson($url)->assertUnauthorized();
    $this->getJson($this->bell)->assertUnauthorized();
    $this->postJson($this->bell.'/1')->assertUnauthorized();
});

it('delivers one alert per other user, leaves it unread through polls and opens the exact chat message', function () {
    $message = 'Hi **@lee_2**, @Lee_2! (@SAM) @alex @unknown';
    $this->postJson($this->channel.'/messages', compact('message'))->assertNoContent();
    /** @var ChatMessage $entry */
    $entry = $this->chat->chatMessages()->sole();
    expect($entry->body)->toBe($message)->and(Mention::query()->count())->toBe(2);
    $item = Mention::query()->where('user_id', $this->lee->getKey())->sole();
    $open = $this->bell.'/'.$item->id;
    $this->getJson($this->bell)->assertExactJson(['unread' => 0]);
    $this->actingAs($this->sam)->post($open)->assertNotFound();
    $this->actingAs($this->lee)->getJson($this->channel.'/messages?after=0')->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, '<strong><span class="mention">@lee_2</span></strong>'));
    $this->get($this->channel)->assertOk()->assertSeeInOrder([
        'aria-label="Notifications, 1 unread"', 'action="'.url($open).'"', 'Alex &lt;Staff&gt;', 'mentioned you in',
        'Lounge', 'aria-label="Open account menu"',
    ], false)->assertDontSee('alex@example.test');
    $this->getJson($this->bell.'?page=1')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('unread', 1)->assertJsonPath('html', fn ($html) => str_contains($html, url($open)));
    expect($item->refresh()->read_at)->toBeNull();
    $this->chat->update(['slug' => 'renamed']);
    $target = '/customer/help/renamed?message='.$entry->id.'#message-'.$entry->id;
    $this->post($open)->assertRedirect($target);
    $read = $item->refresh()->read_at;
    expect($read)->not->toBeNull();
    $this->travel(1)->hour();
    $this->post($open)->assertRedirect($target);
    expect($item->refresh()->read_at->eq($read))->toBeTrue();
    $this->getJson($this->bell)->assertExactJson(['unread' => 0]);
    $this->actingAs($this->sam)->getJson($this->bell)->assertExactJson(['unread' => 1]);
    $entry->delete();
    $this->getJson($this->bell)->assertExactJson(['unread' => 0]);
});

it('ignores emails, longer handles, link targets, escaped mentions and code in Markdown', function () {
    $message = <<<'MD'
    mail@sam or mail@sam.test, @sampler, @sam.other, @sam-new and /@sam.
    [guide](https://example.test/@sam) \@sam `@sam`

    ```
    @sam
    ```
    MD;
    $this->postJson($this->channel.'/messages', compact('message'))->assertNoContent();
    $this->assertDatabaseCount('anslet_mentions', 0);
    $this->get($this->channel)->assertOk()->assertDontSee('<span class="mention">@sam</span>', false)->assertSee('<code>@sam</code>', false);
});

it('renders forum Markdown consistently and only notifies mentions in prose', function () {
    $this->get($this->topics.'/create')->assertSee('data-toolbar="floating"', false);
    $this->post($this->topics, ['title' => 'Hello', 'message' => 'Hello **@sam** and `@lee_2`']);
    /** @var ForumTopic $topic */
    $topic = $this->forum->topics()->sole();
    $url = $this->topics.'/'.$topic->id;
    $message = '[Guide](https://example.test/@lee_2) ![Photo](https://example.test/photo.jpg) *welcome*';
    $this->postJson($url.'/messages', compact('message'))->assertNoContent();
    expect($topic->messages()->latest('id')->first()->body)->toBe($message)
        ->and(Mention::query()->sole()->user_id)->toBe((string) $this->sam->getKey());

    $mention = '<strong><span class="mention">@sam</span></strong>';
    $this->get($url)->assertOk()->assertSee('data-toolbar="floating"', false)
        ->assertSee($mention, false)->assertSee('<code>@lee_2</code>', false)
        ->assertSee('Photo <em>welcome</em>', false)->assertDontSee('photo.jpg');
    $html = $this->getJson($url.'/messages?after=0')->assertOk()->json('html');
    expect($html)->toContain($mention, 'Photo <em>welcome</em>')->not->toContain('photo.jpg');
});

it('links opening posts and replies, hides moderated alerts and keeps other notifications unread', function () {
    $this->post($this->topics, ['title' => 'Launch <day>', 'message' => 'Ready @sam?'])->assertSessionMissing('errors');
    /** @var ForumTopic $topic */
    $topic = $this->forum->topics()->sole();
    $url = $this->topics.'/'.$topic->id;
    $this->postJson($url.'/messages', ['message' => '@sam <script>alert(1)</script>'])->assertNoContent();
    [$first, $second] = Mention::query()->orderBy('id')->get();
    $this->actingAs($this->sam)->get($url)->assertOk()
        ->assertSee('<span class="mention">@sam</span> &lt;script&gt;', false)->assertDontSee('<script>alert(1)', false);
    $this->getJson($this->bell.'?page=1')->assertJsonPath('unread', 2)
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Launch &lt;day&gt;') && ! str_contains($html, 'alert(1)'));
    $this->post($this->bell.'/'.$first->id)->assertRedirect($url.'?message='.$first->forum_message_id.'#message-'.$first->forum_message_id);
    $this->getJson($this->bell)->assertJsonPath('unread', 1);
    $moderate = $url.'/messages/'.$second->forum_message_id.'/moderation';
    $this->actingAs($this->alex)->patch($moderate, ['action' => 'hide'])->assertRedirect();
    $this->actingAs($this->sam)->getJson($this->bell.'?page=1')->assertJsonPath('unread', 0)
        ->assertJsonPath('html', fn ($html) => ! str_contains($html, $this->bell.'/'.$second->id));
    $this->post($this->bell.'/'.$second->id)->assertNotFound();
    expect($second->refresh()->read_at)->toBeNull();
    $this->actingAs($this->alex)->patch($moderate, ['action' => 'restore'])->assertRedirect();
    $this->actingAs($this->sam)->post($this->bell.'/'.$second->id)
        ->assertRedirect($url.'?message='.$second->forum_message_id.'#message-'.$second->forum_message_id);
});

it('checks the recipient role and the host gate for suggestions, direct mentions, the bell and stale clicks', /** @throws Throwable */ function () {
    $team = AnsletRoles::create(['display_name' => 'Testers']);
    $this->chat->update(['visibility' => 'private', 'roles' => [$team->key()]]);
    AnsletRoles::assign($this->lee, $team);
    $url = $this->channel.'/mentions';
    $this->getJson($url)->assertJsonCount(1)->assertJsonPath('0.handle', 'Lee_2');
    $this->postJson($this->channel.'/messages', ['message' => '@sam and @lee_2'])->assertNoContent();
    $item = Mention::query()->sole();
    expect($item->user_id)->toBe((string) $this->lee->getKey());
    $this->actingAs($this->lee)->getJson($url)->assertJsonCount(1)->assertJsonPath('0.handle', 'alex');
    AnsletRoles::remove($this->lee, $team);
    $this->getJson($url)->assertForbidden();
    $this->getJson($this->bell.'?page=1')->assertJsonPath('unread', 0)->assertDontSee('Lounge');
    $this->post($this->bell.'/'.$item->id)->assertNotFound();
    $this->chat->update(['visibility' => 'public']);
    Gate::define('anslet.view-section', fn ($user) => $user->id !== $this->lee->getKey());
    $this->getJson($this->bell)->assertJsonPath('unread', 0);
    $this->post($this->bell.'/'.$item->id)->assertNotFound();
    $this->actingAs($this->alex)->getJson($url)->assertJsonCount(1)->assertJsonPath('0.handle', 'sam');
    $this->postJson($this->channel.'/messages', ['message' => '@lee_2'])->assertNoContent();
    $this->assertDatabaseCount('anslet_mentions', 1);
    expect($item->refresh()->read_at)->toBeNull();
});

it('uses only the configured support identity and honours profile requirements', function () {
    config(['anslet.profile.driver' => 'anslet']);
    $this->getJson($this->channel.'/mentions')->assertForbidden();
    ProfileRecord::query()->create(['user_id' => $this->alex->getKey(), 'display_name' => 'Guide', 'handle' => 'guide']);
    $profile = ProfileRecord::query()->create(['user_id' => $this->sam->getKey(), 'display_name' => 'Tester', 'handle' => 'test_42']);
    $this->getJson($this->channel.'/mentions')->assertExactJson([['name' => 'Tester', 'handle' => 'test_42']]);
    $this->postJson($this->channel.'/messages', ['message' => 'Hi @sam and @lee_2'])->assertNoContent();
    $this->assertDatabaseCount('anslet_mentions', 0);
    $this->postJson($this->channel.'/messages', ['message' => 'Hi @TEST_42'])->assertNoContent();
    $item = Mention::query()->sole();
    $this->actingAs($this->sam)->getJson($this->bell.'?page=1')->assertJsonPath('unread', 1)->assertSee('Guide')->assertDontSee('Alex');
    $profile->update(['display_name' => null]);
    $this->getJson($this->bell.'?page=1')->assertJsonPath('unread', 0)->assertDontSee('Guide');
    $this->post($this->bell.'/'.$item->id)->assertNotFound();
    config(['anslet.profile.required' => false]);
    $this->getJson($this->bell)->assertJsonPath('unread', 1);
});

it('checks private forum memberships in batches with the configured driver', /** @throws Throwable */ function (string $driver) {
    if ($driver === 'spatie') {
        config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
        (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
        $role = Role::create(['name' => 'readers']);
        $key = 'spatie-'.$role->id;
        $this->alex->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs(SpatieUser::query()->findOrFail($this->alex->getKey()));
        SpatieUser::query()->findOrFail($this->sam->getKey())->assignRole($role);
    } else {
        $role = AnsletRoles::create(['display_name' => 'Readers']);
        $key = $role->key();
        AnsletRoles::assign($this->sam, $role);
    }
    $this->forum->update(['visibility' => 'private', 'roles' => [$key]]);
    User::query()->insert(array_map(fn ($i) => [
        'name' => "Other $i", 'handle' => "other_$i", 'email' => "other$i@example.test", 'password' => 'unused',
    ], range(1, 30)));
    DB::enableQueryLog();
    $this->getJson('/customer/help/feedback/mentions')->assertOk()->assertExactJson([['name' => 'Sam <Smith>', 'handle' => 'sam']]);
    expect(count(DB::getQueryLog()))->toBeLessThan(12);
    DB::disableQueryLog();
    $this->post($this->topics, ['title' => 'Private', 'message' => '@lee_2 @sam'])->assertSessionMissing('errors');
    expect(Mention::query()->sole()->user_id)->toBe((string) $this->sam->getKey());
})->with(['custom', 'spatie']);

it('handles mapped host attributes and ignores ambiguous handles', function () {
    config(['anslet.profile.host.handle' => 'nickname']);
    Schema::table('users', fn (Blueprint $table) => $table->string('nickname')->nullable());
    $this->alex->forceFill(['nickname' => 'director'])->save();
    $this->sam->forceFill(['nickname' => 'sam.s'])->save();
    $this->lee->forceFill(['nickname' => 'LEE-02'])->save();
    $this->getJson($this->channel.'/mentions?query=ee-')->assertExactJson([['name' => 'Lee Jones', 'handle' => 'LEE-02']]);
    $this->postJson($this->channel.'/messages', ['message' => 'Hi @lee-02. @SAM.S!'])->assertNoContent();
    $this->assertDatabaseCount('anslet_mentions', 2);
    $this->lee->forceFill(['nickname' => 'SAM.s'])->save();
    $this->postJson($this->channel.'/messages', ['message' => 'Hi @sam.s'])->assertNoContent();
    $this->assertDatabaseCount('anslet_mentions', 2);
});

it('paginates notifications and jumps to an older message in the correct channel', /** @throws Throwable */ function () {
    for ($i = 1; $i <= 11; $i++) {
        $this->postJson($this->channel.'/messages', ['message' => "Hi @sam #$i!"])->assertNoContent();
    }
    $first = Mention::query()->oldest('id')->first();
    $open = $this->bell.'/'.$first->id;
    $this->chat->chatMessages()->createMany(array_fill(0, 50, ['user_id' => $this->alex->getKey(), 'body' => 'Later']));
    $this->actingAs($this->sam)->getJson($this->bell.'?page=1')->assertJsonPath('unread', 11)
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Older') && ! str_contains($html, url($open).'"'));
    $this->getJson($this->bell.'?page=2')->assertJsonPath('html', fn ($html) => str_contains($html, url($open)));
    $this->get($this->channel)->assertDontSeeText('#1!');
    $url = $this->channel.'?message='.$first->chat_message_id;
    $this->post($open)->assertRedirect($url.'#message-'.$first->chat_message_id);
    $this->get($url)->assertOk()->assertSeeText('#1!')->assertSeeText('Newer messages');
    $other = Section::add('Other', SectionType::Channel);
    $other->update(['visibility' => 'public']);
    $this->get('/customer/help/other?message='.$first->chat_message_id)->assertNotFound();
});
