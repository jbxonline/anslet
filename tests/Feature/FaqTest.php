<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Faq;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->section = Section::add('Billing', SectionType::Faq);
    $this->index = '/customer/help/billing';
    $this->actions = '/ops/support/sections/'.$this->section->id.'/faqs';
    $this->content = [
        'question' => 'How can I change my plan?',
        'answer' => '<p>Open <b>Billing</b> and choose <i>Change plan</i>.</p>',
    ];
});

it('opens the FAQ section by slug and keeps its editor under the configured dashboard path', function () {
    $this->actingAsAdmin()->get('/ops/support')->assertSee(url($this->index));
    $this->get($this->index)->assertOk()->assertSee('No FAQs yet')->assertSee(url($this->actions.'/create'));
    $this->get($this->actions.'/create')->assertOk()
        ->assertSee('Save draft')->assertSee(url('/ops/support/assets/faq-editor'))
        ->assertSeeInOrder(['Bold', 'Italic', 'Bulleted list', 'Numbered list', 'Insert link']);
    $this->get('/ops/support/assets/faq-editor')->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=UTF-8')
        ->assertSee('window.Squire')->assertSee('DOMPurify');
});

it('creates drafts and only exposes published FAQs from the selected section', /** @throws Throwable */ function () {
    $this->actingAsAdmin()->post($this->actions, $this->content + ['is_published' => 1, 'section_id' => 999])
        ->assertRedirect($this->index);
    /** @var Faq $faq */
    $faq = $this->section->faqs()->sole();
    expect($faq->is_published)->toBeFalse();
    $this->get($this->index)->assertSee('Draft')->assertSee($faq->question)->assertSee($this->content['answer'], false);
    $this->view('anslet::faqs.published', ['section' => $this->section])->assertDontSee($faq->question);

    $path = $this->actions.'/'.$faq->id;
    $this->patch($path.'/publication', ['published' => '1'])->assertRedirect($this->index);
    $this->patch($path.'/publication', ['published' => '1'])->assertRedirect($this->index);
    $this->get($this->index)->assertSee('Published')->assertSee('Unpublish');
    $this->view('anslet::faqs.published', ['section' => $this->section])
        ->assertSee($faq->question)->assertSee($faq->answer, false);
    $this->view('anslet::faqs.published', ['section' => Section::add('Orders', SectionType::Faq)])
        ->assertDontSee($faq->question);

    $this->get($path.'/edit')->assertOk()->assertSee($faq->answer)->assertSee('Save changes');
    $this->put($path, ['question' => 'Can I upgrade?', 'answer' => '<p>Yes.</p>', 'is_published' => false])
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
    $this->actingAsAdmin()->from($path.'/edit')->put($path, ['question' => '', 'answer' => '<b>New text</b>'])
        ->assertRedirect($path.'/edit')->assertSessionHasErrors('question');
    $this->get($path.'/edit')->assertSee('<b>New text</b>');
    $this->patch($path.'/publication', ['published' => 'yes'])->assertSessionHasErrors('published');
    expect($faq->refresh()->answer)->toBe($this->content['answer'])
        ->and($faq->is_published)->toBeFalse();
});

it('keeps basic formatting and safe links and escapes questions', function (string $unsafeLink) {
    $question = 'Can I use <b>tags</b>?';
    $html = '<p><strong>Yes</strong> <em>here</em></p><ul><li>One</li></ul><ol><li>Two</li></ol>'
        .'<a href="https://example.org/help">Help</a> <a href="mailto:help@example.org">Email</a>';
    $unsafe = <<<UNSAFE
        <script>alert(1)</script><img src="https://example.org/image.png" alt="" onmouseover="alert(2)">
        <a onclick="alert(3)" href="$unsafeLink">Click</a>
        UNSAFE;

    $this->actingAsAdmin()->post($this->actions, ['question' => $question, 'answer' => $html.$unsafe])
        ->assertRedirect($this->index);
    /** @var Faq $faq */
    $faq = $this->section->faqs()->sole();
    expect(html_entity_decode($faq->answer))->toContain($html)->not->toContain('alert', 'onclick', '<img', '<script', 'data:text');
    $this->get($this->index)->assertSee($question)->assertDontSee($question, false);
    $faq->answer = $html.$unsafe;
    $faq->is_published = true;
    $faq->save();
    $view = $this->view('anslet::faqs.published', ['section' => $this->section]);
    $view->assertSee($question)->assertDontSee('alert')->assertDontSee('data:text');
    expect(html_entity_decode((string) $view))->toContain($html);
})->with([
    'script URL' => 'javascript:alert(4)',
    'encoded script URL' => 'jav&#97;script:alert(4)',
    'data URL' => 'data:text/html,unsafe',
]);

it('rejects non-FAQ sections and IDs belonging to another section', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    $other = Section::add('General', SectionType::Faq);
    $chat = Section::add('Support', SectionType::Chat);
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
    $this->get('/ops/support/assets/faq-editor')->assertForbidden();
    $this->get($this->index)->assertForbidden();
    $this->post($this->actions, $this->content)->assertForbidden();
    $this->put($path, $this->content)->assertForbidden();
    $this->patch($path.'/publication', ['published' => 1])->assertForbidden();
    $this->delete($path)->assertForbidden();
    $this->assertDatabaseCount('anslet_faqs', 1);
});
