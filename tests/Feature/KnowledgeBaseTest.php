<?php

use Anslet\AnsletServiceProvider;
use Anslet\Enums\SectionType;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\KnowledgeBaseImage;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;
use Laravel\Scout\Engines\DatabaseEngine;
use Laravel\Scout\Engines\Engine;
use Laravel\Scout\Jobs\MakeSearchable;
use Laravel\Scout\Jobs\RemoveFromSearch;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->section = Section::add('Getting started', SectionType::KnowledgeBase);
    $this->index = '/customer/help/getting-started';
    $this->base = 'storage/framework/testing/kb-'.Str::random(10);
    $this->path = $this->base.'/{slug}';
    $this->root = base_path($this->base);
    $this->folder = $this->root.'/getting-started';
    File::ensureDirectoryExists($this->folder);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('keeps source folders and indexing instructions out of the reader', function () {
    expect((new KnowledgeBaseArticle)->searchableUsing())->toBeInstanceOf(DatabaseEngine::class);
    $this->actingAsAdmin()->get('/ops/support')->assertSee(url($this->index));
    $this->get($this->index)->assertOk()
        ->assertSee('No articles yet')
        ->assertDontSee('/docs/knowledgebase/getting-started/')
        ->assertDontSee('php artisan anslet:knowledge-base:index');
    $this->get(route('anslet.sections.edit', $this->section))->assertSee('/docs/knowledgebase/getting-started/');
});

it('shows a literal author as escaped text without looking up a user', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/index.md', "---\nauthor: 'Taylor & <Friends>'\n---\nAn introduction.");
    File::put($this->folder.'/note.md', "---\nauthor: Help team\n---\n# Note\n\nThe body.");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertOk()->assertSee('By Taylor & <Friends>')
        ->assertDontSee('<Friends>', false)->assertDontSee('author:');
    $this->get($this->index.'/read/note')->assertOk()->assertSeeInOrder(['Note', 'By Help team', 'The body.']);
    expect(Blade::render('<x-anslet::author author="Contributor" class="compact" />'))
        ->toContain('By Contributor', 'compact', 'anslet-author')->not->toContain('<img');
});

it('resolves bylines using the current user provider without exposing private identifiers', function (bool $byId) {
    $this->loadLaravelMigrations();
    config(['anslet.knowledge_base.path' => $this->path, 'auth.providers.users.model' => User::class]);
    $writer = User::query()->forceCreate(['name' => 'Morgan Jones', 'email' => 'writer@example.test', 'password' => 'unused']);
    $reference = $byId ? $writer->getKey() : $writer->getAttribute('email');
    File::makeDirectory($this->folder.'/courses');
    File::put($this->folder.'/courses/index.md', "---\nauthor: $reference\n---\nAn introduction.");
    File::put($this->folder.'/courses/note.md', "---\nauthor: $reference\n---\n# Note\n\nThe body.");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    $article = KnowledgeBaseArticle::query()->where('slug', 'note')->sole();
    expect($article->author)->toBe((string) $reference)
        ->and($article->toArray())->not->toHaveKey('author')
        ->and($article->toSearchableArray() + $article->scoutMetadata())->not->toHaveKey('author')
        ->and($article->body)->toBe('The body.');
    $this->actingAsAdmin()->get($this->index.'/browse/courses')->assertOk()
        ->assertSee('By Morgan Jones')->assertDontSee($writer->getAttribute('email'));
    $writer->forceFill(['name' => 'New name'])->save();
    $this->get($this->index.'/read/courses/note')->assertOk()->assertSee('By New name')
        ->assertDontSee($writer->getAttribute('email'))->assertDontSee('<img', false);
    $writer->delete();
    $this->get($this->index.'/read/courses/note')->assertOk()->assertDontSee('class="anslet-author"', false)
        ->assertDontSee($writer->getAttribute('email'))->assertDontSee('New name');
})->with(['numeric ID' => true, 'email' => false]);

