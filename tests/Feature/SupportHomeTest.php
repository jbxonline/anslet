<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Faq;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Anslet\Models\SupportHomeSettings;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->actingAsAdmin();
    $this->home = '/customer/help/start';
    $this->reader = (new User)->forceFill(['id' => 2, 'email' => 'reader@example.test']);
    $this->root = 'storage/framework/testing/home-'.Str::random(12);
    config(['anslet.knowledge_base.path' => $this->root.'/{slug}']);
});

afterEach(function () {
    File::deleteDirectory(base_path($this->root));
});

function homeAnswer(Section $section, string $question): Faq
{
    /** @var Faq $faq */
    $faq = $section->faqs()->save(new Faq(['question' => $question, 'answer' => '<p>Read the <b>instructions</b>.</p>']));
    $faq->is_published = true;
    $faq->save();

    return $faq;
}

it('shifts all positions exactly once, including ties, gaps and hidden sections', /** @throws Throwable */ function () {
    $first = Section::add('Forum', SectionType::Forum);
    Section::add('Old', SectionType::Chat)->update(['visibility' => 'hidden']);
    Section::add('News', SectionType::SystemFeed)->update(['position' => 7]);
    $store = route('anslet.sections.store');
    $details = ['name' => 'Start', 'type' => 'support_home', 'position' => 99, 'visibility' => 'registered'];

    $this->get('/ops/support')->assertSee('value="support_home"', false);
    $this->post($store, $details + ['slug' => 'forum'])->assertSessionHasErrors('slug');
    expect(Section::inDisplayOrder()->pluck('position')->all())->toBe([0, 0, 7]);

    $this->post($store, $details)->assertRedirect('/ops/support');
    $home = Section::inDisplayOrder()->first();
    expect($home->type)->toBe(SectionType::SupportHome)
        ->and(Section::inDisplayOrder()->pluck('position')->all())->toBe([0, 1, 1, 8]);
    $this->get('/customer/help')->assertRedirect($this->home);
    $this->get('/ops/support')->assertDontSee('value="support_home"', false)->assertSee('Support Home settings');
    $this->get(route('anslet.sections.edit', $first))->assertDontSee('value="support_home"', false)
        ->assertSee('min="1"', false);
    $this->get(route('anslet.sections.edit', $home))->assertSee('Support Home always appears first.');

    $update = route('anslet.sections.update', $home);
    $fields = ['name' => 'Start', 'slug' => 'start'];
    $this->put($update, $fields + ['type' => 'chat', 'position' => 2])->assertSessionHasErrors(['type', 'position']);
    $this->put(route('anslet.sections.update', $first), [
        'name' => 'Forum', 'slug' => 'forum', 'type' => 'support_home', 'position' => 0,
    ])->assertSessionHasErrors(['type', 'position']);

    $this->put($update, $fields + ['visibility' => 'hidden'])->assertRedirect('/ops/support');
    $this->get('/customer/help')->assertRedirect('/customer/help/forum');
    $this->get($this->home)->assertOk();
    $this->post($store, $details + ['slug' => 'second'])->assertSessionHasErrors('type');
    Section::add('More', SectionType::Faq);
    $this->put($update, $fields + ['visibility' => 'registered'])->assertRedirect('/ops/support');
    $this->get('/customer/help')->assertRedirect($this->home);
    expect(Section::inDisplayOrder()->pluck('position')->all())->toBe([0, 1, 1, 8, 9]);
});

it('enforces uniqueness in the database independently of the dashboard', /** @throws Throwable */ function () {
    Section::add('Start', SectionType::SupportHome);
    DB::table('anslet_sections')->insert(['type' => 'support_home', 'name' => 'Another', 'slug' => 'another']);
})->throws(UniqueConstraintViolationException::class);

