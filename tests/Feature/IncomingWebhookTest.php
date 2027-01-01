<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\Anslet;
use Anslet\Models\FeedEntry;
use Anslet\Models\IncomingWebhook;
use Anslet\Models\Section;
use Anslet\SystemFeed;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Http;

beforeEach(/** @throws Throwable */ function () {
    $this->channel = Section::add('Deploys', SectionType::Channel, visibility: SectionVisibility::Public);
    $this->channel->channelSettings()->update(['posting' => 'nobody', 'allow_system' => true, 'publishing_key' => 'deploys']);
    $this->index = route('anslet.webhooks.index', $this->channel);
    $this->actingAsAdmin();
});

function createWebhook(string $index, string $name = 'Build Monitor'): string
{
    test()->post($index, ['name' => $name, 'icon' => 'rocket', 'icon_color' => '#6154ce'])
        ->assertSessionMissing('errors')->assertRedirect($index);
    $page = test()->get($index)->assertOk()->assertSeeText('Copy this URL now.');
    $url = $page->viewData('url');
    $page->assertSee($url);
    expect($page->headers->get('Cache-Control'))->toContain('no-store');

    return $url;
}

it('issues independent write-only URLs and preserves sender details on previous updates', /** @throws Throwable */ function () {
    $this->get(route('anslet.sections.edit', $this->channel))->assertSee($this->index);
    $this->get($this->index)->assertOk()->assertSeeText('New webhook')->assertSeeText('Public channel');
    $first = createWebhook($this->index);
    $hook = IncomingWebhook::query()->sole();
    expect($first)->toMatch('~/anslet/hooks/slack/[a-f0-9]{64}$~')
        ->and($hook->token_hash)->toBe(hash('sha256', basename($first)))
        ->and($hook->toArray())->not->toHaveKey('token_hash')
        ->and($hook->last_used_at)->toBeNull();
    $this->get($this->index)->assertSeeText('Never used')->assertDontSee(basename($first))->assertDontSee($hook->token_hash);
    $second = createWebhook($this->index, 'Status Page');
    expect($second)->not->toBe($first);
    $this->actingAsGuest()->postJson($first, [
        'text' => '*Build succeeded*', 'username' => 'Spoofed', 'icon_url' => 'https://bad.test/track',
        'channel' => '#another', 'event_id' => 'release-1',
    ])->assertOk()->assertContent('ok')->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    /** @var FeedEntry $entry */
    $entry = $this->channel->posts()->sole();
    expect($entry->event_id)->toBeNull()->and($entry->chat_message_id)->toBeNull()
        ->and($hook->fresh()->last_used_at)->not->toBeNull();
    $this->get('/anslet/deploys?updates=1')->assertOk()->assertSeeText('Build Monitor')
        ->assertSee('data-icon="rocket"', false)->assertSee('#6154ce')->assertSee('<strong>Build succeeded</strong>', false)
        ->assertDontSee('Spoofed')->assertDontSee('bad.test')->assertDontSee(basename($first));
    $this->getJson('/anslet/deploys/messages?after=0')->assertJsonPath('html', fn ($html) => str_contains($html, 'Build Monitor'));
    $this->actingAsAdmin()->get($this->index)->assertSeeText('Last used');
    $manage = $this->index.'/'.$hook->id;
    $this->get($manage.'/edit')->assertOk()->assertSeeText('Regenerate URL')->assertDontSee(basename($first));
    $this->put($manage, ['name' => 'CI Runner', 'icon' => 'bell'])->assertRedirect($this->index);
    $this->postJson($first, ['text' => 'Build queued'])->assertOk();
    $this->post($manage.'/regenerate')->assertRedirect($this->index);
    $new = $this->get($this->index)->assertOk()->viewData('url');
    expect($new)->not->toBe($first)->and($hook->fresh()->last_used_at)->toBeNull();
    $this->postJson($first, ['text' => 'Expired'])->assertNotFound()->assertContent('no_service');
    expect(fn () => app(SystemFeed::class)->fromWebhook($hook, 'In flight'))->toThrow(ModelNotFoundException::class);
    $this->postJson($new, ['text' => 'New token'])->assertOk();
    $this->delete($manage)->assertRedirect($this->index);
    $this->actingAsGuest()->postJson($new, ['text' => 'Revoked'])->assertNotFound();
    $this->postJson($second, ['text' => 'All systems online'])->assertOk();
    $this->get('/anslet/deploys/updates/'.$entry->id)->assertOk()
        ->assertSeeTextInOrder(['Build Monitor', 'Build succeeded', 'CI Runner', 'Build queued', 'New token', 'Status Page', 'All systems online'])
        ->assertDontSeeText('Expired')->assertDontSeeText('Revoked')->assertDontSeeText('In flight');
});

