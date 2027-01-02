<?php

use Anslet\Enums\SectionType;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\ChatMessage;
use Anslet\Models\ChatReader;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    Schema::table('users', fn (Blueprint $table) => $table->string('handle')->nullable());
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    $this->admin = User::query()->forceCreate([
        'name' => 'Alex Admin', 'handle' => 'alex', 'email' => 'admin@example.test', 'password' => 'unused',
    ]);
    $this->member = User::query()->forceCreate([
        'name' => 'Lee <Tester>', 'handle' => 'lee', 'email' => 'member@example.test', 'password' => 'unused',
    ]);
    $this->actingAs($this->admin);
    $this->channelDetails = ['name' => 'General', 'slug' => 'general', 'type' => 'channel'];
    $this->channel = '/customer/help/general';
    $this->messages = $this->channel.'/messages';
});

function addChat(array $settings = ['visibility' => 'public'], string $name = 'General'): Section
{
    test()->post(route('anslet.sections.store'), ['name' => $name, 'type' => 'channel'] + $settings)
        ->assertSessionMissing('errors')->assertRedirect(route('anslet.dashboard'));

    return Section::query()->where('name', $name)->sole();
}

it('defaults new channels to admins only and keeps the host gate for unconfigured chats', /** @throws Throwable */ function () {
    $this->get(route('anslet.dashboard'))->assertOk()->assertSeeText('Who can view this section?')
        ->assertSee('name="visibility"', false);
    $this->post(route('anslet.sections.store'), $this->channelDetails)->assertSessionMissing('errors');
    $section = Section::query()->sole();
    expect($section->visibility->value)->toBe('hidden')->and($section->roles)->toBe([]);
    $this->get($this->channel)->assertSeeText('Admins only');
    $legacy = Section::add('Old channel', SectionType::Channel);
    $this->get(route('anslet.sections.edit', $legacy))->assertSee('Keep host access');
    $this->actingAs($this->member)->get('/customer/help/old-channel')->assertForbidden();
    Gate::define('anslet.view-section', fn () => true);
    $this->get('/customer/help/old-channel')->assertOk()->assertSeeText('No messages yet');
    $this->get($this->channel)->assertForbidden();
    $this->postJson($this->messages, ['message' => 'No access'])->assertForbidden();
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $legacy), [
        'name' => 'Old channel', 'slug' => 'old-channel', 'visibility' => 'private',
    ])->assertSessionMissing('errors');
    $this->actingAs($this->member)->get('/customer/help/old-channel')->assertForbidden();
});

it('lets signed-in users exchange messages only in their chosen public channel', function () {
    $section = addChat();
    $other = addChat(name: 'Design');
    $this->actingAsGuest()->get($this->channel)->assertOk()->assertDontSee('id="reply"', false);
    $this->getJson($this->messages.'?after=0')->assertOk();
    $this->postJson($this->messages, ['message' => 'Guest'])->assertUnauthorized();
    $this->actingAs($this->member)->get('/customer/help')->assertRedirect($this->channel);
    $this->get($this->channel)->assertOk()->assertSeeText('Public channel')->assertSeeText('No messages yet')
        ->assertSee('action="'.url($this->messages).'"', false)->assertDontSee('Channel settings');
    $this->get(route('anslet.sections.edit', $section))->assertForbidden();
    $this->put(route('anslet.sections.update', $section), $this->channelDetails)->assertForbidden();
    $body = "Hello <script>alert(1)</script>\nSecond line";
    $this->post($this->messages, ['message' => $body, 'user_id' => $this->admin->getKey(), 'section_id' => $other->id])
        ->assertRedirect($this->channel.'#reply');
    /** @var ChatMessage $first */
    $first = $section->chatMessages()->sole();
    expect($first->user_id)->toBe((string) $this->member->getKey())->and($first->body)->toBe($body);
    $this->actingAs($this->admin)->postJson($this->messages, ['message' => 'Welcome!'])->assertNoContent();
    $this->get($this->channel)->assertOk()->assertSeeInOrder(['Lee <Tester>', '@lee', 'Hello <script>alert(1)</script>', 'Second line', 'Alex Admin', 'Welcome!'])
        ->assertDontSee('No messages yet')->assertDontSee('<Tester>', false)->assertDontSee('<script>alert(1)', false)
        ->assertDontSee($this->member->email);
    $this->getJson($this->messages.'?after='.$first->id)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('more', false)
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Welcome!') && ! str_contains($html, 'Second line'));
    $this->get('/customer/help/design')->assertSeeText('No messages yet')->assertDontSeeText('Welcome!');
    $this->getJson('/customer/help/design/messages?after=0')->assertJsonPath('html', '');
    $this->getJson($this->messages.'?after=0')->assertJsonPath('html', fn ($html) => str_contains($html, "Hello &lt;script&gt;alert(1)&lt;/script&gt;<br>\nSecond line"));
});