it('indexes references to private images once and skips every img tree', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::ensureDirectoryExists($this->folder.'/img/icons');
    File::ensureDirectoryExists($this->folder.'/payments/IMG');
    File::put($this->folder.'/img/index.md', 'Should never appear');
    File::put($this->folder.'/img/icons/hidden.md', 'Hidden document');
    File::put($this->folder.'/payments/IMG/note.md', 'Hidden note');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><title>Private drawing</title></svg>';
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
    File::put($this->folder.'/img/icons/billing.svg', $svg);
    File::put($this->folder.'/img/example.png', base64_decode($png));
    File::put($this->folder.'/img/unused.svg', $svg);
    $reference = '/'.$this->base.'/getting-started/img/icons/billing.svg';
    File::put($this->folder.'/payments/index.md', "---\ncategory: payments\nfeatured_image: $reference\nicon: cloud-arrow-up\n---\nAccount billing");
    File::put($this->folder.'/payments/order.md', <<<MD
    ---
    title: Check an order
    icon: receipt
    featured_image: img/icons/billing.svg
    ---
    # Check an order

    Open your receipt.

    ![Statement](../img/example.png)
    ![Payment]($reference)
    MD);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
    $this->assertDatabaseCount('anslet_knowledge_base_folders', 2);
    $this->assertDatabaseCount('anslet_knowledge_base_images', 2);
    $article = KnowledgeBaseArticle::query()->where('slug', 'order')->sole();
    expect($article->featuredImage->path)->toBe('img/icons/billing.svg')
        ->and($article->body)->toBe('Open your receipt.')
        ->and(json_encode($article->toSearchableArray() + $article->scoutMetadata()))->not->toContain('base64', 'featured_image', 'svg', 'icon', 'receipt.svg');
    File::deleteDirectory($this->folder.'/img');
    $uri = 'data:image/svg+xml;base64,'.base64_encode($svg);
    $this->actingAsAdmin()->get($this->index)->assertOk()->assertSee($uri)
        ->assertSee('data-icon="cloud-arrow-up"', false)->assertSee('Font Awesome Free')
        ->assertSeeInOrder(['<span>Section</span>', '<h2>Payments</h2>'], false)
        ->assertDontSee('Should never appear')->assertDontSee('/browse/img');
    $this->get($this->index.'/browse/payments')->assertOk()->assertSee($uri)->assertSee('data-icon="receipt"', false);
    $this->get($this->index.'/read/payments/order')->assertOk()->assertSee($uri)
        ->assertSee('src="data:image/png;base64,'.$png.'" alt="Statement"', false)
        ->assertSee('src="'.$uri.'" alt="Payment"', false)
        ->assertDontSee('img/icons/billing.svg')->assertDontSee('Private drawing')->assertDontSee('featured_image');
    $this->get($this->index.'?query=order')->assertOk()->assertSee($uri);
    $this->get($this->index.'/browse/img')->assertNotFound();
    $this->get($this->index.'/browse/payments/IMG')->assertNotFound();
    $this->get($this->index.'/img/index.md')->assertNotFound();
    $this->get($this->index.'?query=hidden')->assertSee('No matching articles');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    expect(KnowledgeBaseImage::query()->count())->toBe(0);
    $this->get($this->index.'/read/payments/order')->assertOk()->assertDontSee('data:image/')->assertDontSee('img/example.png');
});

it('never reads symlinks, other sections or disguised files as images or icons', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::makeDirectory($this->folder.'/img');
    File::makeDirectory($this->root.'/private');
    $secret = '<svg xmlns="http://www.w3.org/2000/svg"><title>Confidential</title></svg>';
    File::put($this->root.'/private/key.svg', $secret);
    File::put($this->folder.'/img/fake.png', 'plain text');
    symlink($this->root.'/private/key.svg', $this->folder.'/img/link.svg');
    symlink($this->root.'/private', $this->folder.'/img/alias');
    File::put($this->folder.'/intro.md', <<<'MD'
    ---
    featured_image: img/../../private/key.svg
    icon: ../../private/key
    ---
    ![A](img/link.svg)
    ![B](img/alias/key.svg)
    ![C](img/fake.png)
    ![D](img/%2e%2e/%2e%2e/private/key.svg)
    ![E](https://example.test/public.png)
    ![F](/images/public.png)
    MD);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_images', 0);
    $this->actingAsAdmin()->get($this->index.'/read/intro')->assertOk()
        ->assertSee('data-icon="file-text"', false)->assertSee('https://example.test/public.png')->assertSee('src="/images/public.png"', false)
        ->assertDontSee('private/key')->assertDontSee('data:image/')->assertDontSee('Confidential');
});

