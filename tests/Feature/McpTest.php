<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\Faq;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\McpClient;
use Anslet\Models\McpConnection;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Anslet\TicketEmail\Notice;
use Anslet\TicketEmail\SendTicketEmail;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Client;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Spatie\Permission\Models\Role;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['admin@example.test']]);
    foreach (['admin', 'author', 'agent', 'customer'] as $name) {
        $this->$name = User::query()->forceCreate(['name' => ucfirst($name), 'email' => "$name@example.test", 'password' => 'unused']);
    }
    $this->authors = AnsletRoles::create(['display_name' => 'Authors']);
    $this->agents = AnsletRoles::create(['display_name' => 'Agents']);
    $this->customers = AnsletRoles::create(['display_name' => 'Customers']);
    AnsletRoles::assign($this->author, $this->authors);
    AnsletRoles::assign($this->agent, $this->agents);
    AnsletRoles::assign($this->customer, $this->customers);

    $this->docs = Section::add('Manual', SectionType::Documentation, visibility: SectionVisibility::Public);
    $this->docs->knowledgeBaseSettings()->create(['author_roles' => [$this->authors->key()]]);
    $this->private = Section::add('Internal', SectionType::KnowledgeBase, visibility: SectionVisibility::Hidden);
    $this->tickets = Section::add('Helpdesk', SectionType::SupportTickets, visibility: SectionVisibility::Private);
    $this->tickets->ticketSettings()->create([
        'agent_roles' => [$this->agents->key()], 'posting_roles' => [$this->customers->key()], 'inactivity_days' => 7,
    ]);
    $this->index = '/customer/help/account/agents';
    $this->endpoint = '/customer/help/api/mcp';
});

function mcpReadConsent(Section $section): array
{
    return ['decision' => 'allow', 'days' => 30, 'permissions' => [$section->id => 'articles.read']];
}

function mcpRequest(string $token, string $method, array $params = [], array $headers = []): TestResponse
{
    return test()->postJson(route('anslet.mcp'), [
        'jsonrpc' => '2.0', 'id' => 42, 'method' => $method, 'params' => $params,
    ], ['Authorization' => "Bearer $token"] + $headers);
}

function mcpTool(string $token, string $name, array $arguments = []): TestResponse
{
    return mcpRequest($token, 'tools/call', compact('name', 'arguments'));
}

function mcpRegistration(array $metadata = []): array
{
    return test()->postJson(route('anslet.mcp.register'), $metadata + [
        'client_name' => 'Assistant', 'redirect_uris' => ['http://127.0.0.1:8621/callback'],
        'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'],
    ])->assertCreated()->json();
}

function mcpAuthorization(array $registration = [], string $verifier = ''): array
{
    $registration = $registration ?: mcpRegistration();

    return [
        'client_id' => $registration['client_id'], 'redirect_uri' => $registration['redirect_uris'][0],
        'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'state+with&characters',
        'resource' => route('anslet.mcp'), 'code_challenge_method' => 'S256',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier ?: str_repeat('a', 64), true)), '+/', '-_'), '='),
    ];
}

function mcpCallback(TestResponse $response): array
{
    $response->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query;
}

function mcpApproval(User $user, array $permissions, array $registration = []): array
{
    $verifier = Str::random(64);
    $params = mcpAuthorization($registration, $verifier);
    $nonce = test()->actingAs($user)->get(route('anslet.mcp.authorize', $params))->assertOk()->viewData('nonce');
    $callback = mcpCallback(test()->post(route('anslet.mcp.decide'), [
        'nonce' => $nonce, 'decision' => 'allow', 'days' => 7, 'permissions' => $permissions,
    ]));
    expect($callback['state'])->toBe($params['state'])->and($callback['iss'])->toBe(route('anslet.mcp'));

    return [
        'grant_type' => 'authorization_code', 'client_id' => $params['client_id'], 'redirect_uri' => $params['redirect_uri'],
        'resource' => route('anslet.mcp'), 'code' => $callback['code'], 'code_verifier' => $verifier,
    ];
}

