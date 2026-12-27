<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Faq;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->section = Section::add('Billing', SectionType::Faq);
    $this->index = '/customer/help/billing';
    $this->actions = '/ops/support/sections/'.$this->section->id.'/faqs';
    $this->content = [
        'question' => 'How can I change my plan?',
        'answer' => 'Open **Billing** and choose *Change plan*.',
    ];
});

it('loads the simplified fixed editor only on FAQ forms and keeps a Markdown textarea', function () {
    $this->actingAsAdmin()->get('/ops/support')->assertSee(url($this->index));
    $this->get($this->index)->assertOk()->assertSee('No FAQs yet')->assertSee(url($this->actions.'/create'))
        ->assertDontSee('assets/editor.js');
    $this->get($this->actions.'/create')->assertOk()->assertSee('Save draft')
        ->assertSee('data-toolbar="fixed" data-preset="faq"', false)
        ->assertSee('<textarea id="answer" name="answer" required', false)
        ->assertSeeInOrder(['Visual', 'Markdown'])
        ->assertSee(url('/customer/help/account/assets/editor.css').'?v='.filemtime(__DIR__.'/../../resources/dist/editor.css'))
        ->assertSee(url('/customer/help/account/assets/editor.js').'?v='.filemtime(__DIR__.'/../../resources/dist/editor.js'));
});

it('serves only the two local editor assets to signed-in users under the configured base URL', function () {
    $path = '/customer/help/account/assets/editor.';
    $this->get($path.'js')->assertRedirect('/sign-in');
    $this->actingAsAdmin();
    config(['anslet.admins.emails' => []]);
    foreach (['js' => 'javascript', 'css' => 'css'] as $extension => $type) {
        $asset = $this->get($path.$extension)->assertOk()->assertHeader('Content-Type', "text/$type; charset=UTF-8");
        $asset->assertHeader('Cache-Control', 'max-age=3600, private');
        $response = $asset->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        expect($response->getFile()->getSize())->toBeGreaterThan(0);
    }
    $this->get($path.'php')->assertNotFound();
});

it('creates drafts and only exposes published FAQs from the selected section', /** @throws Throwable */ function () {
    $this->actingAsAdmin()->post($this->actions, $this->content + ['is_published' => 1, 'section_id' => 999])
        ->assertRedirect($this->index);
    /** @var Faq $faq */
    $faq = $this->section->faqs()->sole();
    expect($faq->is_published)->toBeFalse()->and($faq->answer)->toBe($this->content['answer']);
    $formatted = '<p>Open <strong>Billing</strong> and choose <em>Change plan</em>.</p>';
    $this->get($this->index)->assertSee('Draft')->assertSee($faq->question)->assertSee($formatted, false);
    $this->view('anslet::faqs.published', ['section' => $this->section])->assertDontSee($faq->question);

    $path = $this->actions.'/'.$faq->id;
    $this->patch($path.'/publication', ['published' => '1'])->assertRedirect($this->index);
    $this->patch($path.'/publication', ['published' => '1'])->assertRedirect($this->index);
    $this->get($this->index)->assertSee('Published')->assertSee('Unpublish');
    $this->view('anslet::faqs.published', ['section' => $this->section])
        ->assertSee($faq->question)->assertSee($formatted, false);
    $this->view('anslet::faqs.published', ['section' => Section::add('Orders', SectionType::Faq)])
        ->assertDontSee($faq->question);

    $this->get($path.'/edit')->assertOk()->assertSee($faq->answer)->assertSee('Save changes');
    $this->put($path, ['question' => 'Can I upgrade?', 'answer' => 'Yes.', 'is_published' => false])
        ->assertRedirect($this->index);
    $this->view('anslet::faqs.published', ['section' => $this->section])
        ->assertDontSee($faq->question)->assertSee('Can I upgrade?')->assertSee('<p>Yes.</p>', false);

    $this->section->update(['visibility' => 'hidden']);
    $this->actingAsGuest();
    $this->view('anslet::faqs.published', ['section' => $this->section])->assertDontSee('Can I upgrade?');
    $this->actingAsAdmin();
    $this->patch($path.'/publication', ['published' => '0'])->assertRedirect($this->index);
    expect($faq->refresh()->is_published)->toBeFalse();
    $this->view('anslet::faqs.published', ['section' => $this->section])->assertDontSee('Can I upgrade?');
});

it('asks for confirmation before permanently removing a question and answer', function () {
    /** @var Faq $faq */
    $faq = $this->section->faqs()->create($this->content);
    $path = $this->actions.'/'.$faq->id;
    $this->actingAsAdmin()->get($path.'/delete')->assertOk()->assertSee($faq->question)->assertSee('Cancel');
    $this->assertModelExists($faq);
    $this->delete($path)->assertRedirect($this->index);
    $this->assertModelMissing($faq);
    $this->get($path.'/edit')->assertNotFound();
});