it('separates searchable metadata and publication details from the article text', function (string $driver) {
    config(['anslet.knowledge_base.path' => $this->path, 'anslet.knowledge_base.scout.driver' => $driver]);
    File::put($this->folder.'/order.md', <<<'MD'
    ---
    title: "Review an order"
    category: sales-team
    tags: [Stripe, payment history, Stripe, "  renewal  "]
    publish_date: '2022-03-04'
    published: true
    featured_image: /docs/knowledge-base/img/billing.svg
    icon: calendar-check
    intro: Check your balance.
    ---
    # Review an order

    Read the **invoice**.
    MD);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $article = KnowledgeBaseArticle::query()->sole();
    expect($article->toSearchableArray())->toBe([
        'title' => 'Review an order', 'path' => 'order.md', 'body' => 'Read the invoice.',
        'category' => 'sales-team', 'tags' => ['Stripe', 'payment history', 'renewal'], 'intro' => 'Check your balance.',
    ])->and($article->scoutMetadata())->toBe([
        'section_id' => $this->section->id, 'published' => true, 'publish_date' => '2022-03-04',
    ])->and($article->markdown)->not->toContain('---', 'featured_image', 'Stripe');
    $this->actingAsAdmin()->get($this->index.'/read/order')->assertOk()
        ->assertDontSeeText('Stripe')->assertDontSeeText('publish_date')->assertDontSeeText('2022-03-04')
        ->assertDontSeeText('calendar-check')->assertDontSeeText('Check your balance.');
    foreach (['stripe', 'payment+history', 'sales', 'balance'] as $query) {
        $this->get($this->index.'?query='.$query)->assertSee('Review an order')->assertSee('Sales team');
    }
    foreach (['calendar-check', 'featured_image', '2022-03-04', 'published'] as $query) {
        $this->get($this->index.'?query='.$query)->assertSee('No matching articles');
    }
})->with(['database', 'collection']);

it('prunes unpublished articles and sections and releases scheduled content on reindex', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    $this->travelTo(today()->setDate(2026, 12, 27));
    File::makeDirectory($this->folder.'/internal');
    File::put($this->folder.'/internal/index.md', '# Internal');
    File::put($this->folder.'/internal/private.md', '# Private');
    File::put($this->folder.'/draft.md', '# Draft');
    File::put($this->folder.'/planned.md', "---\npublish_date: 2026-12-28\n---\n# Scheduled");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 3);
    File::put($this->folder.'/internal/index.md', "---\npublished: false\n---\n# Internal");
    File::put($this->folder.'/draft.md', "---\npublished: 'false'\n---\n# Draft");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
    $this->actingAsAdmin()->get($this->index.'/browse/internal')->assertNotFound();
    $this->get($this->index.'/read/internal/private')->assertNotFound();
    $this->get($this->index.'/read/draft')->assertNotFound();
    $this->get($this->index.'?query=private')->assertSee('No matching articles');
    $this->travel(1)->day();
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->get($this->index.'/read/planned')->assertOk()->assertSee('Scheduled');
});

it('renders the overview, immediate folders and direct articles in order at every level', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::ensureDirectoryExists($this->folder.'/learning/basics');
    File::makeDirectory($this->folder.'/team-plans');
    File::put($this->folder.'/index.md', "# Help centre\n\nWelcome to **Anslet**.\n\n[First course](learning/index.md)");
    File::put($this->folder.'/learning/index.md', <<<'MD'
    ---
    title: Learn the essentials
    category: Course
    icon: graduation-cap
    ---
    # Old heading

    Start **here** and
    build your skills.

    [Try a lesson](basics/lesson.md?mode=quick#start) or [go home](../index.md).
    MD);
    File::put($this->folder.'/learning/basics/index.markdown', "# First lessons\n\nTake your pick.");
    File::put($this->folder.'/learning/basics/lesson.md', '# Lesson one');
    File::put($this->folder.'/learning/checklist.md', "Before you begin.\n\nMore details.");
    File::put($this->folder.'/welcome.md', <<<'MD'
    ---
    title: "Welcome: day one"
    category: Tutorial
    icon: bolt
    intro: Read this first.
    other: never display this
    ---
    # Original title

    Actual article body.
    MD);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    File::deleteDirectory($this->folder);

    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertSeeInOrder(['<h1>Help centre', 'Welcome to <strong>Anslet</strong>', 'aria-label="Sections"',
            'Course', 'Learn the essentials', 'Start here and build your skills.', 'Team Plans', 'aria-label="Articles"',
            'Tutorial', 'Welcome: day one', 'Read this first.'], false)
        ->assertSee('data-icon="graduation-cap"', false)->assertSee('data-icon="bolt"', false)
        ->assertSee('href="'.url($this->index.'/browse/learning').'"', false)
        ->assertSee('href="'.url($this->index.'/read/welcome').'"', false)
        ->assertDontSee('Actual article body')->assertDontSee('Old heading')->assertDontSee('First lessons')
        ->assertDontSee('Lesson one')->assertDontSee('Try a lesson')->assertDontSee('.md')->assertDontSee('never display this');

    $this->get($this->index.'/browse/learning')->assertOk()
        ->assertSeeInOrder(['<h1>', 'Learn the essentials', '<strong>here</strong>', 'Try a lesson', 'First lessons', 'Take your pick.', 'Checklist', 'Before you begin.'], false)
        ->assertSee(url($this->index.'/read/learning/basics/lesson?mode=quick#start'))
        ->assertSee('href="'.url($this->index).'">go home', false)
        ->assertDontSee('More details.')->assertDontSee('Lesson one')->assertDontSee('Old heading')->assertDontSee('.md');
    $this->get($this->index.'/learning/index.md')->assertRedirect($this->index.'/browse/learning');
    $this->get($this->index.'/index.md')->assertRedirect($this->index);
    $this->get($this->index.'/browse/learning/basics')->assertOk()
        ->assertSee('Lesson one')->assertDontSee('Checklist')->assertDontSee('No articles yet');
    $lesson = $this->get($this->index.'/read/learning/basics/lesson')->assertOk()
        ->assertSeeInOrder(['aria-label="Breadcrumb"', 'Getting started', 'Learn the essentials', 'First lessons', '<h1>Lesson one</h1>'], false)
        ->assertSee(url($this->index.'/browse/learning/basics'))->assertDontSee('.md');
    $trail = Str::betweenFirst($lesson->getContent(), 'aria-label="Breadcrumb">', '</nav>');
    expect(Str::squish(strip_tags($trail)))->toBe('Getting started / Learn the essentials / First lessons');
    $this->get($this->index.'/read/welcome')->assertOk()->assertSee('Welcome: day one')->assertSee('Actual article body.')
        ->assertDontSee('Original title')->assertDontSee('Read this first.')->assertDontSee('never display this')->assertDontSee('.md');
    $this->get($this->index.'?query=essentials')->assertOk()->assertSee('Learn the essentials')
        ->assertSee(url($this->index.'/browse/learning'))->assertDontSee('.md');
    $this->get($this->index.'?query=never+display+this')->assertSee('No matching articles');
});