function mcpExchange(array $body, array $headers = []): TestResponse
{
    return test()->post(route('anslet.mcp.token'), $body, $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
}

function mcpToken(User $user, array $permissions): string
{
    return mcpExchange(mcpApproval($user, $permissions))->assertOk()->json('access_token');
}

it('requires host opt-in, sign-in and current staff eligibility on both consent requests', /** @throws Throwable */ function () {
    expect(config('anslet.mcp.enabled'))->toBeFalse();
    $this->actingAs($this->admin)->get(route('anslet.dashboard'))->assertDontSeeText('Agent connections');
    $this->get($this->index)->assertNotFound();
    $this->postJson($this->endpoint)->assertNotFound();
    $this->postJson(route('anslet.mcp.register'))->assertNotFound();
    $this->get(route('anslet.mcp.resource'))->assertNotFound();
    $this->get(route('anslet.mcp.authorize'))->assertNotFound();
    config(['anslet.mcp.enabled' => true]);
    $url = route('anslet.mcp.authorize', mcpAuthorization());
    $this->actingAsGuest()->get($this->index)->assertRedirect('/sign-in');
    $this->get($url)->assertRedirect('/sign-in');
    expect(session('url.intended'))->toBe(Symfony\Component\HttpFoundation\Request::create($url)->getUri());
    $this->actingAs($this->customer)->get(route('anslet.sections.show', $this->tickets))->assertOk()->assertDontSeeText('Agent connections');
    $this->get($this->index)->assertForbidden();
    $this->get($url)->assertForbidden();
    $this->actingAs($this->author)->get($url)->assertOk()->assertSeeText('Write articles')
        ->assertDontSee('tickets.reply')->assertDontSeeText('Internal');
    $nonce = $this->actingAs($this->agent)->get($url)->assertOk()->assertSee('tickets.reply')->assertDontSee('articles.write')
        ->assertSee('http://127.0.0.1:8621/callback')->assertSeeText('No access')->assertSeeText('Deny')
        ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cache-Control', 'no-store, private')->viewData('nonce');
    foreach ([[], [99 => 'tickets.read'], [$this->private->id => 'articles.read'], [$this->docs->id => 'articles.write'],
        [$this->docs->id => 'tickets.read'], [$this->docs->id => ['articles.read']], [$this->docs->id => '']] as $permissions) {
        $this->postJson(route('anslet.mcp.decide'), compact('nonce', 'permissions') + mcpReadConsent($this->docs))->assertJsonValidationErrors('permissions');
    }
    $this->post(route('anslet.mcp.decide'), ['nonce' => $nonce, 'permissions' => ['']] + mcpReadConsent($this->docs))
        ->assertStatus(422)->assertSeeText('Choose access for at least one section.');
    $this->postJson(route('anslet.mcp.decide'), ['nonce' => $nonce, 'days' => 365] + mcpReadConsent($this->docs))->assertJsonValidationErrors(['days']);
    AnsletRoles::remove($this->agent, $this->agents);
    $this->post(route('anslet.mcp.decide'), compact('nonce') + mcpReadConsent($this->docs))->assertForbidden();
    $this->assertDatabaseCount('anslet_mcp_connections', 0);
});

it('keeps credentials out of the browser and enforces token authentication, origin checks and owner-only revocation', function () {
    config(['anslet.mcp.enabled' => true]);
    $this->artisan('anslet:doctor --strict')->expectsOutputToContain('Agent connections configured')->assertSuccessful();
    $this->actingAs($this->admin)->get(route('anslet.dashboard'))->assertOk()->assertSeeText('Agent connections');
    $this->get($this->index)->assertOk()->assertSee(url($this->endpoint))->assertSeeText('OAuth', false)
        ->assertDontSeeText('Copy token')->assertHeader('Cache-Control', 'no-store, private');
    $token = mcpToken($this->admin, [$this->docs->id => 'articles.read']);
    $connection = McpConnection::query()->sole();
    expect($token)->toMatch('/^anslet_[0-9a-f]{64}$/D')
        ->and($connection->token_hash)->toBe(hash('sha256', $token))
        ->and($connection->last_used_at)->toBeNull()
        ->and(serialize(session()->all()))->not->toContain($token);
    $this->get($this->index)->assertOk()->assertSeeText('Assistant')->assertDontSee($token)->assertDontSee($connection->token_hash);
    $this->postJson($this->endpoint, ['token' => $token])->assertUnauthorized()->assertHeader('WWW-Authenticate');
    mcpRequest('wrong', 'initialize')->assertUnauthorized();
    mcpRequest($token, 'initialize', [], ['Origin' => 'https://evil.example'])->assertForbidden();
    $this->actingAsGuest();
    mcpRequest($token, 'initialize', ['protocolVersion' => '2025-11-25'])->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'Anslet')->assertHeader('Cache-Control', 'no-store, private');
    expect(auth()->check())->toBeFalse()->and($connection->refresh()->last_used_at)->not->toBeNull();
    $this->postJson($this->endpoint, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Authorization' => "Bearer $token"])->assertStatus(202);
    mcpRequest($token, 'server/discover', ['_meta' => [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => [],
    ]], ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'server/discover'])
        ->assertOk()->assertJsonPath('result.resultType', 'complete');
    $this->actingAs($this->author)->get($this->index)->assertDontSeeText('Assistant');
    $this->delete($this->index.'/'.$connection->id)->assertNotFound();
    $this->actingAs($this->admin)->delete($this->index.'/'.$connection->id)->assertRedirect($this->index);
    mcpRequest($token, 'tools/list')->assertUnauthorized();
});

