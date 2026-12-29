<?php

use Anslet\AnsletServiceProvider;
use Anslet\Enums\SectionType;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;

beforeEach(function () {
    config(['anslet.admins.emails' => ['owner@example.test']]);
});

it('checks the default installation without requiring optional integrations', function () {
    config(['scout.driver' => 'unavailable']);

    $this->artisan('anslet:doctor --strict')
        ->expectsOutputToContain('Laravel version supported')
        ->expectsOutputToContain('Database migrations complete')
        ->expectsOutputToContain('Administrator access configured')
        ->expectsOutputToContain('standalone mode')
        ->expectsOutputToContain('Knowledge base storage accessible')
        ->expectsOutputToContain('Search engine configured')
        ->expectsOutputToContain('Editor assets available')
        ->doesntExpectOutputToContain('owner@example.test')
        ->doesntExpectOutputToContain('Ticket email')
        ->doesntExpectOutputToContain('Live channels')
        ->expectsOutputToContain('7 checks passed, 0 warnings, 0 errors')
        ->assertSuccessful();
});

it('flags missing access and recognises an administrator gate without invoking it', function () {
    config(['anslet.admins.emails' => []]);
    $this->artisan('anslet:doctor')->expectsOutputToContain('anslet.admins.emails')
        ->expectsOutputToContain('6 checks passed, 1 warning, 0 errors')->assertSuccessful();
    $this->artisan('anslet:doctor --strict')->assertFailed();

    Gate::define('anslet.admin', fn () => throw new RuntimeException('Must not impersonate a user'));
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('Administrator access configured')->assertSuccessful();
});

it('recognises a configured Spatie administrator independently of the role driver', function (string $key) {
    config(['anslet.admins.emails' => [], 'anslet.admins.'.$key => '123', 'auth.providers.users.model' => User::class]);
    $this->artisan('anslet:doctor --strict')->assertSuccessful();
    config(['auth.providers.users.model' => Illuminate\Foundation\Auth\User::class]);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('HasRoles')->assertFailed();
})->with(['role', 'role_id']);

it('reports a pending package migration without applying it or stopping other checks', function () {
    $name = '2026_12_27_000012_create_anslet_mentions_table';
    DB::table('migrations')->where('migration', $name)->delete();

    $this->artisan('anslet:doctor')->expectsOutputToContain('1 pending Anslet migration. Run php artisan migrate')
        ->expectsOutputToContain('Knowledge base storage skipped')
        ->expectsOutputToContain('Editor assets available')
        ->expectsOutputToContain('5 checks passed, 0 warnings, 1 error')->assertFailed();
    $this->assertDatabaseMissing('migrations', ['migration' => $name]);
});

it('warns about broken registrations and layouts still selected after removal', /** @throws Throwable */ function () {
    View::addLocation(__DIR__.'/../Fixtures/views');
    config(['anslet.layouts.website' => ['name' => 'Website', 'component' => 'layouts.website']]);
    Section::add('Docs', SectionType::Documentation, layout: 'website');
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('Host layouts available')->assertSuccessful();

    config(['anslet.layouts.other' => ['name' => 'Other', 'component' => 'layouts.missing']]);
    $this->artisan('anslet:doctor')->expectsOutputToContain('Check the names and Blade components')->assertSuccessful();
    config(['anslet.layouts' => []]);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('uses a removed layout')->assertFailed();
    expect(Section::query()->sole()->layout)->toBe('website');
});

it('can start with an invalid storage driver and reports the problem', function () {
    config(['anslet.knowledge-base.storage.driver' => 'invalid']);
    $this->app->register(AnsletServiceProvider::class, force: true);

    $this->artisan('anslet:doctor')->expectsOutputToContain('anslet.knowledge-base.storage')->assertFailed();
});

it('can diagnose a disk with no Anslet or host Scout driver at boot', function () {
    config([
        'anslet.knowledge-base.storage.driver' => 'disk',
        'anslet.knowledge-base.scout.driver' => null,
        'scout.driver' => null,
    ]);
    $this->app->register(AnsletServiceProvider::class, force: true);

    $this->artisan('anslet:doctor')->expectsOutputToContain('anslet.knowledge-base.scout.driver')->assertFailed();
});