it('restricts management to admins and binds every operation to the chosen channel', /** @throws Throwable */ function () {
    $this->post($this->index, ['name' => ' ', 'icon' => '../../invalid', 'icon_color' => 'red'])
        ->assertSessionHasErrors(['name', 'icon', 'icon_color']);
    $url = createWebhook($this->index);
    $hook = IncomingWebhook::query()->sole();
    $other = Section::add('Other', SectionType::Channel);
    $other->channelSettings()->update(['allow_system' => true, 'publishing_key' => 'other']);
    $wrong = route('anslet.webhooks.index', $other).'/'.$hook->id;
    $this->get($wrong.'/edit')->assertNotFound();
    $this->put($wrong, ['name' => 'Bad'])->assertNotFound();
    $this->post($wrong.'/regenerate')->assertNotFound();
    $this->delete($wrong)->assertNotFound();
    $faq = route('anslet.webhooks.index', Section::add('Help', SectionType::Faq));
    $this->get($faq)->assertNotFound();
    $this->post($faq, ['name' => 'Not a channel'])->assertNotFound();
    $this->actingAsGuest()->get($this->index)->assertRedirect(route('login'));
    $this->actingAs(new GenericUser(['id' => 2, 'email' => 'reader@example.test']));
    $this->get($this->index)->assertForbidden();
    $this->post($this->index, ['name' => 'Not allowed'])->assertForbidden();
    $manage = $this->index.'/'.$hook->id;
    $this->get($manage.'/edit')->assertForbidden();
    $this->put($manage, ['name' => 'Bad'])->assertForbidden();
    $this->post($manage.'/regenerate')->assertForbidden();
    $this->delete($manage)->assertForbidden();
    $this->postJson($url, ['text' => 'Public', 'channel' => 'other'])->assertOk();
    /** @var FeedEntry $post */
    $post = $this->channel->posts()->sole();
    expect($other->posts()->count())->toBe(0)->and($post->webhook_sender['name'])->toBe('Build Monitor');
});

it('pauses delivery with system messages and never follows a reassigned publishing key', /** @throws Throwable */ function () {
    $url = createWebhook($this->index);
    $section = $this->channel;
    $this->put(route('anslet.sections.update', $section), ['name' => 'Help', 'slug' => 'help', 'type' => 'faq'])
        ->assertSessionHasErrors('type');
    $section->channelSettings()->update(['allow_system' => false]);
    $this->get($this->index)->assertSeeText('Webhooks paused')->assertDontSeeText('Create webhook');
    $this->post($this->index, ['name' => 'New'])->assertForbidden();
    $this->post($this->index.'/'.IncomingWebhook::query()->sole()->id.'/regenerate')->assertForbidden();
    $this->postJson($url, ['text' => 'Disabled'])->assertNotFound();
    expect(IncomingWebhook::query()->sole()->last_used_at)->toBeNull();
    $section->channelSettings()->update(['allow_system' => true, 'publishing_key' => 'renamed']);
    $other = Section::add('Other', SectionType::Channel);
    $other->channelSettings()->update(['allow_system' => true, 'publishing_key' => 'deploys']);
    Anslet::alert('deploys', 'Different channel');
    $this->postJson($url, ['text' => 'Still here'])->assertOk();
    expect($section->posts()->soleValue('message'))->toBe('Still here')
        ->and($other->posts()->soleValue('message'))->toBe('Different channel');
});