it('rechecks Spatie author membership and the active provider when using a connection', function () {
    config(['anslet.mcp.enabled' => true, 'anslet.roles.driver' => 'spatie', 'auth.providers.users.model' => SpatieUser::class]);
    auth()->forgetGuards();
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
    $role = Role::create(['name' => 'writers']);
    $user = SpatieUser::query()->findOrFail($this->author->id);
    $user->assignRole($role);
    $this->docs->knowledgeBaseSettings->update(['author_roles' => ['spatie-'.$role->id]]);
    $token = mcpToken($user, [$this->docs->id => 'articles.write']);
    mcpRequest($token, 'tools/list')->assertOk()->assertSee('save-article-draft');
    $user->removeRole($role);
    mcpRequest($token, 'tools/list')->assertForbidden();
    config(['auth.providers.users.model' => User::class]);
    auth()->forgetGuards();
    mcpRequest($token, 'tools/list')->assertUnauthorized();
});

it('saves drafts on the private disk and keeps Markdown and disk paths out of unrelated responses', function () {
    config([
        'anslet.mcp.enabled' => true,
        'anslet.knowledge-base.storage.driver' => 'disk', 'anslet.knowledge-base.storage.disk' => 'manuals',
        'anslet.knowledge-base.scout.driver' => 'external', 'filesystems.disks.manuals' => ['driver' => 'local'],
    ]);
    Storage::fake('manuals');
    app(EngineManager::class)->extend('external', /** @throws Throwable */ fn () => Mockery::mock(Engine::class));
    $token = mcpToken($this->author, [$this->docs->id => 'articles.write']);
    $section = ['section_id' => $this->docs->id];
    mcpTool($token, 'save-article-draft', $section + ['title' => 'Setup', 'markdown' => 'Draft on disk'])
        ->assertJsonPath('result.isError', false)->assertDontSee('Draft on disk');
    $draft = KnowledgeBaseArticle::query()->sole();
    expect($draft->markdown)->toBe('')->and($draft->storage_path)->not->toBeNull();
    mcpTool($token, 'list-articles', $section)->assertDontSee('Draft on disk');
    mcpTool($token, 'get-article', $section + ['article_id' => $draft->id])
        ->assertJsonPath('result.structuredContent.markdown', 'Draft on disk')->assertDontSee($draft->storage_path);
});

it('rechecks eligibility, expiry, host overrides and deleted accounts on every request', /** @throws Throwable */ function () {
    config(['anslet.mcp.enabled' => true]);
    $token = mcpToken($this->author, [$this->docs->id => 'articles.write']);
    mcpRequest($token, 'tools/list')->assertOk()->assertSee('save-article-draft');
    AnsletRoles::remove($this->author, $this->authors);
    mcpRequest($token, 'tools/list')->assertForbidden();
    $this->get($this->index)->assertOk()->assertSeeText('Revoke')->assertDontSeeText('Create connection');
    $this->get(route('anslet.mcp.authorize', mcpAuthorization()))->assertForbidden();
    Gate::define('anslet.connect-mcp', fn (User $user) => $user->is($this->author));
    mcpRequest($token, 'tools/list')->assertOk()->assertDontSee('save-article-draft');
    Gate::define('anslet.read-section', fn () => false);
    mcpTool($token, 'list-sections')->assertForbidden();
    $this->delete($this->index.'/'.McpConnection::query()->sole()->id)->assertRedirect();
    Gate::define('anslet.connect-mcp', fn () => true);
    $token = mcpToken($this->admin, [$this->private->id => 'articles.write']);
    Gate::define('anslet.connect-mcp', fn () => false);
    mcpRequest($token, 'tools/list')->assertForbidden();
    Gate::define('anslet.connect-mcp', fn () => true);
    $this->travel(7)->days();
    mcpRequest($token, 'tools/list')->assertUnauthorized();
    $token = mcpToken($this->admin, [$this->docs->id => 'articles.read']);
    mcpRequest($token, 'tools/list')->assertOk();
    $this->admin->delete();
    mcpRequest($token, 'tools/list')->assertUnauthorized();
});