it('indexes empty and intermediary folders while ignoring hidden and linked directories', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::ensureDirectoryExists($this->folder.'/team-guides/empty');
    File::makeDirectory($this->folder.'/.hidden');
    File::put($this->folder.'/.hidden/secret.md', 'Secret');
    symlink($this->folder.'/team-guides', $this->folder.'/alias');
    File::put($this->folder.'/index.md', 'This is the only page.');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertOk()->assertSee('Team Guides')
        ->assertDontSee('Alias')->assertDontSee('Hidden')->assertDontSee('No articles yet');
    $this->get($this->index.'/browse/team-guides')->assertOk()->assertSee('Empty')->assertDontSee('No articles yet');
    $this->get($this->index.'/browse/team-guides/empty')->assertOk()->assertSee('No articles yet');
    $this->get($this->index.'/browse/alias')->assertNotFound();
    $this->get($this->index.'/browse/.hidden')->assertNotFound();

    File::deleteDirectory($this->folder.'/team-guides');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->get($this->index.'/browse/team-guides')->assertNotFound();
    $this->get($this->index)->assertSee('This is the only page.')->assertDontSee('No articles yet')->assertDontSee('Team Guides');
});

it('escapes front matter and safely renders index content with fallback metadata', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::makeDirectory($this->folder.'/billing-info');
    File::put($this->folder.'/billing-info/index.md', <<<'MD'
    ---
    category: '<b>Billing</b>'
    icon: '<svg onload="alert(1)">'
    title: [unexpected]
    intro: '<img alt="Test" src="https://example.test/test">'
    ---
    Pay online.

    <script>alert(1)</script>

    [bad](javascript:alert(1))
    MD);
    File::put($this->folder.'/details.md', "\u{FEFF}---\r\ntitle: 'A & B'\r\n---\r\nA **short** note.");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertOk()->assertSee('Billing Info')->assertSee('A & B')
        ->assertSee('<b>Billing</b>')->assertSee('<img alt="Test" src="https://example.test/test">')->assertSee('A short note.')
        ->assertDontSee('<b>Billing</b>', false)->assertDontSee('<img alt="Test" src="https://example.test/test">', false)->assertDontSee('onload=');
    $overview = $this->get($this->index.'/browse/billing-info')->assertOk()->assertSee('Pay online.')
        ->assertDontSee('javascript:')->assertDontSee('No articles yet');
    expect(Str::after($overview->getContent(), '<body>'))->not->toContain('<script');
});

it('keeps the last snapshot when an overview has invalid YAML or is ambiguous', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::makeDirectory($this->folder.'/team');
    File::put($this->folder.'/team/index.md', '# Original');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    File::put($this->folder.'/team/index.md', "---\ntitle: [broken\n---\nReplacement");
    $this->artisan('anslet:knowledge-base:index')->expectsOutputToContain('team/index.md')->assertFailed();
    File::put($this->folder.'/team/index.md', '# Replacement');
    File::put($this->folder.'/team/index.markdown', '# Duplicate');
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    $this->actingAsAdmin()->get($this->index.'/browse/team')->assertOk()->assertSee('Original')->assertDontSee('Replacement');
});