it('converts Slack text, code, mentions and links without fetching images or notifying readers', function () {
    $url = createWebhook($this->index);
    Http::preventStrayRequests();
    $this->actingAsGuest()->postJson($url, [
        'text' => "*Failure* _today_ ~fixed~ &amp; <https://example.test/logs?a=1&amp;b=2|View logs>\n"
            ."<!channel> <@U123> <#C234|ops> @sam\n`*raw*`\n```*line* &lt;1```\n<script>alert(1)</script>",
    ])->assertOk();
    $this->get('/anslet/deploys')->assertOk()->assertSee('<strong>Failure</strong> <em>today</em> <del>fixed</del> &amp;', false)
        ->assertSee('href="https://example.test/logs?a=1&amp;b=2">View logs</a>', false)
        ->assertSeeText('@channel @U123 #ops @sam')->assertSee('<code>*raw*</code>', false)
        ->assertSee('<pre><code>*line* &lt;1', false)->assertDontSee('<script>alert(1)', false);
    $this->assertDatabaseCount('anslet_mentions', 0);
    Http::assertNothingSent();
});

it('accepts legacy form posts and attachment-only alerts including links and fallback text', function () {
    $url = createWebhook($this->index);
    $payload = ['attachments' => [[
        'pretext' => 'Ops alert', 'title' => 'CPU high', 'title_link' => 'https://example.test/alerts',
        'text' => '*Firing*', 'fallback' => 'Duplicate summary',
        'fields' => [['title' => 'Host', 'value' => 'web-1'], ['title' => 'Retries', 'value' => '0']],
        'actions' => [['type' => 'button', 'text' => 'Runbook', 'url' => 'https://example.test/help']],
        'footer' => 'Alertmanager',
    ], ['fallback' => 'Fallback only']]];
    $this->actingAsGuest()->post($url, ['payload' => json_encode($payload)], ['Content-Type' => 'application/x-www-form-urlencoded'])
        ->assertOk()->assertContent('ok');
    $this->get('/anslet/deploys')->assertSeeTextInOrder(['Ops alert', 'CPU high', 'Firing', 'Host', 'web-1', 'Retries', '0', 'Runbook', 'Alertmanager', 'Fallback only'])
        ->assertSee('href="https://example.test/alerts"', false)->assertSee('href="https://example.test/help"', false)
        ->assertDontSeeText('Duplicate summary');
});

it('renders common blocks and link buttons with no active callbacks or remote images', function () {
    $url = createWebhook($this->index);
    $this->actingAsGuest()->postJson($url, ['text' => 'Fallback summary', 'blocks' => [
        ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => 'Build *1*']],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*Ready*'],
            'fields' => [['type' => 'plain_text', 'text' => 'Release']],
            'accessory' => ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => 'Review'], 'url' => 'https://example.test/build']],
        ['type' => 'divider'],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '_CI_']]],
        ['type' => 'image', 'image_url' => 'https://bad.test/tracker', 'alt_text' => 'Status chart'],
        ['type' => 'actions', 'elements' => [
            ['type' => 'button', 'text' => ['text' => 'Details'], 'url' => 'https://example.test/details'],
            ['type' => 'button', 'text' => ['text' => 'Deploy now'], 'action_id' => 'do_it'],
            ['type' => 'button', 'text' => ['text' => 'Do not click'], 'url' => 'javascript:alert(1)'],
        ]],
    ]])->assertOk();
    $this->get('/anslet/deploys')->assertSee('<h3>Build *1*</h3>', false)->assertSee('<strong>Ready</strong>', false)
        ->assertSeeTextInOrder(['Release', 'Review', 'CI', 'Status chart', 'Details'])->assertSee('href="https://example.test/build"', false)
        ->assertSee('href="https://example.test/details"', false)->assertDontSeeText('Fallback summary')
        ->assertDontSee('bad.test')->assertDontSee('javascript:alert')->assertDontSee('Deploy now');
    $this->postJson($url, ['text' => 'Fallback summary', 'blocks' => [['type' => 'unknown']]])->assertOk();
    $this->get('/anslet/deploys')->assertSeeText('Fallback summary');
});