it('filters discovery, direct calls and published content for a read-only connection', /** @throws Throwable */ function () {
    config(['anslet.mcp.enabled' => true]);
    $faq = Section::add('FAQs', SectionType::Faq, visibility: SectionVisibility::Public);
    $faq->faqs()->save(new Faq(['question' => 'Unfinished?', 'answer' => 'Draft answer']));
    $faq->faqs()->save((new Faq(['question' => 'How?', 'answer' => '**Easily**']))->forceFill(['is_published' => true]));
    $token = mcpToken($this->admin, [$this->docs->id => 'articles.read', $faq->id => 'faqs.read']);
    $this->post(route('anslet.articles.store', $this->docs), ['title' => 'Public', 'markdown' => 'Hello **there**', 'published' => 1])->assertRedirect();
    $this->post(route('anslet.articles.store', $this->docs), ['title' => 'Private', 'markdown' => 'Hidden', 'published' => 0])->assertRedirect();
    $draft = KnowledgeBaseArticle::query()->where('published', false)->sole();
    $published = KnowledgeBaseArticle::published()->sole();
    mcpRequest($token, 'tools/list')->assertOk()->assertJsonCount(4, 'result.tools')
        ->assertSee('list-faqs')->assertDontSee('save-article-draft')->assertDontSee('get-ticket');
    mcpTool($token, 'list-sections')->assertOk()->assertJsonCount(2, 'result.structuredContent.sections')
        ->assertSee('Manual')->assertDontSee('Internal')->assertDontSee('Helpdesk');
    mcpTool($token, 'list-faqs', ['section_id' => $faq->id])->assertOk()->assertSee('Easily')->assertDontSee('Unfinished');
    $section = ['section_id' => $this->docs->id];
    mcpTool($token, 'list-articles', $section)->assertOk()->assertSee('Public')->assertDontSee('Private');
    mcpTool($token, 'get-article', $section + ['article_id' => $draft->id])->assertJsonPath('result.isError', true)->assertDontSee('Hidden');
    mcpTool($token, 'get-article', $section + ['article_id' => $published->id])->assertJsonPath('result.structuredContent.text', 'Hello there')
        ->assertDontSee('created_by')->assertDontSee('storage_path');
    mcpTool($token, 'list-articles', ['section_id' => $this->private->id])->assertJsonPath('result.isError', true);
    mcpTool($token, 'save-article-draft', $section + ['title' => 'New', 'markdown' => 'No'])->assertStatus(400)->assertJsonPath('error.code', -32602);
    $published->publish_date = today()->addDay();
    $published->saveQuietly();
    mcpTool($token, 'list-articles', $section)->assertJsonCount(0, 'result.structuredContent.articles');
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
});

it('scopes draft reads and edits to the section and author and rejects stale or published writes', /** @throws Throwable */ function () {
    config(['anslet.mcp.enabled' => true]);
    $other = Section::add('Other', SectionType::KnowledgeBase, visibility: SectionVisibility::Public);
    $other->knowledgeBaseSettings()->create(['author_roles' => [$this->authors->key()]]);
    $token = mcpToken($this->author, [$this->docs->id => 'articles.write', $other->id => 'articles.read']);
    $input = ['section_id' => $this->docs->id, 'title' => 'Start', 'markdown' => 'First draft'];
    mcpTool($token, 'save-article-draft', ['section_id' => $other->id] + $input)->assertJsonPath('result.isError', true);
    mcpTool($token, 'save-article-draft', $input + ['published' => true])->assertJsonPath('result.isError', true);
    mcpTool($token, 'save-article-draft', $input + ['folder' => '../private'])->assertJsonPath('result.isError', true);
    mcpTool($token, 'save-article-draft', $input + ['folder' => 'setup'])->assertJsonPath('result.structuredContent.published', false);
    $draft = KnowledgeBaseArticle::query()->sole();
    expect($draft->created_by)->toBe((string) $this->author->id)->and($draft->path)->toBe('setup/start.md');
    $draft->forceFill(['intro' => 'My introduction', 'tags' => ['hello'], 'category' => 'Help'])->saveQuietly();

    // An unrelated admin browser session must never grant privileges to this token.
    $this->actingAs($this->admin)->post(route('anslet.articles.store', $this->docs), [
        'title' => 'Admin draft', 'markdown' => 'Secret', 'published' => 0,
    ])->assertRedirect();
    $hidden = KnowledgeBaseArticle::query()->whereKeyNot($draft->id)->sole();
    mcpTool($token, 'list-articles', ['section_id' => $this->docs->id])->assertSee('Start')->assertDontSee('Admin draft');
    mcpTool($token, 'get-article', ['section_id' => $this->docs->id, 'article_id' => $hidden->id])
        ->assertJsonPath('result.isError', true)->assertDontSee('Secret');
    mcpTool($token, 'get-article', ['section_id' => $other->id, 'article_id' => $draft->id])->assertJsonPath('result.isError', true);
    $target = ['section_id' => $this->docs->id, 'article_id' => $draft->id];
    $revision = mcpTool($token, 'get-article', $target)->assertJsonPath('result.structuredContent.markdown', 'First draft')
        ->json('result.structuredContent.revision');
    $update = ['markdown' => 'Second draft'] + $target + $input;
    mcpTool($token, 'save-article-draft', $update)->assertJsonPath('result.isError', true);
    $update += compact('revision');
    mcpTool($token, 'save-article-draft', ['article_id' => $hidden->id] + $update)->assertJsonPath('result.isError', true);
    mcpTool($token, 'save-article-draft', $update)->assertJsonPath('result.isError', false);
    expect($draft->refresh()->markdown)->toBe('Second draft')->and($draft->tags)->toBe(['hello'])
        ->and($draft->intro)->toBe('My introduction')->and($draft->category)->toBe('Help')->and($draft->published)->toBeFalse();
    mcpTool($token, 'save-article-draft', ['markdown' => 'Lost edit'] + $update)->assertJsonPath('result.isError', true);
    $update['revision'] = mcpTool($token, 'get-article', $target)->json('result.structuredContent.revision');
    $draft->published = true;
    $draft->saveQuietly();
    mcpTool($token, 'save-article-draft', $update)->assertJsonPath('result.isError', true);
    expect($draft->refresh()->published)->toBeTrue()->and($hidden->refresh()->markdown)->toBe('Secret');
    Gate::define('anslet.read-section', fn (User $user, Section $section) => $section->is($other));
    mcpTool($token, 'list-sections')->assertJsonCount(1, 'result.structuredContent.sections')->assertDontSee('Manual');
    mcpTool($token, 'save-article-draft', $input)->assertStatus(400);
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
});

