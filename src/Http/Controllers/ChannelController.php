<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ChatMessage;
use Anslet\Models\ChatReader;
use Anslet\Models\FeedEntry;
use Anslet\Models\FeedReply;
use Anslet\Models\Mention;
use Anslet\Models\Section;
use Anslet\Support\ConversationContext;
use Anslet\Support\FeedReactions;
use Anslet\Support\MessageHistory;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Anslet\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ChannelController
{
    public function index(Request $request, Section $section, ?string $entry = null): View
    {
        abort_unless($section->type === SectionType::Channel, 404);
        $profile = $request->user() ? Profile::forUser($request->user()) : null;
        $settings = $section->channelSettings;
        $hasChat = $section->hasChat();
        if ($hasChat && $profile && ! $profile->canInteract()) {
            return view('anslet::sections.community', compact('section', 'profile'));
        }

        $updatesOnly = $request->boolean('updates');
        $posts = $section->posts()->with('chatMessage')->withCount('replies');
        if ($updatesOnly) {
            $posts->whereNull('chat_message_id');
        }
        /** @var FeedEntry|null $thread */
        $thread = $entry === null ? null : (clone $posts)->findOrFail($entry);
        $page = $thread && ! $request->hasAny(['cursor', 'message'])
            ? MessageHistory::around($posts, $thread->id)
            : MessageHistory::page($request, $posts, linkColumn: 'chat_message_id');
        $page->withPath(route('anslet.sections.show', $section))->appends($request->only('updates'));
        $replies = $thread?->replies()->latest('id')->cursorPaginate(MessageHistory::PAGE_SIZE, cursorName: 'replies')
            ->appends($request->only('cursor', 'updates'));

        return view('anslet::channel.index', [
            'profile' => $profile,
            'page' => $page,
            'thread' => $thread,
            'replies' => $replies,
            'replyAuthors' => $thread ? Profile::participants($replies->getCollection()->pluck('user_id'), $request->user()) : collect(),
            'context' => ConversationContext::fingerprint($request, $section, $thread?->id),
            'canPost' => $settings->canPost($request->user()),
            'hasChat' => $hasChat,
            'hasUpdates' => $settings->allow_system || $section->posts()->whereNull('chat_message_id')->exists(),
            'updatesOnly' => $updatesOnly,
        ] + $this->timeline($request, $section, $page->getCollection()->reverse(), $updatesOnly, $thread));
    }

    /** @throws Throwable */
    public function messages(Request $request, Section $section): JsonResponse
    {
        return $this->poll($request, $section, $request->boolean('updates'));
    }

    /** @throws Throwable */
    public function updates(Request $request, Section $section): JsonResponse
    {
        return $this->poll($request, $section, true);
    }

    /** @throws Throwable */
    private function poll(Request $request, Section $section, bool $updatesOnly): JsonResponse
    {
        $this->ensureChannel($request, $section);
        ConversationContext::check($request, $section);
        $input = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $activity = $this->activity($request, $section, $updatesOnly);
        $posts = $section->posts()->with('chatMessage')->withCount('replies')
            ->when($updatesOnly, fn ($query) => $query->whereNull('chat_message_id'))
            ->where('id', '>', $input['after'])->orderBy('id')->limit(MessageHistory::PAGE_SIZE + 1)->get();
        $more = $posts->count() > MessageHistory::PAGE_SIZE;
        if ($more) {
            $posts->pop();
        }

        return response()->json([
            'html' => $posts->isEmpty() ? '' : view('anslet::channel.posts', $this->timeline($request, $section, $posts, $updatesOnly))->render(),
            'more' => $more,
            'canPost' => $section->channelSettings->canPost($request->user()),
            'activity' => $activity,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Refresh counts for already rendered posts after a reaction, reply or reconnect. */
    private function activity(Request $request, Section $section, bool $updatesOnly): array
    {
        if (! $request->filled('entries') || ! $request->user() || ! Realtime::options()) {
            return [];
        }

        $input = $request->validate(['entries' => ['string', 'regex:/^[0-9]{1,19}(?:,[0-9]{1,19}){0,49}$/D']]);
        $counts = $section->posts()->select('id')->whereKey(explode(',', $input['entries']))
            ->when($updatesOnly, fn ($query) => $query->whereNull('chat_message_id'))
            ->withCount('replies')->get()->pluck('replies_count', 'id');

        return [
            'replies' => $counts,
            'reactions' => FeedReactions::summary($counts->keys()->all(), $request->user()->getAuthIdentifier()),
        ];
    }

    /** @throws Throwable */
    public function store(Request $request, Section $section): RedirectResponse|Response
    {
        DB::transaction(function () use ($request, $section) {
            $section = $this->lockChannel($request, $section);
            abort_unless($section->channelSettings->canPost($request->user()), 403);
            ConversationContext::check($request, $section);
            $input = $request->validate(['message' => FeedEntry::MESSAGE_RULES]);
            $message = new ChatMessage([
                'user_id' => (string) $request->user()->getAuthIdentifier(),
                'body' => $input['message'],
            ]);
            $section->chatMessages()->save($message);
            Mention::record($section, $message);
        }, 5);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect(route('anslet.sections.show', $section).'#reply');
    }

    /** @param Collection<int, FeedEntry> $posts */
    private function timeline(Request $request, Section $section, Collection $posts, bool $updatesOnly, ?FeedEntry $thread = null): array
    {
        $user = $request->user();
        if ($user && ! $thread && $posts->isNotEmpty()) {
            ChatReader::markRead($section, (string) $user->getAuthIdentifier(), $posts->last()->id, $updatesOnly);
        }

        $authors = $posts->pluck('chatMessage.user_id');
        if ($thread) {
            $authors->push($thread->chatMessage?->user_id);
        }

        return [
            'section' => $section,
            'settings' => $section->channelSettings,
            'posts' => $posts,
            'markdown' => new MessageMarkdown,
            'chatMarkdown' => new MessageMarkdown(mentions: true),
            'authors' => Profile::participants($authors->filter(fn ($id) => $id !== null), $user),
            'reactions' => FeedReactions::summary($posts->pluck('id')->all(), $user?->getAuthIdentifier()),
        ];
    }

    private function ensureChannel(Request $request, Section $section): void
    {
        abort_unless($section->type === SectionType::Channel, 404);
        // System-only channels remain readable before profile setup.
        if ($request->user() && ! Profile::forUser($request->user())->canInteract()) {
            abort_if($section->hasChat(), 403);
        }
    }

    private function lockChannel(Request $request, Section $section): Section
    {
        $section = Section::query()->lockForUpdate()->findOrFail($section->id);
        abort_unless(EnsureCanViewSection::allowed($section), 403);
        $this->ensureChannel($request, $section);

        return $section;
    }

    /** @throws Throwable */
    public function replies(Request $request, Section $section, string $entry): JsonResponse
    {
        $this->ensureChannel($request, $section);
        /** @var FeedEntry $thread */
        $thread = $section->posts()->findOrFail($entry);
        ConversationContext::check($request, $section, $thread->id);
        $input = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $messages = $thread->replies()->where('id', '>', $input['after'])->orderBy('id')->limit(MessageHistory::PAGE_SIZE)->get();

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('anslet::channel.messages', [
                'messages' => $messages,
                'markdown' => new MessageMarkdown,
                'authors' => Profile::participants($messages->pluck('user_id'), $request->user()),
            ])->render(),
            'more' => $messages->count() === MessageHistory::PAGE_SIZE,
            'activity' => $this->activity($request, $section, $request->boolean('updates')),
            'open' => $request->user() && $section->channelSettings->allow_replies && Profile::forUser($request->user())->canInteract(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function reply(Request $request, Section $section, string $entry): RedirectResponse|Response
    {
        DB::transaction(function () use ($request, $section, $entry) {
            $section = $this->lockChannel($request, $section);
            abort_unless($section->channelSettings?->allow_replies && Profile::forUser($request->user())->canInteract(), 403);
            /** @var FeedEntry $thread */
            $thread = $section->posts()->findOrFail($entry);
            ConversationContext::check($request, $section, $thread->id);
            $input = $request->validate(['message' => FeedEntry::MESSAGE_RULES]);
            $thread->replies()->save(new FeedReply([
                'user_id' => (string) $request->user()->getAuthIdentifier(),
                'body' => $input['message'],
            ]));
            Realtime::changed($section->id, 'reply', $thread->id);
        }, 5);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect(route('anslet.feed.thread', [$section, $entry] + $request->only('cursor', 'updates')).'#reply');
    }

    /** @throws Throwable */
    public function react(Request $request, Section $section, string $entry): RedirectResponse|JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $section, $entry, $userId) {
            $section = $this->lockChannel($request, $section);
            abort_unless($section->channelSettings?->allow_reactions, 403);
            /** @var FeedEntry $update */
            $update = $section->posts()->findOrFail($entry);
            $input = $request->validate(['reaction' => ['required', 'string', Rule::in(array_keys(FeedReactions::OPTIONS))]]);
            FeedReactions::toggle($update, $userId, $input['reaction']);
            Realtime::changed($section->id, 'reaction', $update->id);
        }, 5);

        if ($request->expectsJson()) {
            return response()->json(FeedReactions::summary([$entry], $userId)->get($entry, []));
        }

        return redirect(route('anslet.sections.show', [$section] + $request->only('cursor', 'updates')).'#update-'.$entry);
    }
}