it('preserves rich text paragraphs, lists, quotes, code and links in attachment blocks', function () {
    $url = createWebhook($this->index);
    $this->postJson($url, ['attachments' => [[
        'text' => 'Use *literal* asterisks', 'mrkdwn_in' => [],
        'blocks' => [['type' => 'rich_text', 'elements' => [
            ['type' => 'rich_text_section', 'elements' => [
                ['type' => 'text', 'text' => 'See ', 'style' => ['bold' => true]],
                ['type' => 'link', 'text' => 'changes', 'url' => 'https://example.test/releases'],
            ]],
            ['type' => 'rich_text_list', 'style' => 'ordered', 'elements' => [
                ['type' => 'rich_text_section', 'elements' => [['type' => 'text', 'text' => 'Compile']]],
                ['type' => 'rich_text_section', 'elements' => [['type' => 'text', 'text' => 'Deploy']]],
            ]],
            ['type' => 'rich_text_quote', 'elements' => [['type' => 'text', 'text' => 'Complete']]],
            ['type' => 'rich_text_preformatted', 'elements' => [['type' => 'text', 'text' => '*raw*']]],
        ]]],
    ]]])->assertOk();
    $this->actingAsGuest()->get('/anslet/deploys')->assertSee('Use *literal* asterisks')
        ->assertSee('<strong>See</strong> <a href="https://example.test/releases">changes</a>', false)
        ->assertSee('<li>Compile</li>', false)->assertSee('<li>Deploy</li>', false)
        ->assertSee('<blockquote>', false)->assertSee('<pre><code>*raw*', false);
});

it('keeps private channels private and retains their history when rolling the migration back and forward', /** @throws Throwable */ function () {
    $channel = $this->channel;
    $channel->update(['visibility' => SectionVisibility::Private]);
    Anslet::alert('deploys', 'Existing app post');
    $url = createWebhook($this->index);
    $this->actingAsGuest()->postJson($url, ['text' => 'Private alert'])->assertOk();
    $this->get('/anslet/deploys')->assertRedirect(route('login'));
    $this->actingAsAdmin()->get('/anslet/deploys')->assertSeeText('Private alert');
    $migration = require __DIR__.'/../../database/migrations/2027_01_01_000001_create_anslet_incoming_webhooks_table.php';
    $migration->down();
    $migration->up();
    $this->postJson($url, ['text' => 'Obsolete token'])->assertNotFound();
    $this->get('/anslet/deploys')->assertSeeTextInOrder(['Existing app post', 'Private alert'])->assertDontSeeText('Obsolete token');
});

it('rejects invalid, empty and oversized requests with plain text errors and no writes', function () {
    $url = createWebhook($this->index);
    $this->actingAsGuest()->postJson(route('anslet.webhooks.slack', str_repeat('0', 64)), ['text' => 'Unknown'])->assertNotFound();
    $this->get($url)->assertStatus(405);
    $this->call('POST', $url.'?text=bad', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{')->assertStatus(400)->assertContent('invalid_payload');
    foreach ([['text' => []], ['text' => 'OK', 'thread_ts' => '123'], ['blocks' => 'bad'], ['attachments' => 1]] as $payload) {
        $this->postJson($url, $payload)->assertStatus(400)->assertContent('invalid_payload');
    }
    foreach ([['text' => '  '], ['text' => "\u{200b}"], ['blocks' => [false, ['type' => 'section', 'text' => []]]]] as $payload) {
        $this->postJson($url.'?text=query', $payload)->assertStatus(400)->assertContent('no_text');
    }
    $this->postJson($url, ['attachments' => array_fill(0, 101, [])])->assertStatus(400)->assertContent('too_many_attachments');
    $this->postJson($url, ['text' => "payload\0text"])->assertStatus(400)->assertContent('invalid_payload');
    $this->post($url, ['payload' => json_encode(['text' => str_repeat('x', 262144)])], ['Content-Type' => 'application/x-www-form-urlencoded'])->assertStatus(413);
    $this->postJson($url, ['text' => str_repeat('a', 5001)])->assertStatus(400)->assertContent('msg_too_long');
    $this->postJson($url, ['text' => str_repeat('a', 262144)])->assertStatus(413);
    $this->assertDatabaseCount('anslet_feed_entries', 0);
    expect(IncomingWebhook::query()->sole()->last_used_at)->toBeNull();
});

it('limits each webhook separately and accepts requests again after a minute', function () {
    $this->freezeTime();
    $first = createWebhook($this->index);
    $second = createWebhook($this->index, 'Other');
    for ($i = 0; $i < 60; $i++) {
        $this->postJson($first, ['text' => ''])->assertStatus(400);
    }
    $this->postJson($first, ['text' => 'Limited'])->assertStatus(429)->assertHeader('Retry-After', '60')->assertContent('rate_limited');
    $this->postJson($second, ['text' => 'OK'])->assertOk();
    $this->travel(61)->seconds();
    $this->postJson($first, ['text' => 'OK again'])->assertOk();
    $this->assertDatabaseCount('anslet_feed_entries', 2);
});