it('disambiguates matching article slugs and keeps special folder names in the right section', /** @throws Throwable */ function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    $staff = Section::add('Staff', SectionType::KnowledgeBase);
    File::ensureDirectoryExists($this->folder.'/plan {id} #1');
    File::put($this->folder.'/plan {id} #1/one-two.md', '# First article');
    File::put($this->folder.'/plan {id} #1/one_two.md', '# Second article');
    File::makeDirectory($this->root.'/staff');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    $folder = 'plan%20%7Bid%7D%20%231';
    $this->actingAsAdmin()->get($this->index)->assertSee(url($this->index.'/browse/'.$folder));
    $this->get($this->index.'/browse/'.$folder)->assertOk()->assertSee(url($this->index.'/read/'.$folder.'/one-two-2'));
    $this->get($this->index.'/read/'.$folder.'/one-two')->assertOk()->assertSee('First article');
    $this->get($this->index.'/read/'.$folder.'/one-two-2')->assertOk()->assertSee('Second article');
    $this->get(route('anslet.sections.show', $staff).'/browse/'.$folder)->assertNotFound();
    $this->get(route('anslet.sections.show', $staff).'/read/'.$folder.'/one-two')->assertNotFound();
});

it('keeps article paths, search results and document IDs stable across section prefix changes', function (bool $override) {
    config([
        'anslet.knowledge_base.path' => $override ? '/unused' : $this->path,
        'anslet.knowledge_base.section_paths' => $override ? ['getting-started' => $this->path] : [],
    ]);
    File::makeDirectory($this->folder.'/account');
    File::put($this->folder.'/account/reset.md', '# Password reset');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $article = KnowledgeBaseArticle::query()->sole();
    expect($article->toSearchableArray()['path'])->toBe('account/reset.md');

    config(['anslet.base_url' => '/another/prefix']);
    $this->actingAsAdmin()->get(route('anslet.sections.edit', $this->section))->assertOk()
        ->assertSee('/getting-started/')->assertSee('name="type" disabled', false);
    $url = route('anslet.sections.update', $this->section);
    $details = ['name' => 'Getting started', 'slug' => 'getting-started'];
    $this->put($url, $details + ['type' => 'faq'])->assertSessionHasErrors('type');
    $this->put($url, $details)->assertRedirect('/ops/support');
    expect($this->section->refresh()->slug)->toBe('getting-started');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $reindexed = KnowledgeBaseArticle::query()->sole();
    expect($reindexed->id)->toBe($article->id)
        ->and($reindexed->toSearchableArray())->toBe($article->toSearchableArray());
    $this->get($this->index.'?query=password')->assertSee(url($this->index.'/read/account/reset'))->assertDontSee('.md');
    $this->get($this->index.'/account/reset.md')->assertRedirect($this->index.'/read/account/reset');
    $this->get($this->index.'/read/account/reset')->assertOk()->assertSee('Password reset')
        ->assertSee('href="'.url($this->index).'"', false);
    $this->get('/ops/support/sections/'.$this->section->id.'/knowledge-base/account/reset.md')
        ->assertRedirect($this->index.'/read/account/reset');
})->with(['default folder' => false, 'section override' => true]);

it('reads a literal path directly without appending the section slug', function () {
    $path = '/'.$this->base.'/blah';
    config(['anslet.knowledge_base.path' => $path]);
    File::makeDirectory($this->root.'/blah');
    File::put($this->root.'/blah/intro.md', "# Welcome\n\nDirect folder");
    File::put($this->folder.'/ignored.md', '# Wrong folder');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    expect(KnowledgeBaseArticle::query()->sole()->path)->toBe('intro.md');
    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertDontSee($path.'/')->assertSee('Welcome');
    $this->get($this->index.'/read/intro')->assertOk()->assertSee('Direct folder');
});

it('allows individual sections to override the path independently of the default folder', /** @throws Throwable */ function () {
    $staff = Section::add('Staff', SectionType::KnowledgeBase);
    config([
        'anslet.knowledge_base.path' => $this->path,
        'anslet.knowledge_base.section_paths' => ['staff' => '/'.$this->base.'/internal/handbook'],
    ]);
    File::ensureDirectoryExists($this->root.'/internal/handbook');
    File::put($this->root.'/internal/handbook/intro.md', '# Staff guide');
    File::put($this->folder.'/intro.md', '# Welcome');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertSee('Welcome')->assertDontSee('Staff guide');
    $this->get(route('anslet.sections.show', $staff))->assertOk()
        ->assertDontSee('/internal/handbook/')->assertSee('Staff guide')->assertDontSee('Welcome');

    config(['anslet.knowledge_base.section_paths.staff' => '/'.$this->base.'/getting-started']);
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    $this->assertDatabaseHas('anslet_knowledge_base_articles', ['section_id' => $staff->id, 'title' => 'Staff guide']);
});