it('recomputes the audience once per request for different readers with matching guide titles', /** @throws Throwable */ function () {
    Section::add('Start', SectionType::SupportHome);
    foreach (['sales', 'finance'] as $slug) {
        Section::add(ucfirst($slug), SectionType::KnowledgeBase);
        $folder = base_path($this->root.'/'.$slug);
        File::ensureDirectoryExists($folder);
        File::put($folder.'/invite.md', '# Invite your team');
    }
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $checks = [];
    Gate::define('anslet.read-section', function ($user, Section $section) use (&$checks) {
        $checks[] = $section->slug;

        return $section->slug === ($user->id === 2 ? 'sales' : 'finance');
    });

    $this->actingAsGuest()->get($this->home)->assertRedirect('/sign-in');
    $this->actingAs($this->reader)->get($this->home.'?query=invite')->assertOk()
        ->assertSee('/sales/read/invite')->assertDontSee('/finance/')->assertDontSee('Finance');
    expect($checks)->toBe(['sales', 'finance']);

    $other = (new User)->forceFill(['id' => 3, 'email' => 'other@example.test']);
    $this->actingAs($other)->get($this->home.'?query=invite')->assertOk()
        ->assertSee('/finance/read/invite')->assertDontSee('/sales/')->assertDontSee('Sales');
    expect($checks)->toBe(['sales', 'finance', 'sales', 'finance']);
});

it('only shows an empty Home to admins and inherits access without granting other sections', /** @throws Throwable */ function () {
    Section::add('Start', SectionType::SupportHome);
    $this->get($this->home)->assertOk()->assertSee('How can we help?')->assertSee('Add a section or change access')
        ->assertDontSee('role="search"', false);
    Section::add('Internal', SectionType::KnowledgeBase);
    Section::add('Staff', SectionType::Faq);
    Section::add('Releases', SectionType::SystemFeed);
    $forum = Section::add('Community', SectionType::Forum);

    $this->actingAs($this->reader)->get($this->home)->assertForbidden();
    $this->get('/customer/help')->assertForbidden();
    Gate::define('anslet.view-section', fn () => true);
    $this->get('/customer/help')->assertRedirect($this->home);
    $this->get($this->home)->assertOk()->assertSeeText('Community')->assertDontSee('profile-prompt"', false)
        ->assertDontSee('role="search"', false)->assertDontSee('Internal')->assertDontSee('Staff')->assertDontSee('Releases');
    $forum->update(['visibility' => 'hidden']);
    $this->get($this->home)->assertForbidden();
});

it('requires the reader grant for every deep link and never exposes drafts or editing', /** @throws Throwable */ function () {
    $home = Section::add('Start', SectionType::SupportHome);
    $faq = Section::add('Accounts', SectionType::Faq);
    $answer = homeAnswer($faq, 'Reset my password?');
    $faq->faqs()->save(new Faq(['question' => 'Hidden draft', 'answer' => 'Hidden answer']));
    $guides = Section::add('Guides', SectionType::KnowledgeBase);
    $dir = base_path($this->root.'/guides/team');
    File::ensureDirectoryExists($dir);
    File::put($dir.'/join.md', "# Join a team\n\nWelcome to the team.");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    Gate::define('anslet.read-section', fn () => true);
    $this->actingAs($this->reader)->get('/customer/help/accounts?faq='.$answer->id)
        ->assertOk()->assertSee('id="faq-'.$answer->id.'"  open', false)
        ->assertSee('Reset my password?')->assertDontSee('Hidden draft')->assertDontSee('Add FAQ')->assertDontSee('Unpublish');
    $this->get('/customer/help/guides')->assertOk()->assertSee('/browse/team');
    $this->get('/customer/help/guides/browse/team')->assertOk()->assertSee('Join a team');
    $this->get('/customer/help/guides?query=join')->assertOk()->assertSee('Join a team');
    $this->get('/customer/help/guides/read/team/join')->assertOk()->assertSee('Welcome to the team.');
    $this->get('/customer/help/guides/team/join.md')->assertRedirect('/customer/help/guides/read/team/join');
    $this->get(route('anslet.faqs.index', $faq))->assertForbidden();
    $this->patch(route('anslet.faqs.publication', [$faq, $answer]), ['published' => 0])->assertForbidden();
    $this->get(route('anslet.knowledge-base.index', $guides))->assertForbidden();
    $this->get(route('anslet.sections.edit', $home))->assertForbidden();
    $this->get('/ops/support')->assertForbidden();

    Gate::define('anslet.read-section', fn () => false);
    foreach (['start', 'accounts', 'guides', 'guides?query=join', 'guides/browse/team', 'guides/read/team/join', 'guides/team/join.md'] as $path) {
        $this->get('/customer/help/'.$path)->assertForbidden();
    }
});

