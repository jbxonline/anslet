<?php

use Anslet\Enums\SectionType;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\ForumMessage;
use Anslet\Models\ForumReader;
use Anslet\Models\ForumReport;
use Anslet\Models\ForumTopic;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

pest()->use(WithCustomPath::class);

const TEST_FORUM_DETAILS = ['name' => 'Feedback', 'slug' => 'feedback', 'type' => 'forum'];

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
    $this->loadLaravelMigrations();
    Schema::table('users', fn (Blueprint $table) => $table->string('handle')->nullable());
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    $this->admin = User::query()->forceCreate([
        'name' => 'Alex Admin', 'handle' => 'alex', 'email' => 'admin@example.test', 'password' => 'unused',
    ]);
    $this->member = User::query()->forceCreate([
        'name' => 'Morgan Lee', 'handle' => 'morgan', 'email' => 'member@example.test', 'password' => 'unused',
    ]);
    $this->actingAs($this->admin);
    $this->forum = '/customer/help/feedback';
    $this->topics = $this->forum.'/topics';
    $this->openingPost = ['title' => 'How do you use tags?', 'message' => 'Looking for ideas.'];
});

function addForum(array $settings = ['visibility' => 'public', 'forum' => ['allow_user_topics' => 1]]): Section
{
    test()->post(route('anslet.sections.store'), TEST_FORUM_DETAILS + $settings)
        ->assertSessionMissing('errors')->assertRedirect(route('anslet.dashboard'));

    return Section::query()->where('slug', 'feedback')->sole();
}

it('opens public forums to guests and signed-in users, honours a host veto and keeps other sections private', /** @throws Throwable */ function () {
    $section = addForum();
    Section::add('Staff only', SectionType::Channel);
    $this->actingAsGuest()->get($this->forum)->assertOk()->assertDontSeeText('New topic');
    $this->postJson($this->topics, $this->openingPost)->assertUnauthorized();
    $this->actingAs($this->member)->get('/customer/help')->assertRedirect($this->forum);
    $this->get($this->forum)->assertOk()->assertSeeText('Public forum')->assertSeeText('New topic')
        ->assertDontSeeText('Staff only')->assertDontSeeText('Anslet Dashboard');
    $this->get(route('anslet.sections.edit', $section))->assertForbidden();
    Gate::define('anslet.view-section', fn () => false);
    $this->get($this->forum)->assertForbidden();
    $this->post($this->topics, $this->openingPost)->assertForbidden();
    $this->actingAs($this->admin)->get($this->forum)->assertOk();
});

it('restricts private forums, navigation, shortcuts, history and polling to current role members', /** @throws Throwable */ function () {
    Gate::define('anslet.view-section', fn () => true);
    $first = AnsletRoles::create(['display_name' => 'Design']);
    $second = AnsletRoles::create(['display_name' => 'Beta <Testers>']);
    $other = AnsletRoles::create(['display_name' => 'Sales']);
    $this->get(route('anslet.dashboard'))->assertOk()->assertSeeText('Forum settings')
        ->assertSee('Beta <Testers>')->assertDontSee('Beta <Testers>', false)->assertDontSee('/ops/support/roles');
    $section = addForum(['visibility' => 'private', 'roles' => [$first->key(), $second->key()], 'forum' => ['allow_user_topics' => 1]]);
    $this->get(route('anslet.sections.edit', $section))->assertOk()
        ->assertSee('value="'.$second->key().'" checked', false)->assertDontSee('value="'.$other->key().'" checked', false);
    $home = Section::add('Start', SectionType::SupportHome);
    Section::add('Public chat', SectionType::Channel);
    $this->put(route('anslet.sections.update', $home), [
        'name' => 'Start', 'slug' => 'start', 'shortcuts' => ['section:'.$section->id],
    ])->assertSessionMissing('errors');
    $this->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $url = $this->topics.'/'.ForumTopic::query()->sole()->id;
    AnsletRoles::assign($this->member, $other);
    $this->actingAs($this->member)->get($this->forum)->assertForbidden();
    AnsletRoles::assign($this->member, $second);
    $this->get('/customer/help/start')->assertOk()->assertSeeText('Feedback');
    $this->get($url)->assertOk()->assertSeeText('Private forum')->assertSeeText('Looking for ideas.');
    $this->getJson($url.'/messages?after=0')->assertOk()->assertJsonPath('open', true);
    AnsletRoles::remove($this->member, $second);
    $this->getJson($url.'/messages?after=0')->assertForbidden();
    $this->postJson($url.'/messages', ['message' => 'Stale chat'])->assertForbidden();
    $this->get('/customer/help/start')->assertOk()->assertDontSeeText('Feedback')->assertDontSee($this->forum);
    foreach ([$this->forum, $this->topics.'/create', $url, $url.'/messages?after=0'] as $path) {
        $this->get($path)->assertForbidden()->assertDontSee('Looking for ideas.');
    }
    $this->post($this->topics, $this->openingPost)->assertForbidden();
    $this->post($url.'/messages', ['message' => 'Too late'])->assertForbidden();
    $this->assertDatabaseCount('anslet_forum_messages', 1);
});

