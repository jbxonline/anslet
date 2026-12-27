<?php

use Anslet\Enums\SectionType;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    config(['anslet.profile.driver' => 'anslet']);
    $this->url = '/customer/help/account/profile';
    $this->user = new GenericUser([
        'id' => (string) Str::uuid(), 'email' => 'private@example.test', 'name' => 'Private Name',
        'handle' => 'private_handle', 'avatar_url' => '/private.jpg',
    ]);
    $this->details = ['display_name' => 'Sam <Support>', 'handle' => '@Sam_42'];
    $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
});

it('requires sign-in and disables the local editor, writes and avatar in host mode', function () {
    $this->get($this->url)->assertRedirect('/sign-in');
    $this->get($this->url.'/avatar')->assertRedirect('/sign-in');
    $this->putJson($this->url, $this->details)->assertUnauthorized();

    config(['anslet.profile.driver' => 'host']);
    $this->actingAs($this->user)->get($this->url)->assertNotFound();
    $this->get($this->url.'/avatar')->assertNotFound();
    $this->put($this->url, $this->details)->assertNotFound();
    $this->assertDatabaseCount('anslet_profiles', 0);
});

it('keeps an independent profile for the signed-in user without administrator privileges', function () {
    $this->actingAs($this->user)->get($this->url)->assertOk()
        ->assertSee('Support profile')->assertSee('href="'.url($this->url).'"', false)
        ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="_token"', false)
        ->assertDontSee('Private Name')->assertDontSee('private_handle')->assertDontSee('private@example.test')
        ->assertDontSee('/private.jpg')->assertDontSeeText('Anslet Dashboard');
    $this->put($this->url, $this->details + ['user_id' => 42, 'avatar_path' => 'other.png'])->assertRedirect($this->url);
    $this->assertDatabaseHas('anslet_profiles', [
        'user_id' => $this->user->id, 'display_name' => 'Sam <Support>', 'handle' => 'sam_42', 'avatar_path' => null,
    ]);
    $this->get($this->url)->assertOk()->assertSeeText('Profile saved.')
        ->assertSeeText('Sam <Support>')->assertDontSee('<Support>', false)
        ->assertSeeText('@sam_42')->assertSee('value="sam_42"', false);
    expect($this->user->name)->toBe('Private Name')->and($this->user->handle)->toBe('private_handle');

    $this->put($this->url, ['display_name' => 'New Name', 'handle' => 'SAM_42'])->assertRedirect($this->url);
    $this->actingAs(new GenericUser(['id' => 42]))->get($this->url)->assertOk()->assertDontSee('New Name');
    $this->put($this->url, $this->details)->assertSessionHasErrors('handle');
    $this->assertDatabaseCount('anslet_profiles', 1);
    expect(ProfileRecord::query()->sole()->display_name)->toBe('New Name');
});

it('switches profile sources without copying or losing either identity', /** @throws Throwable */ function () {
    config(['anslet.admins.emails' => [$this->user->email]]);
    $url = route('anslet.sections.show', Section::add('Lounge', SectionType::Channel));
    $this->actingAs($this->user)->get($url)->assertSeeText('Complete your profile')
        ->assertDontSee('private_handle')->assertDontSee('Private Name')->assertDontSee('/private.jpg');
    $this->put($this->url, $this->details)->assertSessionMissing('errors');

    config(['anslet.profile.driver' => 'host']);
    $this->get($url)->assertSeeText('Private Name')->assertSeeText('@private_handle')->assertSee('/private.jpg')
        ->assertDontSee('sam_42')->assertDontSee('<dialog', false);
    $this->put($this->url, ['display_name' => 'Stale form', 'handle' => 'stale'])->assertNotFound();

    config(['anslet.profile.driver' => 'anslet']);
    $this->get($url)->assertSeeText('@sam_42')->assertDontSee('private_handle')->assertDontSee('<dialog', false);
});

it('rejects invalid profile values without altering saved data', function (array $input, array $errors) {
    $this->actingAs($this->user)->put($this->url, $this->details)->assertRedirect($this->url);
    $this->from($this->url)->put($this->url, $input + $this->details)->assertSessionHasErrors($errors);
    $this->get($this->url)->assertOk()->assertSee('aria-invalid="true"', false);
    $this->assertDatabaseHas('anslet_profiles', ['display_name' => 'Sam <Support>', 'handle' => 'sam_42']);
})->with([
    'missing' => [['display_name' => '  ', 'handle' => '@'], ['display_name', 'handle']],
    'too long' => [['display_name' => str_repeat('a', 101), 'handle' => str_repeat('x', 31)], ['display_name', 'handle']],
    'malformed' => [['display_name' => [], 'handle' => ['test']], ['display_name', 'handle']],
    'punctuation' => [['handle' => 'sam@42'], ['handle']],
    'spaces' => [['handle' => 'sam 42'], ['handle']],
]);