it('indexes nested Markdown under section slugs and renders the indexed version safely', /** @throws Throwable */ function () {
    config(['anslet.knowledge_base.path' => '/'.$this->path.'/']);
    File::makeDirectory($this->folder.'/account');
    $path = $this->folder.'/account/first steps.MD';
    File::put($path, <<<'MD'
    # Your **first** login & setup

    Choose a **passphrase** and read [the guide](../more-help.markdown).

    <script>alert(1)</script>

    [bad](javascript:alert(2))
    MD);
    File::put($this->folder.'/more-help.markdown', "See the help desk.\n");
    File::put($this->folder.'/.secret.md', 'Hidden');
    File::put($this->folder.'/notes.txt', 'Wrong extension');
    File::put($this->root.'/loose.md', 'Outside the section');
    symlink($this->root.'/loose.md', $this->folder.'/link.md');
    Section::add('Billing', SectionType::Faq);
    File::makeDirectory($this->root.'/billing');
    File::put($this->root.'/billing/faq.md', 'Wrong type');

    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
    $this->assertDatabaseHas('anslet_knowledge_base_articles', [
        'title' => 'Your first login & setup',
        'path' => 'account/first steps.MD',
        'body' => "Choose a passphrase and read the guide.\nbad",
    ]);
    File::delete($path);
    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertSee('More Help')->assertDontSee('Your first login & setup')
        ->assertSee(url($this->index.'/browse/account'));
    $this->get($this->index.'/browse/account')->assertOk()->assertSee('Your first login & setup')
        ->assertSee(url($this->index.'/read/account/first-steps'))->assertDontSee('More Help');
    $this->get($this->index.'/account/first%20steps.MD')->assertRedirect($this->index.'/read/account/first-steps');
    $article = $this->get($this->index.'/read/account/first-steps')->assertOk()
        ->assertSee('<h1>Your first login &amp; setup</h1>', false)
        ->assertSee('<strong>passphrase</strong>', false)
        ->assertSee('href="'.url($this->index.'/read/more-help').'"', false)
        ->assertDontSee('.markdown"')->assertDontSee('first steps.MD')
        ->assertDontSee('javascript:', false);
    expect(Str::after($article->getContent(), '<body>'))->not->toContain('<script');
    $this->get($this->index.'/link.md')->assertNotFound();
});

it('handles route placeholders and reserved characters in documentation filenames', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/user {id} #1.md', '# Look up a user');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    $url = $this->index.'/read/user-id-1';
    $this->actingAsAdmin()->get($this->index)->assertOk()->assertSee(url($url));
    $this->get($this->index.'/user%20%7Bid%7D%20%231.md')->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('Look up a user');
});

it('updates, renames and prunes articles on a repeatable rebuild', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/intro.md', '# Welcome');
    File::put($this->folder.'/old.md', '# Move me');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $id = KnowledgeBaseArticle::query()->where('title', 'Welcome')->sole()->id;

    File::put($this->folder.'/intro.md', "# Updated\n\nNew content");
    File::move($this->folder.'/old.md', $this->folder.'/new.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 2);
    $this->assertDatabaseHas('anslet_knowledge_base_articles', ['id' => $id, 'title' => 'Updated', 'body' => 'New content']);
    $this->actingAsAdmin()->get($this->index.'/old.md')->assertNotFound();
    $this->get($this->index.'/read/old')->assertNotFound();
    $this->get($this->index.'/read/new')->assertOk();

    File::deleteDirectory($this->folder);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
});

it('preserves the previous index on a configuration error', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/intro.md', '# Keep me');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    File::delete($this->folder.'/intro.md');

    config(['anslet.knowledge_base.scout.driver' => 'unknown']);
    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    config(['anslet.knowledge_base.scout.driver' => 'database']);
    foreach (['', '../', $this->path.'/missing'] as $path) {
        config(['anslet.knowledge_base.path' => $path]);
        $this->artisan('anslet:knowledge-base:index')->assertFailed();
    }
    $this->assertDatabaseHas('anslet_knowledge_base_articles', ['title' => 'Keep me']);
});