it('keeps private ticket history within staff visibility and leaves read positions alone', function () {
    config(['anslet.mcp.enabled' => true]);
    $this->actingAs($this->customer)->post(route('anslet.tickets.store', $this->tickets), [
        'title' => 'Private request', 'message' => 'Please help',
    ])->assertRedirect();
    $ticket = Ticket::query()->sole();
    $token = mcpToken($this->agent, [$this->tickets->id => 'tickets.read']);
    $target = ['section_id' => $this->tickets->id, 'ticket_id' => $ticket->id];
    mcpRequest($token, 'tools/list')->assertOk()->assertJsonCount(3, 'result.tools')->assertDontSee('reply-to-ticket');
    mcpTool($token, 'list-tickets', ['section_id' => $this->tickets->id, 'box' => 'assigned'])->assertJsonPath('result.isError', true);
    mcpTool($token, 'list-tickets', ['section_id' => $this->tickets->id, 'box' => 'inbox'])->assertSee('Private request');
    mcpTool($token, 'get-ticket', $target)->assertSee('Please help')->assertDontSee('poster_id')->assertDontSee('email')
        ->assertJsonPath('result.structuredContent.revision', null);
    expect($ticket->readers()->count())->toBe(1);
    mcpTool($token, 'reply-to-ticket', $target + ['message' => 'Forbidden'])->assertStatus(400);
    $ticket->transferTo((string) $this->admin->id);
    mcpTool($token, 'get-ticket', $target)->assertJsonPath('result.isError', true)->assertDontSee('Please help');
    mcpTool($token, 'list-tickets', ['section_id' => $this->tickets->id, 'box' => 'inbox'])->assertDontSee('Private request');
    Gate::define('anslet.view-section', fn () => false);
    mcpRequest($token, 'tools/list')->assertForbidden();
});

it('sends one validated reply as the assigned user and refuses stale context, reassignment, closure or role loss', /** @throws Throwable */ function () {
    config(['anslet.mcp.enabled' => true, 'anslet.ticket_email.enabled' => true, 'anslet.ticket_email.reply_to' => 'help@example.test']);
    $this->actingAs($this->customer)->post(route('anslet.tickets.store', $this->tickets), [
        'title' => 'Invoice', 'message' => 'Where is it?',
    ])->assertRedirect();
    $ticket = Ticket::query()->sole();
    $target = ['section_id' => $this->tickets->id, 'ticket_id' => $ticket->id];
    $token = mcpToken($this->agent, [$this->tickets->id => 'tickets.reply']);
    $admin = mcpToken($this->admin, [$this->tickets->id => 'tickets.reply']);
    $ticket->transferTo((string) $this->agent->id);
    $this->tickets->ticketSettings->update(['email_enabled' => true]);
    Bus::fake();
    $reply = $target + ['message' => 'Check your **billing** tab.'];
    $revision = mcpTool($token, 'get-ticket', $target)->json('result.structuredContent.revision');
    mcpTool($admin, 'get-ticket', $target)->assertSee('Where is it?')->assertJsonPath('result.structuredContent.revision', null);
    mcpTool($admin, 'reply-to-ticket', $reply + compact('revision'))->assertJsonPath('result.isError', true);
    mcpTool($token, 'reply-to-ticket', ['message' => '---'] + $reply + compact('revision'))->assertJsonPath('result.isError', true);
    $this->tickets->ticketSettings->update(['agent_roles' => [$this->agents->key(), $this->authors->key()]]);
    mcpTool($token, 'reply-to-ticket', $reply + compact('revision'))->assertJsonPath('result.isError', true);
    $revision = mcpTool($token, 'get-ticket', $target)->json('result.structuredContent.revision');
    mcpTool($token, 'reply-to-ticket', $reply + compact('revision'))->assertJsonPath('result.isError', false);
    mcpTool($token, 'reply-to-ticket', $reply + compact('revision'))->assertJsonPath('result.isError', true);
    Bus::assertDispatchedTimes(SendTicketEmail::class);
    Bus::assertDispatched(SendTicketEmail::class, fn ($job) => $job->notice === Notice::Reply);
    expect($ticket->messages()->latest('id')->first()->user_id)->toBe((string) $this->agent->id);
    $revision = mcpTool($token, 'get-ticket', $target)->json('result.structuredContent.revision');
    $ticket->refresh()->transferTo(null);
    mcpTool($token, 'reply-to-ticket', $reply + compact('revision'))->assertJsonPath('result.isError', true);
    $ticket->transferTo((string) $this->agent->id);
    $ticket->closed_at = now();
    $ticket->save();
    mcpTool($token, 'reply-to-ticket', $reply + compact('revision'))->assertJsonPath('result.isError', true);
    AnsletRoles::assign($this->agent, $this->customers);
    AnsletRoles::remove($this->agent, $this->agents);
    mcpTool($token, 'reply-to-ticket', $reply + compact('revision'))->assertForbidden();
    $this->assertDatabaseCount('anslet_ticket_messages', 2);
});