it('requires a short single-line question and a non-empty answer', function ($question, $answer, $field) {
    $this->actingAsAdmin()->post($this->actions, compact('question', 'answer'))->assertSessionHasErrors($field);
    $this->assertDatabaseCount('anslet_faqs', 0);
})->with([
    'missing question' => [' ', 'A', 'question'],
    'long question' => [str_repeat('a', 256), 'A', 'question'],
    'multiline question' => ["A\nB", 'A', 'question'],
    'missing answer' => ['Q', '', 'answer'],
    'empty editor' => ['Q', '<p><br></p><p>&nbsp;&#8203;</p>', 'answer'],
    'script alone' => ['Q', '<script>alert(1)</script>', 'answer'],
    'long answer' => ['Q', str_repeat('a', 50001), 'answer'],
    'array answer' => ['Q', ['A'], 'answer'],
]);

it('preserves formatted input and existing data after invalid updates', function () {
    /** @var Faq $faq */
    $faq = $this->section->faqs()->create($this->content);
    $path = $this->actions.'/'.$faq->id;
    $this->actingAsAdmin()->from($path.'/edit')->put($path, ['question' => '', 'answer' => '**New text**'])
        ->assertRedirect($path.'/edit')->assertSessionHasErrors('question');
    $this->get($path.'/edit')->assertSee('**New text**');
    $this->from($path.'/edit')->put($path, ['question' => $faq->question, 'answer' => ''])->assertSessionHasErrors('answer');
    $this->get($path.'/edit')->assertOk()->assertSeeInOrder([
        'id="answer"', 'aria-invalid="true"', 'aria-describedby="answer-help answer-error"', '</textarea>',
        'id="answer-error"', 'id="answer-help"',
    ], false);
    $this->patch($path.'/publication', ['published' => 'yes'])->assertSessionHasErrors('published');
    expect($faq->refresh()->answer)->toBe($this->content['answer'])
        ->and($faq->is_published)->toBeFalse();
});

it('keeps basic formatting and safe links and escapes questions', function (string $unsafeLink) {
    $question = 'Can I use <b>tags</b>?';
    $answer = <<<MD
        **Yes** *here*

        - One

        1. Two

        [Help](https://example.org/help) [Email](mailto:help@example.org) [Click]($unsafeLink)

        <script>alert(1)</script>

        ![Image](https://example.org/image.png)
        MD;

    $this->actingAsAdmin()->post($this->actions, compact('question', 'answer'))->assertRedirect($this->index);
    /** @var Faq $faq */
    $faq = $this->section->faqs()->sole();
    expect($faq->answer)->toBe($answer);
    $this->get($this->index)->assertSee($question)->assertDontSee($question, false)
        ->assertSee('<strong>Yes</strong> <em>here</em>', false)->assertDontSee('alert(');
    $faq->is_published = true;
    $faq->save();
    $view = $this->view('anslet::faqs.published', ['section' => $this->section]);
    $view->assertSee($question)->assertSeeInOrder(['<strong>Yes</strong>', '<ul>', '<li>One</li>', '<ol>', '<li>Two</li>'], false)
        ->assertDontSee('<script', false)->assertDontSee('<img', false);
    expect(html_entity_decode((string) $view))->toContain('href="https://example.org/help"', 'href="mailto:help@example.org"')
        ->not->toContain('alert(', 'data:text', 'javascript:');
})->with([
    'script URL' => 'javascript:alert(4)',
    'encoded script URL' => 'jav&#97;script:alert(4)',
    'data URL' => 'data:text/html,unsafe',
]);

it('rejects non-FAQ sections and IDs belonging to another section', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    $other = Section::add('General', SectionType::Faq);
    $chat = Section::add('Support', SectionType::Channel);
    $this->get(route('anslet.faqs.index', $chat))->assertNotFound();
    $this->post(route('anslet.faqs.store', $chat), $this->content)->assertNotFound();
    /** @var Faq $faq */
    $faq = $other->faqs()->create($this->content);
    $path = $this->actions.'/'.$faq->id;
    $this->get($path.'/edit')->assertNotFound();
    $this->put($path, ['question' => 'Changed?', 'answer' => 'Yes'])->assertNotFound();
    $this->patch($path.'/publication', ['published' => 1])->assertNotFound();
    $this->get($path.'/delete')->assertNotFound();
    $this->delete($path)->assertNotFound();
    expect($faq->refresh()->question)->toBe($this->content['question'])->and($faq->is_published)->toBeFalse();
    $this->assertDatabaseCount('anslet_faqs', 1);
});

it('protects FAQ pages and writes even after an administrator loses access', function () {
    /** @var Faq $faq */
    $faq = $this->section->faqs()->create($this->content);
    $path = $this->actions.'/'.$faq->id;
    $this->get($this->index)->assertRedirect('/sign-in');
    $this->postJson($this->actions, $this->content)->assertUnauthorized();
    $this->actingAsAdmin()->get($path.'/edit')->assertOk();
    config(['anslet.admins.emails' => []]);
    $this->get($this->index)->assertForbidden();
    $this->post($this->actions, $this->content)->assertForbidden();
    $this->put($path, $this->content)->assertForbidden();
    $this->patch($path.'/publication', ['published' => 1])->assertForbidden();
    $this->delete($path)->assertForbidden();
    $this->assertDatabaseCount('anslet_faqs', 1);
});