it('renders Markdown in live chat and older history while keeping the original source', function () {
    $section = addChat(['visibility' => 'private']);
    $source = <<<'MD'
    **Release** _notes_ and ~~old plans~~
    See the [guide](https://example.test/guide).

    - Run `composer test`
    - Check the results

    > Ready?

    ```php
    echo "<example>";
    ```
    MD;
    $this->get($this->channel)->assertOk()->assertSeeText('Type @ to mention someone')
        ->assertSee('data-toolbar="floating" data-preset="compact"', false)
        ->assertDontSee('data-mode=', false)
        ->assertSee('<textarea id="message" name="message" required', false);
    $this->postJson($this->messages, ['message' => $source])->assertNoContent();
    expect($section->chatMessages()->soleValue('body'))->toBe($source);
    $live = $this->getJson($this->messages.'?after=0')->assertOk()->json('html');
    expect($live)->toContain(
        '<strong>Release</strong> <em>notes</em> and <del>old plans</del><br>',
        '<a href="https://example.test/guide">guide</a>',
        '<li>Run <code>composer test</code></li>', '<blockquote>', '<pre><code class="language-php">', '&lt;example&gt;',
    );
    $this->get($this->channel)->assertOk()->assertSee(trim($live), false);
    $section->chatMessages()->createMany(array_fill(0, 50, ['user_id' => $this->admin->getKey(), 'body' => 'Next']));
    $older = $this->get($this->channel)->assertOk()->viewData('page')->nextPageUrl();
    $this->get($older)->assertOk()->assertSee(trim($live), false);
});

it('escapes HTML, blocks unsafe links and shows image descriptions without embedding images in chat', function () {
    addChat();
    $source = 'Hi <img alt="Test" src="https://example.test/test" onmouseover="alert(1)"> [unsafe](javascript:alert(1)) ![diagram](https://example.test/pixel)';
    $this->actingAs($this->member)->post($this->messages, ['message' => $source])->assertSessionMissing('errors');
    $html = $this->actingAs($this->admin)->getJson($this->messages.'?after=0')->assertOk()->json('html');
    expect($html)->toContain('&lt;img', 'unsafe', 'diagram')->not->toContain('<img', 'javascript:', 'https://example.test/pixel');
    $this->get($this->channel)->assertOk()->assertSee(trim($html), false);
});

it('checks any selected role on the menu, home, history, polls and posts after access changes', /** @throws Throwable */ function () {
    $design = AnsletRoles::create(['display_name' => 'Design']);
    $testers = AnsletRoles::create(['display_name' => 'Beta <Team>']);
    $other = AnsletRoles::create(['display_name' => 'Sales']);
    $section = addChat(['visibility' => 'private', 'roles' => [$design->key(), $testers->key()]]);
    $this->get(route('anslet.sections.edit', $section))->assertSee('Beta <Team>')->assertDontSee('<Team>', false)
        ->assertSee('value="'.$testers->key().'" checked', false)->assertDontSee('value="'.$other->key().'" checked', false);
    addChat(name: 'Everyone');
    $home = Section::add('Start', SectionType::SupportHome);
    $this->put(route('anslet.sections.update', $home), [
        'name' => 'Start', 'slug' => 'start', 'shortcuts' => ['section:'.$section->id],
    ])->assertSessionMissing('errors');
    $this->postJson($this->messages, ['message' => 'A private update'])->assertNoContent();
    Gate::define('anslet.view-section', fn () => true);
    AnsletRoles::assign($this->member, $other);
    $this->actingAs($this->member)->get($this->channel)->assertForbidden();
    $this->get('/customer/help/start')->assertOk()->assertDontSeeText('General')->assertDontSee('title="Unread messages"', false);
    AnsletRoles::assign($this->member, $testers);
    $this->get('/customer/help/start')->assertSeeText('General')->assertSee('aria-label="1 unread message"', false)
        ->assertSee('title="Private channel"', false)->assertSee('title="Public channel"', false);
    $this->get($this->channel)->assertOk()->assertSeeText('Private channel')->assertSeeText('A private update');
    $this->postJson($this->messages, ['message' => 'Thanks'])->assertNoContent();
    $this->getJson($this->messages.'?after=0')->assertOk();
    AnsletRoles::remove($this->member, $testers);
    $this->get($this->channel)->assertForbidden()->assertDontSee('A private update');
    $this->getJson($this->messages.'?after=0')->assertForbidden();
    $this->post($this->messages, ['message' => 'Stale form'])->assertForbidden();
    $this->get('/customer/help/start')->assertDontSeeText('General')->assertDontSee($this->channel);
    $this->assertDatabaseCount('anslet_chat_messages', 2);
});

it('checks the current Spatie guard and membership for private channels', function () {
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $role = Role::create(['name' => 'testers']);
    $other = Role::create(['name' => 'testers', 'guard_name' => 'api']);
    $this->post(route('anslet.sections.store'), $this->channelDetails + [
        'visibility' => 'private', 'roles' => ['spatie-'.$other->id],
    ])->assertSessionHasErrors('roles');
    addChat(['visibility' => 'private', 'roles' => ['spatie-'.$role->id]]);
    $user = SpatieUser::query()->findOrFail($this->member->getKey());
    $this->actingAs($user)->get($this->channel)->assertForbidden();
    $user->assignRole($role);
    $this->postJson($this->messages, ['message' => 'Hello'])->assertNoContent();
    $user->removeRole($role);
    $this->getJson($this->messages.'?after=0')->assertForbidden();
    $this->postJson($this->messages, ['message' => 'Too late'])->assertForbidden();
});

it('applies the host veto on public channel polls without evaluating unrelated sections', function () {
    addChat();
    addChat(name: 'Other');
    $checked = [];
    Gate::define('anslet.view-section', function ($user, Section $section) use (&$checked) {
        $checked[] = $section->slug;

        return true;
    });
    $this->actingAs($this->member)->getJson($this->messages.'?after=0')->assertOk();
    expect($checked)->toBe(['general']);
    Gate::define('anslet.view-section', fn () => false);
    $this->get($this->channel)->assertForbidden();
    $this->getJson($this->messages.'?after=0')->assertForbidden();
    $this->postJson($this->messages, ['message' => 'No'])->assertForbidden();
    $this->actingAs($this->admin)->get($this->channel)->assertOk();
});

it('rejects invalid settings atomically, clears old settings on conversion and protects message history', function () {
    $store = route('anslet.sections.store');
    $this->post($store, $this->channelDetails + ['visibility' => 'host', 'roles' => 'all'])
        ->assertSessionHasErrors(['visibility', 'roles']);
    $this->assertDatabaseCount('anslet_sections', 0);
    $section = addChat();
    $update = route('anslet.sections.update', $section);
    $this->put($update, ['name' => 'Changed', 'visibility' => 'private', 'roles' => ['custom-999']] + $this->channelDetails)
        ->assertSessionHasErrors('roles');
    expect($section->refresh()->name)->toBe('General')->and($section->visibility->value)->toBe('public');
    $this->put($update, ['type' => 'forum'] + $this->channelDetails)->assertSessionMissing('errors');
    expect($section->refresh()->type)->toBe(SectionType::Forum);
    $this->getJson($this->messages.'?after=0')->assertNotFound();
    $this->postJson($this->messages, ['message' => 'Wrong type'])->assertNotFound();
    $this->put($update, $this->channelDetails + ['visibility' => 'private'])->assertSessionMissing('errors');
    $context = $this->get($this->channel)->assertOk()->viewData('context');
    $this->postJson($this->messages, ['message' => 'Saved', 'context' => $context])->assertNoContent();
    $this->put($update, ['type' => 'faq'] + $this->channelDetails)->assertSessionHasErrors('type');
    $this->get(route('anslet.sections.edit', $section))->assertSee('name="type" disabled', false)->assertSee('visibility');
    $this->put($update, $this->channelDetails + ['visibility' => 'public'])->assertSessionMissing('errors');
    $this->getJson($this->messages.'?after=0&context='.$context)->assertConflict();
    $this->postJson($this->messages, ['message' => 'Private draft', 'context' => $context])->assertConflict();
    $this->actingAs($this->member)->get($this->channel)->assertSeeText('Saved');
    $section->update(['visibility' => 'hidden']);
    $this->get($this->channel)->assertForbidden();
    $this->postJson($this->messages, ['message' => 'Hidden'])->assertForbidden();
    $this->actingAs($this->admin)->getJson($this->messages.'?after=0')->assertOk();
    $this->assertDatabaseCount('anslet_chat_messages', 1);
});

it('keeps messages and unread counts behind profile setup and uses the selected identity', function () {
    addChat();
    $this->postJson($this->messages, ['message' => 'History'])->assertNoContent();
    config(['anslet.profile.driver' => 'anslet']);
    $this->actingAs($this->member)->get($this->channel)->assertSeeText('Complete your profile')
        ->assertDontSeeText('History')->assertDontSee('id="reply"', false)->assertDontSee('title="Unread messages"', false);
    $this->getJson($this->messages.'?after=0')->assertForbidden();
    $this->postJson($this->messages, ['message' => 'Before setup'])->assertForbidden();
    $this->put(route('anslet.profile.update'), ['display_name' => 'Sam', 'handle' => 'sam_42'])->assertSessionMissing('errors');
    $this->get($this->channel)->assertSeeText('History')->assertDontSeeText('Alex Admin');
    $this->postJson($this->messages, ['message' => 'Hi'])->assertNoContent();
    config(['anslet.profile.required' => false]);
    $this->actingAs($this->admin)->get($this->channel)->assertSeeText('Not now')
        ->assertSeeText('@sam_42')->assertDontSeeText('Lee <Tester>')->assertSeeText('Hi');
    $this->assertDatabaseCount('anslet_chat_messages', 2);
});

it('validates message content and polling positions before reading or writing messages', function () {
    addChat();
    foreach (['', '   ', "\u{200b}\u{00a0}", str_repeat('a', 5001), []] as $message) {
        $this->postJson($this->messages, compact('message'))->assertUnprocessable()->assertJsonValidationErrors('message');
    }
    foreach (['', '?after=-1', '?after=invalid', '?after[]=1'] as $query) {
        $this->getJson($this->messages.$query)->assertUnprocessable()->assertJsonValidationErrors('after');
    }
    $this->assertDatabaseCount('anslet_chat_messages', 0);
    $this->postJson($this->messages, ['message' => str_repeat('a', 5000)])->assertNoContent();
});

it('paginates stable history and advances each reader only through the last message delivered', function () {
    $section = addChat();
    addChat(name: 'Lobby');
    $lobby = '/customer/help/lobby';
    $section->chatMessages()->createMany(collect(range(1, 52))->map(fn ($i) => [
        'user_id' => $this->admin->getKey(), 'body' => "Message #$i.",
    ]));
    $badge = 'title="Unread messages"';
    $this->get($lobby)->assertDontSee($badge, false);
    $this->actingAs($this->member)->get($lobby)->assertSee('aria-label="52 unread messages"', false);
    $batch = $this->getJson($this->messages.'?after=0')->assertOk()->assertJsonPath('more', true)->json('html');
    expect($batch)->toContain('Message #1.', 'Message #50.')->not->toContain('Message #51.');
    $this->get($lobby)->assertSee('aria-label="2 unread messages"', false);
    $latest = $this->get($this->channel)->assertOk()->assertDontSee($badge, false)->assertDontSeeText('Message #2.')
        ->assertSeeTextInOrder(['Older messages', 'Message #3.', 'Message #52.', 'Send']);
    $older = $latest->viewData('page')->nextPageUrl();
    $this->postJson($this->messages, ['message' => 'My own message'])->assertNoContent();
    $this->get($older)->assertOk()->assertSeeTextInOrder(['Newer messages', 'Message #1.', 'Message #2.'])
        ->assertDontSeeText('Message #3.')->assertDontSee('id="reply"', false);
    expect(ChatReader::query()->sole()->last_read_message_id)->toBe(52);
    $this->get($lobby)->assertDontSee($badge, false);
    $this->actingAs($this->admin)->get($lobby)->assertSee('aria-label="1 unread message"', false);
    $this->getJson($this->messages.'?after=52')->assertJsonPath('more', false)
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'My own message'));
    $this->get($lobby)->assertDontSee($badge, false);
    $this->assertDatabaseCount('anslet_chat_readers', 2);
});