it('connects through the Laravel MCP OAuth client at the configured support prefix after route caching', /** @throws Throwable */ function () {
    config(['anslet.mcp.enabled' => true]);
    $router = app('router');
    $routes = $router->getRoutes();
    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }
    $router->setCompiledRoutes($routes->compile());
    expect(route('anslet.mcp'))->toBe(url($this->endpoint));
    $this->actingAsGuest();
    // Loop the SDK's real protocol messages back through the host kernel without an external server.
    Http::fake(function (Request $request) {
        $headers = collect($request->headers())->map(fn ($values) => implode(', ', $values))->all();
        $params = [];
        if ($request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')) {
            parse_str($request->body(), $params);
        }
        $response = $this->call($request->method(), $request->url(), $params, server: $this->transformHeadersToServerVars($headers), content: $request->body());

        return Http::response($response->getContent(), $response->status(), $response->headers->all());
    });
    $oauth = Client::web(route('anslet.mcp'))->withOAuth(redirectUri: 'http://127.0.0.1:8399/callback')->oAuthClient();
    $url = $oauth->redirect()->getTargetUrl();
    $nonce = $this->actingAs($this->author)->get($url)->assertOk()->assertSeeText('Laravel MCP Client')->viewData('nonce');
    $callback = mcpCallback($this->post(route('anslet.mcp.decide'), compact('nonce') + mcpReadConsent($this->docs)));
    request()->query->replace($callback);
    $tokens = $oauth->exchangeCallback();
    $this->actingAsGuest();
    $client = Client::web(route('anslet.mcp'))->withToken($tokens->accessToken);
    expect($client->serverInfo()->name)->toBe('Anslet')
        ->and($client->tools()->keys()->all())->toBe(['list-sections', 'list-articles', 'get-article'])
        ->and($client->callTool('list-sections')->structuredContent['sections'][0]['name'])->toBe('Manual')
        ->and($client->callTool('list-articles', ['section_id' => $this->docs->id])->structuredContent['articles'])->toBe([]);
    $this->get($this->endpoint)->assertStatus(405);
});

it('advertises resource-specific OAuth metadata and restricts registration and the issuer origin', function () {
    config(['anslet.mcp.enabled' => true]);
    $resource = url($this->endpoint);
    $discovery = url('/.well-known/oauth-protected-resource'.$this->endpoint);
    $this->postJson($resource)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.$discovery.'", scope="mcp:use"');
    $this->getJson($discovery)->assertOk()->assertJsonPath('resource', $resource)->assertJsonPath('authorization_servers', [$resource]);
    $this->getJson('/.well-known/oauth-authorization-server'.$this->endpoint)->assertOk()
        ->assertJsonPath('issuer', $resource)->assertJsonPath('registration_endpoint', $resource.'/register')
        ->assertJsonPath('code_challenge_methods_supported', ['S256'])->assertJsonPath('scopes_supported', ['mcp:use']);
    foreach (['http://agent.test/login', 'https://agent.test/login#fragment', 'https://agent.test/login?state=1',
        'https://agent.test@untrusted.test/', 'https://*.agent.test/login', 'javascript:alert(1)'] as $url) {
        $this->postJson($resource.'/register', ['redirect_uris' => [$url]])->assertBadRequest()->assertJsonPath('error', 'invalid_redirect_uri');
    }
    $this->postJson($resource.'/register', ['redirect_uris' => ['https://agent.test/return'], 'grant_types' => ['client_credentials']])
        ->assertBadRequest()->assertJsonPath('error', 'invalid_client_metadata');
    $this->assertDatabaseCount('anslet_mcp_clients', 0);
    $this->getJson('https://untrusted.test/.well-known/oauth-protected-resource'.$this->endpoint)->assertNotFound();
});