it('selects dated guides and rotates published answers across readable sections before limiting', /** @throws Throwable */ function () {
    Section::add('Start', SectionType::SupportHome);
    $billing = Section::add('Billing', SectionType::Faq);
    $account = Section::add('Account', SectionType::Faq);
    $staff = Section::add('Team', SectionType::Faq);
    homeAnswer($staff, 'Private question');
    $billing->faqs()->save(new Faq(['question' => 'Draft question', 'answer' => 'Secret']));
    foreach (range(1, 5) as $i) {
        homeAnswer($billing, "Billing $i?");
        homeAnswer($account, "Account $i?");
    }
    foreach (['guides', 'training', 'private'] as $slug) {
        Section::add(ucfirst($slug), SectionType::KnowledgeBase);
        File::ensureDirectoryExists(base_path($this->root.'/'.$slug));
    }
    $root = base_path($this->root);
    File::put($root.'/private/note.md', "---\npublish_date: '2025-03-01'\n---\n# Staff instructions");
    File::put($root.'/guides/index.md', "---\npublish_date: '2025-03-01'\n---\n# Folder heading");
    File::put($root.'/guides/note.md', "---\npublish_date: '2025-02-01'\n---\n# New article");
    File::put($root.'/training/note.md', "---\npublish_date: '2025-01-01'\n---\n# Old article");
    File::put($root.'/training/future.md', "---\npublish_date: '2999-01-01'\n---\n# Future article");
    File::put($root.'/training/draft.md', "---\npublished: false\n---\n# Draft article");
    File::put($root.'/training/other.md', '# Undated article');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Gate::define('anslet.read-section', fn ($user, Section $section) => ! in_array($section->slug, ['private', 'team']));
    $this->actingAs($this->reader)->get($this->home)->assertOk()
        ->assertSeeInOrder(['Latest articles', 'New article', 'Feb 1, 2025', 'Old article'])
        ->assertDontSee('Undated article')->assertDontSee('Folder heading')->assertDontSee('Future article')
        ->assertDontSee('Draft article')->assertDontSee('Staff instructions')
        ->assertSeeInOrder(['Billing 1?', 'Account 1?', 'Billing 2?', 'Account 2?', 'Billing 3?'])
        ->assertDontSee('Account 3?')->assertDontSee('Private question')->assertDontSee('Draft question');

    $this->get($this->home.'?query=article')->assertOk()->assertSee('New article')->assertSee('Old article')
        ->assertSee('Undated article')->assertDontSee('Latest articles')->assertDontSee('Browse support');
    $this->get($this->home.'?query=private')->assertSee('No matching results');
    $this->get($this->home.'?query=staff')->assertSee('No matching results');
    $this->get($this->home.'?query=account')->assertSee('Account 5?')->assertDontSee('Billing 1?');
    $this->get($this->home.'?query[]=bad')->assertSessionHasErrors('query');
});

