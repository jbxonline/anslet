<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\FeedEntry;
use Anslet\Models\FeedReply;
use Anslet\Models\Section;
use Anslet\Support\FeedReactions;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class FeedController
{
    private const int REPLY_PAGE_SIZE = 50;

    public function index(Request $request, Section $section, ?string $entry = null): View
    {
        $this->ensureFeed($section);
        /** @var FeedEntry|null $thread */
        $thread = $entry === null ? null : $section->feedEntries()->findOrFail($entry);
        $replies = $thread?->replies()->latest('id')->cursorPaginate(self::REPLY_PAGE_SIZE, cursorName: 'replies')
            ->appends($request->only('cursor'));

        return view('anslet::feed.index', [
            'thread' => $thread,
            'context' => $thread ? $this->replyContext($request, $section, $thread) : null,
            'replies' => $replies,
            'authors' => $thread ? Profile::participants($replies->getCollection()->pluck('user_id'), $request->user()) : collect(),
            'profile' => Profile::forUser($request->user()),
        ] + $this->timeline($request, $section));
    }

    /** @throws Throwable */
    public function updates(Request $request, Section $section): JsonResponse
    {
        $this->ensureFeed($section);
        $input = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $new = $section->feedEntries()->where('id', '>', $input['after'])->exists();

        return response()->json([
            'html' => $new ? view('anslet::feed.timeline', $this->timeline($request, $section))->render() : '',
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function replies(Request $request, Section $section, string $entry): JsonResponse
    {
        $this->ensureFeed($section);
        /** @var FeedEntry $thread */
        $thread = $section->feedEntries()->findOrFail($entry);
        $this->checkReplyContext($request, $section, $thread);
        $input = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $messages = $thread->replies()->where('id', '>', $input['after'])->orderBy('id')->limit(self::REPLY_PAGE_SIZE)->get();

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('anslet::chat.messages', [
                'messages' => $messages,
                'markdown' => new MessageMarkdown,
                'authors' => Profile::participants($messages->pluck('user_id'), $request->user()),
            ])->render(),
            'more' => $messages->count() === self::REPLY_PAGE_SIZE,
            'open' => $section->feedSettings->allow_replies && Profile::forUser($request->user())->canInteract(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function reply(Request $request, Section $section, string $entry): RedirectResponse|Response
    {
        DB::transaction(function () use ($request, $section, $entry) {
            $section = $this->lockFeed($section);
            abort_unless($section->feedSettings?->allow_replies && Profile::forUser($request->user())->canInteract(), 403);
            /** @var FeedEntry $thread */
            $thread = $section->feedEntries()->findOrFail($entry);
            $this->checkReplyContext($request, $section, $thread);
            $input = $request->validate(['message' => FeedEntry::MESSAGE_RULES]);
            $thread->replies()->save(new FeedReply([
                'user_id' => (string) $request->user()->getAuthIdentifier(),
                'body' => $input['message'],
            ]));
        }, 5);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect(route('anslet.feed.thread', [$section, $entry] + $request->only('cursor')).'#reply');
    }

    /** @throws Throwable */
    public function react(Request $request, Section $section, string $entry): RedirectResponse|JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $section, $entry, $userId) {
            $section = $this->lockFeed($section);
            abort_unless($section->feedSettings?->allow_reactions, 403);
            /** @var FeedEntry $update */
            $update = $section->feedEntries()->findOrFail($entry);
            $input = $request->validate(['reaction' => ['required', 'string', Rule::in(array_keys(FeedReactions::OPTIONS))]]);
            FeedReactions::toggle($update, $userId, $input['reaction']);
        }, 5);

        if ($request->expectsJson()) {
            return response()->json(FeedReactions::summary([$entry], $userId)->get($entry, []));
        }

        return redirect(route('anslet.sections.show', [$section] + $request->only('cursor')).'#update-'.$entry);
    }

    private function ensureFeed(Section $section): void
    {
        abort_unless($section->is_active && $section->type === SectionType::SystemFeed, 404);
    }

    private function replyContext(Request $request, Section $section, FeedEntry $thread): string
    {
        return hash('sha256', serialize([
            $thread->id, $request->user()->getAuthIdentifier(),
            $section->feedSettings->visibility, $section->feedSettings->roles,
        ]));
    }

    private function checkReplyContext(Request $request, Section $section, FeedEntry $thread): void
    {
        // A private draft must not silently go to a wider audience after a settings change.
        abort_if($request->has('context') && $request->input('context') !== $this->replyContext($request, $section, $thread), 409);
    }

    private function lockFeed(Section $section): Section
    {
        // Recheck the current audience after any concurrent section edit has finished.
        $section = Section::query()->lockForUpdate()->findOrFail($section->id);
        $this->ensureFeed($section);
        abort_unless(EnsureCanViewSection::allowed($section), 403);

        return $section;
    }

    private function timeline(Request $request, Section $section): array
    {
        $entries = $section->feedEntries()->withCount('replies')->latest('id')->cursorPaginate(20)
            ->withPath(route('anslet.sections.show', $section));

        return [
            'section' => $section,
            'feed' => $section->feedSettings,
            'markdown' => new MessageMarkdown,
            'entries' => $entries,
            'reactions' => FeedReactions::summary($entries->getCollection()->pluck('id')->all(), (string) $request->user()->getAuthIdentifier()),
        ];
    }
}