it('uploads, replaces and removes only the current user’s private avatar', function () {
    config(['anslet.profile.avatar_disk' => 'portraits']);
    $disk = Storage::fake('portraits');
    $this->actingAs($this->user);
    $upload = fn () => UploadedFile::fake()->createWithContent('portrait.png', $this->png);
    $this->put($this->url, $this->details + ['avatar' => $upload()])->assertSessionMissing('errors');
    $path = ProfileRecord::query()->sole()->avatar_path;
    $disk->assertExists($path);
    $this->get($this->url)->assertSee('src="'.url($this->url.'/avatar').'"', false)->assertDontSee($path);
    $response = $this->get($this->url.'/avatar')->assertOk()->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toBe($this->png);
    $this->actingAs(new GenericUser(['id' => 2]))->get($this->url.'/avatar')->assertNotFound();
    $this->actingAs($this->user)->put($this->url, $this->details)->assertSessionMissing('errors');
    $disk->assertExists($path);

    foreach ([
        ['avatar' => UploadedFile::fake()->createWithContent('portrait.png', '<svg onload="alert(1)"></svg>')],
        ['avatar' => $upload()->size(2049)],
        ['avatar' => $upload(), 'remove_avatar' => '1'],
    ] as $invalid) {
        $this->put($this->url, $this->details + $invalid)->assertSessionHasErrors('avatar');
        expect(ProfileRecord::query()->sole()->avatar_path)->toBe($path);
    }
    $this->put($this->url, $this->details + ['avatar' => $upload()])->assertSessionMissing('errors');
    $newPath = ProfileRecord::query()->sole()->avatar_path;
    $disk->assertMissing($path)->assertExists($newPath);
    $this->put($this->url, $this->details + ['remove_avatar' => '1'])->assertSessionMissing('errors');
    $disk->assertMissing($newPath);
    $this->get($this->url.'/avatar')->assertNotFound();
    $this->get($this->url)->assertDontSee('<img', false);
});

it('preserves the previous photo and profile if a new upload cannot be stored', /** @throws Throwable */ function () {
    $disk = Storage::fake('local');
    $upload = fn () => UploadedFile::fake()->createWithContent('photo.png', $this->png);
    $this->actingAs($this->user)->put($this->url, $this->details + ['avatar' => $upload()])->assertSessionMissing('errors');
    $before = ProfileRecord::query()->sole();

    $unavailable = Mockery::mock();
    $unavailable->shouldReceive('putFileAs')->once()->andReturn(false);
    Storage::set('local', $unavailable);
    $this->put($this->url, ['display_name' => 'New Name', 'handle' => 'new', 'avatar' => $upload()])
        ->assertSessionHasErrors('avatar');
    expect($before->fresh()->toArray())->toBe($before->toArray());
    $disk->assertExists($before->avatar_path);
});

it('resolves author references without disclosing a host name or photo in Anslet mode', function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class]);
    Storage::fake('local');
    $user = User::query()->forceCreate(['name' => 'Private Name', 'email' => 'author@example.test', 'password' => 'unused']);
    $byline = fn ($value) => Blade::render('<x-anslet::author :author="$value" />', ['value' => $value]);
    expect(trim($byline($user->getKey())))->toBe('');
    $this->actingAs($user)->put($this->url, $this->details + [
        'avatar' => UploadedFile::fake()->createWithContent('headshot.png', $this->png),
    ])->assertSessionMissing('errors');
    expect($byline($user->getAttribute('email')))->toContain('Sam &lt;Support&gt;', 'data:image/png;base64,')->not->toContain('Private Name')
        ->and($byline($user->getKey()))->toContain('Sam &lt;Support&gt;')
        ->and($byline('Support Team'))->toContain('Support Team')
        ->and($user->refresh()->getAttribute('name'))->toBe('Private Name');
});