it('can follow the host Scout engine or override it for knowledge base articles only', function () {
    config(['scout.driver' => 'collection', 'anslet.knowledge_base.scout.driver' => null]);
    $article = new KnowledgeBaseArticle;
    expect($article->searchableUsing())->toBeInstanceOf(CollectionEngine::class);

    config(['anslet.knowledge_base.scout.driver' => 'database']);
    expect($article->searchableUsing())->toBeInstanceOf(DatabaseEngine::class)
        ->and(app(EngineManager::class)->engine())->toBeInstanceOf(CollectionEngine::class);
});

it('provides the selected article index settings without publishing Scout config', function (string $driver, array $filter) {
    config(['anslet.knowledge_base.scout.driver' => $driver, 'scout.driver' => 'database']);
    $this->app->register(AnsletServiceProvider::class, force: true);

    expect(config("scout.$driver.index-settings"))->toBe([
        KnowledgeBaseArticle::class => ['searchableAttributes' => ['title', 'path', 'body', 'category', 'tags', 'intro']] + $filter,
    ])->and(config('scout.driver'))->toBe('database');
})->with([
    ['algolia', ['attributesForFaceting' => ['filterOnly(section_id)']]],
    ['meilisearch', ['filterableAttributes' => ['section_id']]],
]);

it('respects the host Scout settings and leaves unrelated indexes alone', function (string $key) {
    $host = ['searchableAttributes' => ['title'], 'ranking' => ['typo', 'words']];
    config([
        'scout.driver' => 'algolia',
        'scout.prefix' => 'host_',
        'anslet.knowledge_base.scout.driver' => null,
        'scout.algolia.index-settings' => ['other' => ['custom' => true], $key => $host],
    ]);
    $this->app->register(AnsletServiceProvider::class, force: true);

    expect(config('scout.algolia.index-settings'))->toBe([
        'other' => ['custom' => true],
        $key => $host + ['attributesForFaceting' => ['filterOnly(section_id)']],
    ])->and(config('scout.meilisearch.index-settings'))->toBe([]);
})->with([KnowledgeBaseArticle::class, 'anslet_knowledge_base_articles', 'host_anslet_knowledge_base_articles']);

it('limits browsing, search and direct links to the selected section', /** @throws Throwable */ function (string $driver) {
    config([
        'anslet.knowledge_base.path' => $this->path,
        'anslet.knowledge_base.scout.driver' => $driver,
        'scout.driver' => 'null',
    ]);
    Section::add('Staff', SectionType::KnowledgeBase);
    File::makeDirectory($this->root.'/staff');
    File::put($this->root.'/staff/intro.md', "# Internal\n\nPassword");
    File::put($this->root.'/staff/private.md', '# Private');
    File::put($this->folder.'/intro.md', "# Welcome\n\nReset your **password**.");
    File::put($this->folder.'/access.md', '# Sign in');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index)->assertOk()
        ->assertSee('Welcome')->assertSee('Sign in')->assertDontSee('Internal')->assertDontSee('Private');
    $this->get($this->index.'?query=PaSsWoRd')->assertOk()
        ->assertSee('Welcome')->assertDontSee('Internal')->assertDontSee('Sign in');
    $this->get($this->index.'?query=access')->assertSee('Sign in')->assertDontSee('Welcome');
    $this->get($this->index.'?query=Private')->assertSee('No matching articles');
    $this->get($this->index.'?query='.$this->section->id)->assertSee('No matching articles');
    $this->get($this->index.'/read/intro')->assertOk()->assertSee('Welcome')->assertDontSee('Internal');
    $this->get($this->index.'/read/private')->assertNotFound();
    $this->get($this->index.'/private.md')->assertNotFound();

    File::delete($this->folder.'/intro.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->get($this->index.'?query=Password')->assertSee('No matching articles');
})->with(['database', 'collection']);

it('populates Scout on a driver switch and removes inactive sections from both indexes', function () {
    config(['anslet.knowledge_base.path' => $this->path, 'scout.prefix' => 'host_']);
    File::put($this->folder.'/start.md', "# Welcome\n\n**Hello**");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $id = KnowledgeBaseArticle::query()->sole()->id;

    $engine = $this->mock(Engine::class);
    app(EngineManager::class)->extend('test', fn () => $engine);
    config(['anslet.knowledge_base.scout.driver' => 'test']);
    $engine->shouldReceive('update')->once()->withArgs(function ($articles) {
        $article = $articles->sole();
        expect($article)->toBeInstanceOf(KnowledgeBaseArticle::class)
            ->and($article->searchableAs())->toBe('host_anslet_knowledge_base_articles')
            ->and($article->toSearchableArray())->toBe([
                'title' => 'Welcome', 'path' => 'start.md', 'body' => 'Hello',
                'category' => null, 'tags' => [], 'intro' => 'Hello',
            ])
            ->and($article->scoutMetadata())->toBe(['section_id' => $this->section->id, 'published' => true, 'publish_date' => null]);

        return true;
    });
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();

    $engine->shouldReceive('delete')->once()->withArgs(fn ($articles) => $articles->sole()->id === $id);
    $this->section->forceFill(['is_active' => false])->save();
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
});