it('binds the prompt to a verified client, PKCE, user and session, and handles denial without a grant', function () {
    config(['anslet.mcp.enabled' => true]);
    $this->actingAs($this->admin);
    $params = mcpAuthorization();
    foreach ([['resource' => 'https://elsewhere.test'], ['redirect_uri' => 'https://elsewhere.test/callback'],
        ['client_id' => 'unknown'], ['response_type' => 'token'], ['scope' => 'tickets.reply'], ['code_challenge' => 'bad'],
        ['code_challenge_method' => 'plain'], ['code_challenge_method' => null], ['state' => ['a']]] as $changes) {
        $this->get(route('anslet.mcp.authorize', $changes + $params))->assertBadRequest()->assertHeaderMissing('Location');
    }
    $this->get(route('anslet.mcp.authorize', array_diff_key($params, ['code_challenge' => 1])))->assertBadRequest();
    $url = route('anslet.mcp.authorize', $params);
    $decide = route('anslet.mcp.decide');
    $nonce = $this->get($url)->assertOk()->viewData('nonce');
    $this->post($decide, mcpReadConsent($this->docs))->assertForbidden();
    $this->actingAs($this->author)->post($decide, compact('nonce') + mcpReadConsent($this->docs))->assertForbidden();
    $denied = $this->actingAs($this->admin)->post($decide, [
        'nonce' => $nonce, 'decision' => 'deny', 'redirect_uri' => 'https://elsewhere.test/',
    ]);
    expect($denied->headers->get('Location'))->toStartWith($params['redirect_uri'].'?')
        ->and(mcpCallback($denied))->toBe(['error' => 'access_denied', 'state' => $params['state'], 'iss' => route('anslet.mcp')]);
    $this->post($decide, compact('nonce') + mcpReadConsent($this->docs))->assertForbidden();
    $nonce = $this->get($url)->viewData('nonce');
    $this->travel(11)->minutes();
    $this->post($decide, compact('nonce') + mcpReadConsent($this->docs))->assertForbidden();
    $this->assertDatabaseCount('anslet_mcp_connections', 0);
});

it('requires matching client, verifier, resource and redirect on a single-use, expiring authorization code', function () {
    config(['anslet.mcp.enabled' => true]);
    $params = mcpApproval($this->author, [$this->docs->id => 'articles.read']);
    $other = mcpRegistration();
    mcpExchange(['resource' => 'https://elsewhere.test/'] + $params)->assertBadRequest()->assertJsonPath('error', 'invalid_target');
    mcpExchange(['scope' => 'articles.write'] + $params)->assertBadRequest()->assertJsonPath('error', 'invalid_scope');
    mcpExchange(['client_secret' => 'unexpected'] + $params)->assertUnauthorized();
    mcpExchange(['code_verifier' => str_repeat('b', 64)] + $params)->assertBadRequest();
    mcpExchange(array_diff_key($params, ['code_verifier' => 1]))->assertBadRequest();
    mcpExchange(['client_id' => $other['client_id']] + $params)->assertBadRequest();
    mcpExchange(['redirect_uri' => 'http://127.0.0.1:8888/callback'] + $params)->assertBadRequest();
    expect(McpConnection::query()->sole()->token_hash)->toBeNull();
    $token = mcpExchange($params)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('scope', 'mcp:use')->assertJsonPath('token_type', 'Bearer')->json('access_token');
    mcpExchange($params)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
    mcpRequest($token, 'tools/list')->assertOk()->assertDontSee('save-article-draft');
    $expired = mcpApproval($this->author, [$this->docs->id => 'articles.read']);
    $this->travel(6)->minutes();
    mcpExchange($expired)->assertBadRequest();
});