it('keeps checking the installation if the database is unavailable', function () {
    DB::usingConnection('invalid-private-connection', function () {
        $this->artisan('anslet:doctor')->expectsOutputToContain('database connection')
            ->expectsOutputToContain('Editor assets available')
            ->doesntExpectOutputToContain('invalid-private-connection')->assertFailed();
    });
});

it('checks a private disk without creating its root or contacting the search index', /** @throws Throwable */ function () {
    $missing = storage_path('framework/testing/anslet-doctor-missing');
    config([
        'anslet.knowledge-base.storage.driver' => 'disk',
        'anslet.knowledge-base.storage.disk' => 'manuals',
        'anslet.knowledge-base.scout.driver' => 'external',
        'filesystems.disks.manuals' => ['driver' => 'local', 'root' => $missing],
    ]);
    $engine = Mockery::mock(Engine::class);
    app(EngineManager::class)->extend('external', fn () => $engine);

    $this->artisan('anslet:doctor')->expectsOutputToContain('private disk')->assertFailed();
    expect(is_dir($missing))->toBeFalse();
    config(['filesystems.disks.manuals.root' => storage_path()]);
    $this->artisan('anslet:doctor --strict')->assertSuccessful();
    config(['filesystems.disks.manuals.visibility' => 'public', 'anslet.knowledge-base.scout.driver' => 'database']);
    $this->artisan('anslet:doctor')->expectsOutputToContain('private disk')->expectsOutputToContain('external')
        ->expectsOutputToContain('2 errors')->assertFailed();
});

it('does not expose driver exceptions or configuration secrets', function () {
    config([
        'anslet.knowledge-base.storage.driver' => 'disk',
        'anslet.knowledge-base.scout.driver' => 'broken',
        'anslet.ticket_email.enabled' => true,
        'anslet.ticket_email.webhook_secret' => 'private-value',
        'anslet.realtime.enabled' => true,
        'broadcasting.default' => 'null',
    ]);
    app(EngineManager::class)->extend('broken', fn () => throw new RuntimeException('private-connection-string'));

    $this->artisan('anslet:doctor')->expectsOutputToContain('Check Scout')
        ->expectsOutputToContain('ANSLET_TICKET_EMAIL_REPLY_TO')->expectsOutputToContain('broadcaster')
        ->doesntExpectOutputToContain('private-connection-string')->doesntExpectOutputToContain('private-value')->assertFailed();
});

it('warns on incomplete optional integrations and accepts PHP ticket replies without a webhook', function () {
    config([
        'anslet.ticket_email.enabled' => true,
        'anslet.realtime.enabled' => true,
        'broadcasting.default' => 'support',
        'mail.default' => 'support',
        'mail.mailers.support' => ['transport' => 'array'],
        'mail.from.address' => 'help@example.test',
    ]);
    $this->artisan('anslet:doctor')->expectsOutputToContain('7 checks passed, 2 warnings, 0 errors')->assertSuccessful();
    config([
        'anslet.ticket_email.reply_to' => 'support@replies.example.test',
        'broadcasting.connections.support' => [
            'driver' => 'reverb', 'key' => 'key', 'app_id' => '123', 'secret' => 'private-key',
            'options' => ['host' => 'ws.example.test'],
        ],
    ]);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('9 checks passed')
        ->doesntExpectOutputToContain('private-key')->assertSuccessful();
    config(['anslet.ticket_email.webhook_secret' => 'too-short']);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('32 bytes')->assertFailed();
    config(['anslet.ticket_email.webhook_secret' => str_repeat('a', 32), 'anslet.ticket_email.mailer' => 'missing']);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('mailer')->assertFailed();
    config(['anslet.ticket_email.mailer' => 'support', 'mail.from.address' => null]);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('ANSLET_TICKET_EMAIL_FROM')->assertFailed();
});