it('honours the host queue for external Scout updates and deletions', function () {
    Queue::fake();
    config(['anslet.knowledge_base.path' => $this->path, 'scout.queue' => true]);
    File::put($this->folder.'/start.md', '# Welcome');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Queue::assertNothingPushed();

    $engine = $this->mock(Engine::class);
    app(EngineManager::class)->extend('test', fn () => $engine);
    config(['anslet.knowledge_base.scout.driver' => 'test']);
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Queue::assertPushed(MakeSearchable::class, 1);

    File::delete($this->folder.'/start.md');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Queue::assertPushed(RemoveFromSearch::class, 1);
});

it('searches titles, paths and body text through the default Scout engine', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/intro.md', "# Account\n\nGet a 30% discount!");
    File::put($this->folder.'/sales.md', "# Discounts\n\nCheck promotion_code");
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index.'?query=discount')->assertSeeText('Discounts')->assertSeeText('Account');
    $this->get($this->index.'?query=account')->assertSeeText('Account')->assertDontSeeText('Discounts');
    $this->get($this->index.'?query=get+a+30')->assertSeeText('Account')->assertDontSeeText('Discounts');
    $this->get($this->index.'?query=sales')->assertSeeText('Discounts')->assertDontSeeText('Account');
    $this->getJson($this->index.'?query[]=abc')->assertUnprocessable();
});

it('keeps the search query across pages and indexes multiple batches', function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    foreach (range(10, 60) as $number) {
        File::put($this->folder."/guide-$number.md", "# Guide $number");
    }
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    $this->actingAsAdmin()->get($this->index.'?query=guide')->assertOk()
        ->assertSee('Page 1 of 4')->assertSee('query=guide&page=2')
        ->assertViewHas('articles', fn ($articles) => $articles->total() === 51 && $articles->count() === 15);
    $this->get($this->index.'?query=guide&page=4')->assertOk()->assertSee('Page 4 of 4')
        ->assertViewHas('articles', fn ($articles) => $articles->count() === 6);
});

it('rolls back earlier batches if another section points at a symlink', /** @throws Throwable */ function () {
    config(['anslet.knowledge_base.path' => $this->path]);
    File::put($this->folder.'/original.md', '# Original');
    $this->artisan('anslet:knowledge-base:index')->assertSuccessful();
    Section::add('Other', SectionType::KnowledgeBase);
    symlink($this->folder, $this->root.'/other');
    foreach (range(1, 50) as $number) {
        File::put($this->folder."/new-$number.md", '# New');
    }

    $this->artisan('anslet:knowledge-base:index')->assertFailed();
    expect(KnowledgeBaseArticle::query()->sole()->title)->toBe('Original');
});

it('protects search and article requests after access is revoked and rejects other section types', /** @throws Throwable */ function () {
    $other = Section::add('FAQ', SectionType::Faq);
    $otherUrl = route('anslet.knowledge-base.index', $other);
    $this->get($this->index)->assertRedirect('/sign-in');
    $this->get($this->index.'/intro.md')->assertRedirect('/sign-in');
    $this->get($this->index.'/browse/team')->assertRedirect('/sign-in');
    $this->get($this->index.'/read/intro')->assertRedirect('/sign-in');
    $this->actingAsAdmin()->get($otherUrl)->assertNotFound();
    $this->get($otherUrl.'/intro.md')->assertNotFound();
    $this->get(route('anslet.sections.show', $other).'/browse/team')->assertNotFound();
    $this->get(route('anslet.sections.show', $other).'/read/intro')->assertNotFound();
    $this->section->forceFill(['is_active' => false])->save();
    $this->get($this->index)->assertNotFound();
    $this->get($this->index.'/intro.md')->assertNotFound();
    $this->get($this->index.'/browse/team')->assertNotFound();
    $this->get($this->index.'/read/intro')->assertNotFound();
    config(['anslet.admins.emails' => []]);
    $this->get($this->index.'?query=help')->assertForbidden();
    $this->get($this->index.'/intro.md')->assertForbidden();
    $this->get($this->index.'/browse/team')->assertForbidden();
    $this->get($this->index.'/read/intro')->assertForbidden();
});