it('resolves shortcuts in editorial order and hides stale targets on the next read', /** @throws Throwable */ function () {
    $home = Section::add('Start', SectionType::SupportHome);
    $library = Section::add('Guides', SectionType::KnowledgeBase);
    $billing = Section::add('Billing', SectionType::Faq);
    $team = Section::add('Members', SectionType::Chat);
    $answer = homeAnswer($billing, 'Get my invoice?');
    $billing->faqs()->save(new Faq(['question' => 'Secret draft', 'answer' => 'Private']));
    $folder = base_path($this->root.'/guides');
    File::ensureDirectoryExists($folder);
    File::put($folder.'/open.md', '# Open your account');
    File::put($folder.'/close.md', '# Close your account');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $article = KnowledgeBaseArticle::query()->where('slug', 'open')->sole();
    $edit = route('anslet.sections.edit', $home);
    $this->get($edit)->assertOk()->assertSee('Open your account')->assertSee('Get my invoice?')->assertDontSee('Secret draft');

    $pins = ["article:$article->id", "faq:$answer->id", "section:$team->id"];
    $this->patch(route('anslet.sections.update', $home), [
        'name' => 'My help', 'slug' => 'start', 'shortcuts' => $pins, 'heading' => 'Help for <you>',
    ])->assertRedirect('/ops/support');
    $this->get($edit)->assertSee('value="'.$pins[1].'" selected', false);
    $this->get($this->home)->assertOk()->assertSee('Help for <you>')->assertDontSee('<you>', false)
        ->assertSeeInOrder(['Start here', 'Open your account', 'Get my invoice?', 'Members', 'Browse support', 'Explore guides', 'Close your account'])
        ->assertSee('/customer/help/guides/read/open')->assertSee('/customer/help/billing?faq='.$answer->id.'#faq-'.$answer->id)
        ->assertDontSee('Secret draft')->assertDontSee('Frequently asked questions');

    Gate::define('anslet.read-section', fn ($user, Section $section) => $section->is($library));
    $this->actingAs($this->reader)->get($this->home)->assertOk()->assertSee('Open your account')
        ->assertDontSee('Get my invoice?')->assertDontSee('billing?faq=')->assertDontSee('Members');
    $this->get($this->home.'?query=account')->assertSee('Open your account')->assertSee('Close your account');
    $this->get($this->home.'?query=invoice')->assertSee('No matching results');
    File::put($folder.'/open.md', '# Welcome aboard');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->get($this->home)->assertSeeInOrder(['Start here', 'Welcome aboard', 'Browse support']);
    File::delete($folder.'/open.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $answer->forceFill(['is_published' => false])->save();
    $team->update(['visibility' => 'hidden']);
    $this->actingAsAdmin()->get($this->home)->assertDontSee('Start here')->assertDontSee('Welcome aboard')
        ->assertDontSee('Get my invoice?')->assertDontSee('Members');
    $this->get($edit)->assertSee('This shortcut is unavailable');
});

it('rejects invalid, duplicate and unavailable shortcuts and supports clearing all three', /** @throws Throwable */ function () {
    $home = Section::add('Start', SectionType::SupportHome);
    $section = Section::add('Help', SectionType::Faq);
    /** @var Faq $draft */
    $draft = $section->faqs()->save(new Faq(['question' => 'Draft', 'answer' => 'Secret']));
    $url = route('anslet.sections.update', $home);
    $input = ['name' => 'Start', 'slug' => 'start'];
    $key = "section:$section->id";

    foreach ([['broken'], [$key, $key], ["faq:$draft->id"], ["section:$home->id"], [$key, null, null, null]] as $pins) {
        $this->put($url, $input + ['shortcuts' => $pins])->assertSessionHasErrors();
    }
    $this->put($url, $input + ['shortcuts' => ['', "faq:$draft->id", '']])->assertSessionHasErrors('shortcuts.1');
    $this->get(route('anslet.sections.edit', $home))->assertOk()
        ->assertSeeInOrder(['id="shortcut-1"', 'aria-describedby="shortcuts-1-error"', '</select>', 'id="shortcuts-1-error"', 'id="shortcut-2"'], false)
        ->assertDontSee('id="shortcuts-0-error"', false);
    $this->put($url, $input + ['shortcuts' => [$key, '', '']])->assertSessionMissing('errors');
    expect(SupportHomeSettings::query()->sole()->shortcuts)->toBe([$key]);
    $this->put($url, $input + ['shortcuts' => ['', '', '']])->assertSessionMissing('errors');
    expect(SupportHomeSettings::query()->sole()->shortcuts)->toBe([]);
});

it('sends only allowed IDs to Scout and rechecks stale search hits in the database', /** @throws Throwable */ function () {
    Section::add('Start', SectionType::SupportHome);
    $allowed = Section::add('Library', SectionType::KnowledgeBase);
    $private = Section::add('Private', SectionType::KnowledgeBase);
    foreach ([$allowed, $private] as $section) {
        File::ensureDirectoryExists(base_path($this->root.'/'.$section->slug));
        File::put(base_path($this->root.'/'.$section->slug.'/note.md'), '# '.$section->name.' guide');
    }
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $hits = KnowledgeBaseArticle::query()->pluck('id')->all();
    Gate::define('anslet.read-section', fn ($user, Section $section) => $section->is($allowed));
    $engine = $this->mock(Engine::class);
    app(EngineManager::class)->extend('test', fn () => $engine);
    config(['anslet.knowledge_base.scout.driver' => 'test']);
    $engine->shouldReceive('paginate')->once()->withArgs(fn ($builder) => $builder->whereIns === ['section_id' => [$allowed->id]])->andReturn($hits);
    $engine->shouldReceive('map')->once()->andReturnUsing(fn ($builder, $ids, $model) => $model->getScoutModelsByIds($builder, $ids));
    $engine->shouldReceive('getTotalCount')->andReturn(count($hits));

    $this->actingAs($this->reader)->get($this->home.'?query=guide')->assertOk()->assertSee('Library guide')->assertDontSee('Private guide');
});

it('paginates matching questions without sending a search to an inaccessible library', /** @throws Throwable */ function () {
    Section::add('Start', SectionType::SupportHome);
    $section = Section::add('Help', SectionType::Faq);
    Section::add('Secret', SectionType::KnowledgeBase);
    Gate::define('anslet.read-section', fn ($user, Section $source) => $source->is($section));
    config(['anslet.knowledge_base.scout.driver' => 'unavailable']);
    foreach (range(1, 11) as $i) {
        homeAnswer($section, "Question $i?");
    }
    $this->actingAs($this->reader)->get($this->home.'?query=question')->assertOk()
        ->assertSee('Question 10?')->assertDontSee('Question 11?')->assertSee('questions=2');
    $this->get($this->home.'?query=question&questions=2')->assertSee('Question 11?')->assertDontSee('Question 10?');
});

it('limits guest search, shortcuts and article links to public sources and enforces later changes', /** @throws Throwable */ function () {
    $home = Section::add('Start', SectionType::SupportHome);
    $home->update(['visibility' => 'public']);
    $faq = Section::add('Accounts', SectionType::Faq);
    $faq->update(['visibility' => 'public']);
    homeAnswer($faq, 'Join as a customer?');
    $faq->faqs()->save(new Faq(['question' => 'Join draft?', 'answer' => 'Not yet']));
    $team = Section::add('Staff', SectionType::Faq);
    $team->update(['visibility' => 'registered']);
    $secret = homeAnswer($team, 'Join as staff?');
    $guides = Section::add('Guides', SectionType::KnowledgeBase);
    $guides->update(['visibility' => 'public']);
    $folder = base_path($this->root.'/guides/team');
    File::ensureDirectoryExists($folder);
    File::put($folder.'/join.md', "# Join a team\n\nMembers guide.");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    SupportHomeSettings::query()->findOrFail(1)->update(['shortcuts' => ['faq:'.$secret->id]]);

    $this->actingAsGuest()->get($this->home)->assertOk()->assertSee('Join as a customer?')
        ->assertDontSee('Join as staff?')->assertDontSee('Join draft?')->assertDontSee('Start here');
    $this->get($this->home.'?query=join')->assertOk()->assertSee('Join as a customer?')->assertSee('Join a team')
        ->assertDontSee('Join as staff?')->assertDontSee('Join draft?');
    $this->get('/customer/help/accounts')->assertOk()->assertSee('Join as a customer?')->assertDontSee('Join draft?');
    $this->get('/customer/help/guides/browse/team')->assertOk()->assertSee('Join a team');
    $this->get('/customer/help/guides/read/team/join')->assertOk()->assertSee('Members guide.');
    $guides->update(['visibility' => 'hidden']);
    $this->get('/customer/help/guides/read/team/join')->assertRedirect('/sign-in');
    $this->get($this->home.'?query=join')->assertDontSee('Join a team');
    $this->actingAs($this->reader)->get($this->home)->assertSee('Join as staff?')->assertSee('Start here');
});