it('rotates refresh tokens, invalidates old credentials and revokes a grant on refresh replay', function () {
    config(['anslet.mcp.enabled' => true]);
    $params = mcpApproval($this->author, [$this->docs->id => 'articles.read']);
    $issued = mcpExchange($params)->assertOk()->json();
    $grant = McpConnection::query()->sole();
    expect($issued['expires_in'])->toBeBetween(3595, 3600)
        ->and($grant->code_hash)->toBeNull()
        ->and($grant->refresh_hash)->not->toBe($issued['refresh_token']);
    $refresh = ['grant_type' => 'refresh_token', 'client_id' => $params['client_id'],
        'refresh_token' => $issued['refresh_token'], 'resource' => route('anslet.mcp')];
    mcpExchange(['resource' => 'https://elsewhere.test'] + $refresh)->assertBadRequest();
    mcpExchange(['client_id' => mcpRegistration()['client_id']] + $refresh)->assertBadRequest();
    mcpExchange(['scope' => 'tickets.reply'] + $refresh)->assertBadRequest();
    $rotated = mcpExchange($refresh)->assertOk()->json();
    expect($rotated['refresh_token'])->not->toBe($issued['refresh_token'])
        ->and($grant->fresh()->expires_at->equalTo($grant->expires_at))->toBeTrue();
    mcpRequest($issued['access_token'], 'tools/list')->assertUnauthorized();
    mcpRequest($rotated['access_token'], 'tools/list')->assertOk()->assertDontSee('save-article-draft');
    mcpExchange($refresh)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
    $this->assertDatabaseCount('anslet_mcp_connections', 0);
    mcpRequest($rotated['access_token'], 'tools/list')->assertUnauthorized();
    mcpExchange(['refresh_token' => $rotated['refresh_token']] + $refresh)->assertBadRequest();
});

it('refreshes an expired access token without extending the selected connection lifetime', function () {
    config(['anslet.mcp.enabled' => true]);
    $params = mcpApproval($this->author, [$this->docs->id => 'articles.read']);
    $issued = mcpExchange($params)->assertOk()->json();
    $grant = McpConnection::query()->sole();
    $this->travelTo($grant->expires_at->copy()->subMinutes(10));
    mcpRequest($issued['access_token'], 'tools/list')->assertUnauthorized();
    $refresh = ['grant_type' => 'refresh_token', 'client_id' => $params['client_id'], 'resource' => route('anslet.mcp')];
    $rotated = mcpExchange($refresh + ['refresh_token' => $issued['refresh_token']])->assertOk()->json();
    expect($rotated['expires_in'])->toBeBetween(598, 600);
    mcpRequest($rotated['access_token'], 'tools/list')->assertOk();
    $this->travelTo($grant->expires_at);
    mcpRequest($rotated['access_token'], 'tools/list')->assertUnauthorized();
    mcpExchange($refresh + ['refresh_token' => $rotated['refresh_token']])->assertBadRequest();
});

it('authenticates confidential clients and honours grant type limits, access expiry and manual revocation', function () {
    config(['anslet.mcp.enabled' => true]);
    $registration = $this->postJson(route('anslet.mcp.register'), ['redirect_uris' => ['https://agent.test/auth?product=anslet']])
        ->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'client_secret_basic')
        ->assertJsonPath('grant_types', ['authorization_code'])->json();
    $params = mcpApproval($this->author, [$this->docs->id => 'articles.read'], $registration);
    mcpExchange(['client_secret' => $registration['client_secret']] + $params)->assertUnauthorized()->assertHeader('WWW-Authenticate');
    $basic = 'Basic '.base64_encode($params['client_id'].':'.$registration['client_secret']);
    unset($params['client_id']);
    $token = mcpExchange($params, ['Authorization' => $basic])->assertOk()->assertJsonMissingPath('refresh_token')->json('access_token');
    $this->travel(61)->minutes();
    mcpRequest($token, 'tools/list')->assertUnauthorized();
    $this->travelBack();
    $params = mcpApproval($this->author, [$this->docs->id => 'articles.read']);
    $refresh = mcpExchange($params)->assertOk()->json('refresh_token');
    $this->delete($this->index.'/'.McpConnection::query()->latest('id')->firstOrFail()->id)->assertRedirect();
    mcpExchange(['grant_type' => 'refresh_token', 'refresh_token' => $refresh,
        'resource' => route('anslet.mcp'), 'client_id' => $params['client_id']])->assertBadRequest();
});

it('prunes abandoned registrations and expired approvals while retaining active connections', function () {
    config(['anslet.mcp.enabled' => true]);
    $token = mcpToken($this->admin, [$this->docs->id => 'articles.read']);
    mcpRegistration();
    mcpApproval($this->author, [$this->docs->id => 'articles.read']);
    McpClient::query()->update(['created_at' => now()->subDays(31)]);
    $this->travel(6)->minutes();
    $this->artisan('model:prune', ['--model' => [McpConnection::class, McpClient::class]])->assertSuccessful();
    $this->assertDatabaseCount('anslet_mcp_clients', 1);
    $this->assertDatabaseCount('anslet_mcp_connections', 1);
    mcpRequest($token, 'tools/list')->assertOk();
    $this->travel(8)->days();
    $this->artisan('model:prune', ['--model' => [McpConnection::class, McpClient::class]])->assertSuccessful();
    $this->assertDatabaseCount('anslet_mcp_clients', 0);
    $this->assertDatabaseCount('anslet_mcp_connections', 0);
});