it('prompts on community pages and returns to the section after setup', /** @throws Throwable */ function (SectionType $type, string $empty) {
    $section = Section::add('Community', $type);
    $url = route('anslet.sections.show', $section);
    $edit = url($this->url).'?section='.$section->id;
    $this->actingAsAdmin()->get(route('anslet.dashboard'))->assertSee('href="'.$url.'"', false)->assertDontSee('<dialog id="profile-prompt"', false);
    $this->get($url)->assertOk()->assertSee('<dialog id="profile-prompt"', false)
        ->assertSee('You need a display name and a handle')->assertSee('href="'.$edit.'"', false)
        ->assertSeeText('Go to profile')->assertDontSeeText('Not now')->assertDontSeeText($empty);
    $this->get($edit)->assertOk()->assertSee('name="section" value="'.$section->id.'"', false);
    $this->put($this->url, $this->details + ['section' => $section->id])->assertRedirect($url);
    $this->get($url)->assertOk()->assertDontSee('<dialog', false)->assertSeeText($empty)->assertSeeText('@sam_42');
    $section->update(['visibility' => 'hidden']);
    $this->get($url)->assertOk();
    $this->get(route('anslet.dashboard'))->assertSeeText('Hidden')->assertSee('href="'.$url.'"', false);
})->with([[SectionType::Forum, 'No topics yet'], [SectionType::Channel, 'No messages yet']]);

it('uses mapped host fields and the same host URL in the menu and dialog', /** @throws Throwable */ function () {
    config([
        'anslet.profile.driver' => 'host',
        'anslet.header.profile_url' => 'https://accounts.example.test/settings',
        'anslet.profile.host' => ['display_name' => 'public.nickname', 'handle' => 'username', 'avatar' => 'public.photo'],
    ]);
    $section = Section::add('Help', SectionType::Forum);
    Gate::define('anslet.view-section', fn () => true);
    $url = route('anslet.sections.show', $section);
    $this->user = (new User)->forceFill([
        'id' => 1, 'name' => 'Private Name', 'email' => 'private@example.test',
        'public' => ['nickname' => 'Sam', 'photo' => '/sam.png'], 'username' => '  @  ',
    ]);
    $page = $this->actingAs($this->user)->get($url)->assertOk()->assertSee('You need a handle')
        ->assertSeeText('Sam')->assertSee('src="/sam.png"', false)->assertDontSee('Private Name');
    expect(substr_count($page->getContent(), 'href="https://accounts.example.test/settings"'))->toBe(2);

    $this->user->forceFill(['username' => '@sam', 'public' => ['nickname' => '   ', 'photo' => 'javascript:bad()']]);
    $this->get($url)->assertSee('You need a display name')->assertDontSee('javascript:bad()');
    $this->user->forceFill(['public' => ['nickname' => 'Sam']]);
    $this->get($url)->assertDontSee('<dialog', false)->assertSeeText('@sam')->assertDontSeeText('@@sam');
    $this->assertDatabaseCount('anslet_profiles', 0);
});

it('makes an incomplete profile optional while still offering setup', /** @throws Throwable */ function (string $driver) {
    config(['anslet.profile.required' => false, 'anslet.profile.driver' => $driver]);
    $section = Section::add('General', SectionType::Channel);
    $this->actingAsAdmin();
    if ($driver === 'anslet') {
        $this->put($this->url, ['display_name' => 'Sam'])->assertSessionMissing('errors');
    }
    $this->get(route('anslet.sections.show', $section))->assertOk()
        ->assertSee('<dialog id="profile-prompt"', false)->assertSeeText('Go to profile')
        ->assertSeeText('Not now')->assertSeeText('No messages yet');
})->with(['anslet', 'host']);

it('allows only explicitly authorised community sections without granting dashboard or editor access', /** @throws Throwable */ function () {
    $forum = Section::add('Invited', SectionType::Forum);
    $chat = Section::add('Secret', SectionType::Channel);
    $url = route('anslet.sections.show', $forum);
    $this->get($url)->assertRedirect('/sign-in');
    $this->actingAs((new User)->forceFill(['id' => 1]))->get($url)->assertForbidden();
    Gate::define('anslet.view-section', fn ($user, Section $section) => $section->id === $forum->id);
    $this->get($url)->assertOk()->assertSeeText('Complete your profile')->assertDontSeeText('Anslet Dashboard');
    $this->get(route('anslet.sections.show', $chat))->assertForbidden();
    $this->put($this->url, $this->details + ['section' => $chat->id])->assertRedirect($this->url);

    Gate::define('anslet.view-section', fn () => true);
    $this->get(route('anslet.dashboard'))->assertForbidden();
    $this->get(route('anslet.sections.edit', $forum))->assertForbidden();
    foreach ([SectionType::Faq, SectionType::KnowledgeBase, SectionType::Documentation] as $type) {
        $this->get(route('anslet.sections.show', Section::add($type->label(), $type)))->assertForbidden();
    }
    Gate::define('anslet.view-section', fn () => false);
    $this->get($url)->assertForbidden();
});