it('checks only the current forum on each chat poll and still respects the host gate', /** @throws Throwable */ function () {
    $section = addForum();
    Section::add('Other forum', SectionType::Forum);
    Section::add('Other chat', SectionType::Channel);
    $this->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $messages = route('anslet.topics.messages', [$section, ForumTopic::query()->sole()]);
    $checked = [];
    Gate::define('anslet.view-section', function ($user, Section $section) use (&$checked) {
        $checked[] = $section->slug;

        return true;
    });
    $this->actingAs($this->member)->getJson($messages.'?after=0')->assertOk();
    expect($checked)->toBe(['feedback']);
    Gate::define('anslet.view-section', fn () => false);
    $this->getJson($messages.'?after=0')->assertForbidden();
    $this->postJson($messages, ['message' => 'Stale chat'])->assertForbidden();
});

it('uses live Spatie role IDs and never matches the same ID under a different driver or guard', /** @throws Throwable */ function () {
    $custom = AnsletRoles::create(['display_name' => 'Testers']);
    AnsletRoles::assign($this->member, $custom);
    config(['anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $role = Role::create(['name' => 'testers']);
    $other = Role::create(['name' => 'api-only', 'guard_name' => 'api']);
    $this->get(route('anslet.dashboard'))->assertSeeText('testers')->assertDontSeeText('api-only');
    $this->post(route('anslet.sections.store'), TEST_FORUM_DETAILS + [
        'visibility' => 'private', 'roles' => ['spatie-'.$other->id],
    ])->assertSessionHasErrors('roles');
    addForum(['visibility' => 'private', 'roles' => ['spatie-'.$role->id]]);
    $user = SpatieUser::query()->findOrFail($this->member->getKey());
    $this->actingAs($user)->get($this->forum)->assertForbidden();
    $user->assignRole($role);
    $role->update(['name' => 'renamed']);
    $this->get($this->forum)->assertOk();
    $user->removeRole($role);
    $this->get($this->forum)->assertForbidden();
    config(['anslet.roles.driver' => 'custom']);
    $this->get($this->forum)->assertForbidden();
});

it('saves audience changes atomically, limits empty private forums to admins and drops settings on conversion', function () {
    $this->post(route('anslet.sections.store'), TEST_FORUM_DETAILS + [
        'visibility' => 'invalid', 'forum' => ['allow_user_topics' => 'yes'], 'roles' => 'wrong',
    ])->assertSessionHasErrors(['visibility', 'roles', 'forum.allow_user_topics']);
    $this->assertDatabaseCount('anslet_sections', 0);
    $section = addForum();
    $url = route('anslet.sections.update', $section);
    $this->put($url, ['name' => 'Renamed', 'visibility' => 'private', 'roles' => ['custom-12']] + TEST_FORUM_DETAILS)
        ->assertSessionHasErrors('roles');
    expect($section->refresh()->name)->toBe('Feedback')->and($section->visibility->value)->toBe('public');
    $this->put($url, TEST_FORUM_DETAILS + ['visibility' => 'private'])->assertSessionMissing('errors');
    $this->get($this->forum)->assertOk()->assertSeeText('Admins only');
    Gate::define('anslet.view-section', fn () => true);
    $this->actingAs($this->member)->get($this->forum)->assertForbidden();
    $this->actingAs($this->admin)->put($url, ['type' => 'faq'] + TEST_FORUM_DETAILS)->assertSessionMissing('errors');
    $this->assertDatabaseCount('anslet_forum_settings', 0);
    $this->post($this->topics, $this->openingPost)->assertNotFound();
    $this->put($url, TEST_FORUM_DETAILS + ['visibility' => 'public'])->assertSessionMissing('errors');
    $this->actingAs($this->member)->get($this->forum)->assertOk();
});

it('starts a topic with its first message, escapes authors and messages and orders by recent activity', function () {
    $section = addForum();
    $this->actingAs($this->member)->get($this->topics.'/create')->assertOk()
        ->assertSeeText('Opening message')->assertDontSee('is_read_only')->assertDontSee('is_archived');
    $this->post($this->topics, [
        'title' => 'Welcome <script>', 'message' => '<b>First</b>', 'user_id' => $this->admin->getKey(), 'section_id' => 100,
    ])->assertRedirect($this->topics.'/1');
    /** @var ForumTopic $topic */
    $topic = $section->topics()->sole();
    /** @var ForumMessage $first */
    $first = $topic->messages()->sole();
    expect($first->user_id)->toBe((string) $this->member->getKey());
    $url = route('anslet.topics.show', [$section, $topic]);
    $this->get($url)->assertOk()->assertSee('Welcome <script>')->assertSee('<b>First</b>')->assertDontSee('<b>First</b>', false);
    $this->actingAs($this->admin)->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $this->get($this->forum)->assertOk()->assertSeeTextInOrder(['How do you use tags?', 'Welcome <script>', 'Morgan Lee']);
    $this->post($url.'/messages', ['message' => 'Second reply', 'user_id' => $this->member->getKey()])->assertRedirect($url.'#reply');
    $this->member->forceFill(['name' => 'Morgan <Support>'])->save();
    $this->actingAs($this->member)->postJson($url.'/messages', ['message' => 'Third <img onmouseover="alert(1)" alt="Test" src="https://example.test/test">'])->assertNoContent();
    $this->get($url)->assertOk()->assertSeeTextInOrder(['Morgan <Support>', 'First', 'Alex Admin', '@alex', 'Second reply', 'Third'])
        ->assertDontSee('<img onmouseover="alert(1)" alt="Test" src="https://example.test/test">', false)->assertDontSee($this->admin->email);
    $this->get($this->forum)->assertSeeTextInOrder(['Welcome <script>', '2 replies', 'How do you use tags?']);
    $json = $this->getJson($url.'/messages?after='.$first->id)->assertOk()->assertJsonPath('open', true);
    expect($json->json('html'))->toContain('Second reply', 'Third &lt;img', '@morgan')
        ->not->toContain('First', 'Looking for ideas.', '<img onmouseover', $this->admin->email);
    $this->getJson($url.'/messages?after=100')->assertJsonPath('html', '');
});

it('keeps creation and moderation permissions separate from replying', function () {
    $section = addForum();
    $this->actingAs($this->member)->get($this->topics.'/create')->assertOk();
    foreach (['is_read_only', 'is_archived'] as $flag) {
        $this->post($this->topics, $this->openingPost + [$flag => 1])->assertForbidden();
    }
    $this->actingAs($this->admin)->put(route('anslet.sections.update', $section), TEST_FORUM_DETAILS + [
        'visibility' => 'public', 'forum' => ['allow_user_topics' => '0'],
    ])->assertSessionMissing('errors');
    $this->get($this->topics.'/create')->assertOk()->assertSeeText('Read-only')->assertSeeText('Archive topic');
    $this->post($this->topics, $this->openingPost)->assertRedirect($this->topics.'/1');
    $url = $this->topics.'/1';
    $this->actingAs($this->member)->get($this->forum)->assertDontSeeText('New topic');
    $this->get($this->topics.'/create')->assertForbidden();
    $this->post($this->topics, $this->openingPost)->assertForbidden();
    $this->get($url)->assertOk()->assertDontSeeText('Archive topic')->assertDontSeeText('Make read-only');
    $this->patch($url, ['is_archived' => 1])->assertForbidden();
    $this->patch($url, ['is_read_only' => 1])->assertForbidden();
    $this->postJson($url.'/messages', ['message' => 'Still open'])->assertNoContent();
    $this->assertDatabaseCount('anslet_forum_topics', 1);
});

it('keeps read-only and archived history accessible and restores the previous reply policy', function () {
    $section = addForum();
    $this->post($this->topics, $this->openingPost + ['is_read_only' => 1])->assertSessionMissing('errors');
    $url = $this->topics.'/'.ForumTopic::query()->sole()->id;
    $this->get($this->forum)->assertSeeText('Read-only');
    $this->get($url)->assertSeeText('Allow replies')->assertDontSee('id="reply"', false);
    $this->post($url.'/messages', ['message' => 'Admin'])->assertForbidden();
    $this->actingAs($this->member)->get($url)->assertSeeText('Looking for ideas.')->assertSeeText('Replies are closed.');
    $this->postJson($url.'/messages', ['message' => 'No'])->assertForbidden();
    $this->actingAs($this->admin)->patch($url, ['is_archived' => 1])->assertRedirect($url);
    $this->get($url)->assertSeeText('Restore topic');
    $this->put(route('anslet.sections.update', $section), ['type' => 'channel'] + TEST_FORUM_DETAILS)->assertSessionHasErrors('type');
    $this->get(route('anslet.sections.edit', $section))->assertSee('name="type" disabled', false);
    $this->actingAs($this->member)->get($this->forum)->assertDontSeeText($this->openingPost['title']);
    $this->get($this->forum.'?archived=1')->assertSeeText($this->openingPost['title']);
    $this->get($url)->assertSeeText('This topic is archived.')->assertSeeText('Looking for ideas.');
    $this->actingAs($this->admin)->patch($url, ['is_archived' => 0])->assertRedirect($url);
    $this->get($url)->assertSeeText('This topic is read-only.');
    $this->patch($url, ['is_read_only' => 0])->assertRedirect($url);
    $this->actingAs($this->member)->get($url)->assertSeeText('Send');
    $this->actingAs($this->admin)->patch($url, ['is_archived' => 1])->assertRedirect($url);
    $this->actingAs($this->member)->getJson($url.'/messages?after=0')->assertJsonPath('open', false);
    $this->post($url.'/messages', ['message' => 'Stale reply'])->assertForbidden();
    $this->actingAs($this->admin)->patch($url, ['is_archived' => 0])->assertRedirect($url);
    $this->actingAs($this->member)->postJson($url.'/messages', ['message' => 'Now open'])->assertNoContent();
    $this->actingAs($this->admin)->post($this->topics, [
        'title' => 'Already archived', 'is_archived' => 1, 'message' => 'For reference.',
    ])->assertSessionMissing('errors');
    $this->get($this->forum)->assertDontSeeText('Already archived');
    $this->get($this->forum.'?archived=1')->assertSeeText('Already archived');
    $this->assertDatabaseCount('anslet_forum_messages', 3);
});

it('scopes every topic action to an active forum and prevents bypassing profile setup', /** @throws Throwable */ function () {
    $section = addForum();
    $this->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $topic = ForumTopic::query()->sole();
    $url = $this->topics.'/'.$topic->id;
    foreach ([SectionType::Forum, SectionType::Channel] as $type) {
        $other = Section::add('Another '.$type->label(), $type);
        $wrong = route('anslet.topics.show', [$other, $topic]);
        $this->get($wrong)->assertNotFound();
        $this->getJson($wrong.'/messages?after=0')->assertNotFound();
        $this->post($wrong.'/messages', ['message' => 'Other'])->assertNotFound();
        $this->patch($wrong, ['is_archived' => 1])->assertNotFound();
    }
    config(['anslet.profile.driver' => 'anslet']);
    $this->get($this->forum)->assertSeeText('Complete your profile')->assertDontSeeText($topic->title);
    $this->get($url)->assertRedirect($this->forum);
    $this->get($this->topics.'/create')->assertRedirect($this->forum);
    $this->getJson($url.'/messages?after=0')->assertForbidden();
    $this->post($url.'/messages', ['message' => 'Hidden'])->assertForbidden();
    $this->post($this->topics, $this->openingPost)->assertForbidden();
    $this->patch($url, ['is_archived' => 1])->assertForbidden();
    $this->put(route('anslet.profile.update'), ['display_name' => 'Support', 'handle' => 'help'])->assertSessionMissing('errors');
    config(['anslet.profile.required' => false]);
    $this->actingAs($this->member)->get($url)->assertOk()->assertSeeText('@help')->assertDontSeeText('Alex Admin');
    $section->update(['visibility' => 'hidden']);
    $this->get($url)->assertForbidden();
    $this->post($url.'/messages', ['message' => 'Hidden'])->assertForbidden();
    $this->patch($url, ['is_archived' => 1])->assertForbidden();
    $this->post($this->topics, $this->openingPost)->assertForbidden();
    $this->actingAs($this->admin)->get($url)->assertOk();
    $this->assertDatabaseCount('anslet_forum_messages', 1);
});

it('rejects invalid titles, messages and moderation flags without partial writes', function () {
    addForum();
    foreach ([
        ['title' => "Bad\nTitle", 'message' => '  '],
        ['title' => str_repeat('a', 161), 'message' => str_repeat('b', 5001)],
        ['title' => [], 'message' => []],
        ['title' => "\u{200b}", 'message' => "\u{00a0}"],
    ] as $input) {
        $this->from($this->topics.'/create')->post($this->topics, $input)->assertSessionHasErrors(['title', 'message']);
        $this->get($this->topics.'/create')->assertOk()->assertSee('aria-invalid="true"', false);
    }
    $this->assertDatabaseCount('anslet_forum_topics', 0);
    $this->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $url = $this->topics.'/'.ForumTopic::query()->sole()->id;
    $this->patch($url, ['is_archived' => 'true'])->assertSessionHasErrors('is_archived');
    $this->postJson($url.'/messages', ['message' => ' '])->assertUnprocessable();
    $this->postJson($url.'/messages', ['message' => []])->assertUnprocessable();
    $this->getJson($url.'/messages?after=-1')->assertUnprocessable();
    $this->assertDatabaseCount('anslet_forum_messages', 1);
});

it('opens at the latest messages and pages backwards without shifting when replies arrive', function () {
    addForum();
    $this->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $topic = ForumTopic::query()->sole();
    $topic->messages()->createMany(collect(range(1, 50))->map(fn ($i) => [
        'user_id' => $this->admin->getKey(), 'body' => "Reply #$i.",
    ]));
    $url = $this->topics.'/'.$topic->id;
    $latest = $this->get($url)->assertOk()->assertDontSeeText('Looking for ideas.')
        ->assertSeeTextInOrder(['Older messages', 'Reply #1.', 'Reply #50.', 'Send']);
    $older = $latest->viewData('page')->nextPageUrl();
    $this->postJson($url.'/messages', ['message' => 'Next'])->assertNoContent();
    $this->get($older)->assertOk()->assertSeeText('Newer messages')->assertSeeText('Looking for ideas.')
        ->assertDontSeeText('Reply #1.')->assertDontSee('id="reply"', false);
    expect(ForumMessage::query()->count())->toBe(52);
});

it('keeps follow preferences and unread progress per reader, including polling and old pages', function () {
    addForum();
    $this->post($this->topics, $this->openingPost);
    $topic = ForumTopic::query()->sole();
    $url = $this->topics.'/'.$topic->id;
    $follow = $url.'/subscription';
    $this->get($this->forum)->assertDontSeeText('1 unread');
    $this->actingAs($this->member)->get($this->forum)->assertSeeText('1 unread');
    $this->get($url)->assertOk()->assertSeeText('Follow');
    $this->put($follow, ['is_subscribed' => 1, 'user_id' => $this->admin->getKey()])->assertRedirect($url);
    $this->get($url)->assertSeeText('Unfollow');
    $this->get($this->forum)->assertDontSeeText('1 unread');
    $this->actingAs($this->admin)->get($this->forum.'?following=1')->assertDontSeeText($topic->title);
    $this->post($this->topics, ['title' => 'Another topic', 'message' => 'Another post']);
    $topic->messages()->createMany(collect(range(1, 52))->map(fn ($i) => [
        'user_id' => $this->admin->getKey(), 'body' => "Followed reply $i",
    ]));
    $badge = 'title="Followed topics with unread messages"';
    $this->actingAs($this->member)->get($this->forum.'?following=1')->assertOk()->assertSeeText($topic->title)
        ->assertSeeText('52 unread')->assertSee($badge, false)->assertDontSeeText('Another topic');
    $this->getJson($url.'/messages?after=1')->assertOk()->assertJsonPath('open', true);
    $this->get($this->forum.'?following=1')->assertSeeText('2 unread');
    $latest = $this->get($url)->assertOk()->assertDontSee($badge, false);
    $this->get($latest->viewData('page')->nextPageUrl())->assertOk();
    expect(ForumReader::query()->sole()->last_read_message_id)->toBe($topic->messages()->max('id'));
    $this->postJson($url.'/messages', ['message' => 'My own reply'])->assertNoContent();
    $this->get($this->forum.'?following=1')->assertDontSeeText('1 unread');
    $this->actingAs($this->admin)->get($this->forum)->assertSeeText('1 unread')->assertDontSee($badge, false);
    $this->actingAs($this->member)->put($follow, ['is_subscribed' => 0])->assertRedirect($url);
    $this->get($this->forum.'?following=1')->assertSeeText('No followed topics yet');
    $this->assertDatabaseCount('anslet_forum_readers', 1);
});

it('pins active topics ahead of new activity and restricts both pin controls to admins', function () {
    addForum();
    $this->post($this->topics, $this->openingPost + ['is_pinned' => 1])->assertSessionMissing('errors');
    $topic = ForumTopic::query()->sole();
    $url = $this->topics.'/'.$topic->id;
    $this->get($url)->assertSeeText('Unpin topic');
    $this->actingAs($this->member)->post($this->topics, $this->openingPost + ['is_pinned' => true])->assertForbidden();
    $this->patch($url, ['is_pinned' => 0])->assertForbidden();
    $this->post($this->topics, ['title' => 'More recent', 'message' => 'Hello'])->assertSessionMissing('errors');
    $this->get($this->forum)->assertSeeTextInOrder(['Pinned', $topic->title, 'More recent']);
    $this->actingAs($this->admin)->patch($url, ['is_archived' => 1])->assertRedirect();
    $this->get($this->forum)->assertDontSeeText($topic->title);
    $this->get($this->forum.'?archived=1')->assertSeeText($topic->title)->assertDontSeeText('Pinned');
    $this->patch($url, ['is_archived' => 0])->assertRedirect();
    $this->patch($url, ['is_pinned' => 0])->assertRedirect();
    $this->get($this->forum)->assertSeeTextInOrder(['More recent', $topic->title]);
    $this->patch($url, ['is_pinned' => 1])->assertRedirect();
    $this->get($this->forum)->assertSeeTextInOrder([$topic->title, 'More recent']);
});

it('lets the starter and admins select, replace and remove one visible reply as the answer', function () {
    addForum();
    $this->actingAs($this->member)->post($this->topics, $this->openingPost);
    $topic = ForumTopic::query()->sole();
    $url = $this->topics.'/'.$topic->id;
    $answers = $url.'/messages/';
    $this->patch($answers.$topic->openingMessage->id.'/answer', ['accepted' => 1])->assertUnprocessable();
    $this->actingAs($this->admin)->post($url.'/messages', ['message' => 'First answer']);
    $first = $topic->messages()->max('id');
    $this->post($url.'/messages', ['message' => 'Better <answer>']);
    $second = $topic->messages()->max('id');
    $other = User::query()->forceCreate(['name' => 'Reader', 'handle' => 'reader', 'email' => 'reader@example.test', 'password' => 'unused']);
    $this->actingAs($other)->patch($answers.$first.'/answer', ['accepted' => 1])->assertForbidden();
    $this->actingAs($this->member)->get($url)->assertSeeText('Accept answer');
    $this->patch($answers.$first.'/answer', ['accepted' => 1])->assertRedirect($url);
    $this->get($this->forum)->assertSeeText('Solved');
    $this->actingAs($this->admin)->patch($answers.$second.'/answer', ['accepted' => 1])->assertRedirect($url);
    $this->actingAs($this->member)->patch($answers.$first.'/answer', ['accepted' => 0])->assertRedirect($url);
    expect($topic->refresh()->accepted_message_id)->toBe($second);
    $this->get($url)->assertSeeTextInOrder(['Accepted answer', 'Better <answer>', 'View answer', 'Looking for ideas.'])
        ->assertDontSee('Better <answer>', false);
    $this->patch($answers.$second.'/answer', ['accepted' => 0])->assertRedirect();
    $this->get($this->forum)->assertDontSeeText('Solved');
    $this->actingAs($this->admin)->patch($url, ['is_archived' => 1]);
    $this->actingAs($this->member)->patch($answers.$second.'/answer', ['accepted' => 1])->assertForbidden();
});

it('keeps reports private, prevents duplicates, and removes hidden answers from all member views', function () {
    addForum();
    $this->post($this->topics, $this->openingPost);
    $topic = ForumTopic::query()->sole();
    $url = $this->topics.'/'.$topic->id;
    $reports = $this->topics.'/reports';
    $this->post($url.'/messages', ['message' => 'Confidential zebra']);
    /** @var ForumMessage $reply */
    $reply = $topic->messages()->latest('id')->firstOrFail();
    $action = $url.'/messages/'.$reply->id;
    $this->patch($action.'/answer', ['accepted' => 1])->assertRedirect();
    $this->post($action.'/report', ['reason' => 'Own'])->assertForbidden();
    $this->actingAs($this->member)->get($reports)->assertForbidden();
    $this->get($url)->assertSeeText('Report')->assertDontSeeText('Hide message');
    $this->patch($action.'/moderation', ['action' => 'hide'])->assertForbidden();
    $this->postJson($action.'/report', ['reason' => str_repeat('a', 501)])->assertUnprocessable();
    $reason = str_repeat('a', 501).'<draft>';
    $this->from($url)->post($action.'/report', ['reason' => $reason])->assertSessionHasErrorsIn("report-$reply->id", 'reason');
    $page = $this->get($url)->assertOk()->assertSeeInOrder([
        'class="report-message"', 'open', 'id="reason-'.$reply->id.'"', 'aria-describedby="reason-error"',
        e($reason), '</textarea>', 'id="reason-error"', 'Send report',
    ], false);
    expect(substr_count($page->getContent(), 'id="reason-error"'))->toBe(1);
    $this->post($action.'/report', ['reason' => 'Private <request>', 'user_id' => 99])->assertRedirect($url);
    $this->post($action.'/report', ['reason' => 'Duplicate'])->assertRedirect();
    expect(ForumReport::query()->sole()->user_id)->toBe((string) $this->member->getKey());
    $this->get($url)->assertSeeText('Reported')->assertDontSeeText('Private <request>');
    $this->actingAs($this->admin)->get($reports)->assertOk()->assertSeeText('Confidential zebra')
        ->assertSeeText('Private <request>')->assertDontSee('Private <request>', false);
    $this->patch($action.'/moderation', ['action' => 'dismiss', 'from_reports' => 1])->assertRedirect($reports);
    $this->get($reports)->assertSeeText('No pending reports');
    expect($reply->refresh()->is_hidden)->toBeFalse();
    $this->actingAs($this->member)->post($action.'/report')->assertRedirect();
    $this->actingAs($this->admin)->patch($action.'/moderation', ['action' => 'hide'])->assertRedirect($url);
    $this->get($url)->assertSeeText('Restore message')->assertSeeText('Confidential zebra');
    $this->patch($action.'/answer', ['accepted' => 1])->assertNotFound();
    expect($topic->refresh()->accepted_message_id)->toBeNull()->and(ForumReport::query()->count())->toBe(0);
    $this->actingAs($this->member)->get($url)->assertSeeText('Message hidden by an admin.')->assertDontSee('Confidential zebra');
    $this->get($url.'?message='.$reply->id)->assertNotFound();
    $json = $this->getJson($url.'/messages?after=0')->assertOk()->assertJsonPath('revision', 2);
    expect($json->json('html'))->not->toContain('Confidential zebra');
    $this->get($this->forum)->assertSeeText('0 replies')->assertDontSeeText('Solved');
    $this->get($this->forum.'?query=zebra')->assertSeeText('No matching topics')->assertDontSeeText($topic->title);
    $this->post($action.'/report')->assertNotFound();
    $this->actingAs($this->admin)->patch($action.'/moderation', ['action' => 'restore'])->assertRedirect();
    $this->actingAs($this->member)->get($this->forum.'?query=zebra')->assertSeeText('Confidential zebra')->assertDontSeeText('Solved');
});

it('searches titles and visible messages literally in the selected list and opens an older match', function () {
    $section = addForum();
    $this->post($this->topics, $this->openingPost);
    /** @var ForumTopic $topic */
    $topic = $section->topics()->sole();
    $url = $this->topics.'/'.$topic->id;
    $this->post($url.'/messages', ['message' => 'Save 50%_off <today>!']);
    $match = $topic->messages()->max('id');
    $topic->messages()->createMany(collect(range(1, 52))->map(fn ($i) => [
        'user_id' => $this->admin->getKey(), 'body' => "Later reply $i",
    ]));
    $this->post($this->topics, ['title' => 'Archive 50%_off', 'message' => 'Archive only', 'is_archived' => 1]);
    $this->post($this->topics, ['title' => 'Unrelated', 'message' => 'Save 5000off']);
    $this->get($this->forum.'?query=TAGS')->assertSeeText($topic->title)->assertDontSeeText('Unrelated');
    $this->get($this->forum.'?query=50%25_off')->assertOk()->assertSeeText('Save 50%_off <today>!')
        ->assertDontSee('<today>', false)->assertDontSeeText('Unrelated')->assertDontSeeText('Archive only')
        ->assertSee($url.'?message='.$match.'#message-'.$match);
    $this->get($url.'?message='.$match)->assertOk()->assertSeeText('Save 50%_off <today>!')->assertSeeText('Newer messages');
    $this->get($this->forum.'?query=50%25_off&archived=1')->assertSeeText('Archive 50%_off')->assertDontSeeText($topic->title);
    $this->get($this->forum.'?query=50%25_off&following=1')->assertSeeText('No matching topics');
    $this->getJson($this->forum.'?query[]=bad')->assertUnprocessable();
});

it('scopes subscriptions, search, reports and all message actions after a role is revoked', /** @throws Throwable */ function () {
    $role = AnsletRoles::create(['display_name' => 'Reviewers']);
    AnsletRoles::assign($this->member, $role);
    $section = addForum(['visibility' => 'private', 'roles' => [$role->key()]]);
    $this->post($this->topics, $this->openingPost);
    /** @var ForumTopic $topic */
    $topic = $section->topics()->sole();
    $url = $this->topics.'/'.$topic->id;
    $this->post(route('anslet.sections.store'), [
        'name' => 'Community', 'type' => 'forum', 'visibility' => 'public',
    ])->assertSessionMissing('errors');
    $public = '/customer/help/community';
    $this->post($public.'/topics', ['title' => 'Public discussion', 'message' => 'Public message']);
    $other = ForumTopic::query()->whereKeyNot($topic->id)->sole();
    $this->actingAs($this->member)->put($url.'/subscription', ['is_subscribed' => 1])->assertRedirect($url);
    $this->get($url)->assertOk();
    $this->actingAs($this->admin)->post($url.'/messages', ['message' => 'Invitation secret']);
    $messageId = $topic->messages()->max('id');
    $action = $url.'/messages/'.$messageId;
    $badge = 'title="Followed topics with unread messages"';
    $this->actingAs($this->member)->get($public)->assertSee($badge, false);
    $this->get($public.'?query=secret')->assertSeeText('No matching topics')->assertDontSeeText('Invitation secret');
    $this->post($action.'/report', ['reason' => 'Only in Feedback'])->assertRedirect();
    $this->actingAs($this->admin)->get($public.'/topics/reports')->assertDontSeeText('Only in Feedback');
    $otherUrl = $public.'/topics/'.$other->id;
    foreach ([$otherUrl, $public.'/topics/'.$topic->id] as $wrong) {
        $this->post($wrong.'/messages/'.$messageId.'/report')->assertNotFound();
        $this->patch($wrong.'/messages/'.$messageId.'/answer', ['accepted' => 1])->assertNotFound();
        $this->patch($wrong.'/messages/'.$messageId.'/moderation', ['action' => 'hide'])->assertNotFound();
        $this->get($wrong.'?message='.$messageId)->assertNotFound();
    }
    $this->put($public.'/topics/'.$topic->id.'/subscription', ['is_subscribed' => 1])->assertNotFound();
    $this->patch($action.'/moderation', ['action' => 'hide'])->assertRedirect();
    $this->actingAs($this->member)->get($public)->assertDontSee($badge, false);
    $this->actingAs($this->admin)->patch($action.'/moderation', ['action' => 'restore'])->assertRedirect();
    $this->actingAs($this->member)->get($public)->assertSee($badge, false);
    AnsletRoles::remove($this->member, $role);
    $this->get($public)->assertDontSeeText('Feedback')->assertDontSee($badge, false);
    $this->get($this->forum.'?query=secret&following=1')->assertForbidden();
    $this->put($url.'/subscription', ['is_subscribed' => 1])->assertForbidden();
    $this->post($action.'/report')->assertForbidden();
    $this->patch($action.'/answer', ['accepted' => 1])->assertForbidden();
    $this->patch($action.'/moderation', ['action' => 'hide'])->assertForbidden();
    $this->assertDatabaseCount('anslet_forum_reports', 0);
});

it('keeps the search phrase and list when paging and excludes a hidden opening message', function () {
    $section = addForum();
    foreach (range(1, 21) as $i) {
        /** @var ForumTopic $topic */
        $topic = $section->topics()->save(new ForumTopic(['title' => "Discussion $i", 'is_archived' => true]));
        $topic->messages()->save(new ForumMessage(['user_id' => $this->admin->getKey(), 'body' => "Product #$i"]));
    }
    $url = $this->forum.'?archived=1&query=Product';
    $first = $this->actingAs($this->member)->get($url)->assertOk()->assertSeeText('Discussion 21');
    $next = $first->viewData('topics')->nextPageUrl();
    expect($next)->toContain('archived=1', 'query=Product', 'page=2');
    $this->get($next)->assertOk()->assertSeeText('Discussion 1')->assertDontSeeText('Discussion 21');
    $action = $this->topics.'/'.$topic->id.'/messages/'.$topic->openingMessage->id;
    $this->actingAs($this->admin)->patch($action.'/moderation', ['action' => 'hide'])->assertRedirect();
    $this->actingAs($this->member)->get($url)->assertDontSeeText('Discussion 21');
    $this->get($this->forum.'?archived=1&query=Discussion%2021')->assertOk()
        ->assertSeeText('Opening message hidden')->assertSeeText('0 replies')->assertDontSeeText('Product #21')
        ->assertDontSeeText('Alex Admin')->assertDontSeeText('1 unread');
});

it('stops old topic and reply drafts when a registered forum becomes public', function () {
    $section = addForum(['visibility' => 'registered', 'forum' => ['allow_user_topics' => 1]]);
    $this->post($this->topics, $this->openingPost)->assertSessionMissing('errors');
    $url = $this->topics.'/'.ForumTopic::query()->sole()->id;
    $new = $this->actingAs($this->member)->get($this->topics.'/create')->assertOk()->viewData('context');
    $reply = $this->get($url)->assertOk()->viewData('context');
    $section->update(['visibility' => 'public']);
    $this->postJson($this->topics, $this->openingPost + ['context' => $new])->assertConflict();
    $this->getJson($url.'/messages?after=0&context='.$reply)->assertConflict();
    $this->postJson($url.'/messages', ['message' => 'Old draft', 'context' => $reply])->assertConflict();
    $this->assertDatabaseCount('anslet_forum_messages', 1);
});
