<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ForumMessage;
use Anslet\Models\ForumReader;
use Anslet\Models\ForumTopic;
use Anslet\Models\Mention;
use Anslet\Models\Section;
use Anslet\Support\ConversationContext;
use Anslet\Support\ForumTopics;
use Anslet\Support\MessageHistory;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use League\CommonMark\Exception\CommonMarkException;
use Throwable;

class ForumController
{
    private const array MESSAGE_RULES = ['required', 'string', 'max:'.ForumMessage::MAX_LENGTH, 'regex:/[^\s\p{Z}\p{Cf}]/u'];

    public function index(Request $request, Section $section): View
    {
        $profile = $request->user() ? Profile::forUser($request->user()) : null;
        if ($profile && ! $profile->canInteract()) {
            return view('anslet::sections.community', compact('section', 'profile'));
        }

        $input = $request->validate(['query' => ['nullable', 'string', 'max:200']]);
        $query = $input['query'] ?? '';
        $following = $request->user() && $request->boolean('following');
        $archived = ! $following && $request->boolean('archived');
        $admin = EnsureAdmin::allowed($request->user());
        $topics = ForumTopics::page($section, $request->user()?->getAuthIdentifier(), $query, $archived, $following);

        return view('anslet::forum.index', [
            'section' => $section,
            'profile' => $profile,
            'topics' => $topics,
            'archived' => $archived,
            'following' => $following,
            'query' => $query,
            'admin' => $admin,
            'reportCount' => $admin ? ForumMessage::reportedIn($section)->count() : 0,
            'markdown' => new MessageMarkdown,
            'matches' => $query === '' ? collect() : ForumMessage::whereIn('id', $topics->getCollection()->pluck('match_id'))
                ->where('is_hidden', false)->get()->keyBy('id'),
            'authors' => Profile::participants($topics->getCollection()->where('openingMessage.is_hidden', false)->pluck('openingMessage.user_id'), $request->user()),
            'canStart' => $this->canStart($request, $section),
        ]);
    }

    public function create(Request $request, Section $section): View
    {
        abort_unless($this->canStart($request, $section), 403);

        return view('anslet::forum.create', [
            'section' => $section,
            'context' => ConversationContext::fingerprint($request, $section),
            'admin' => EnsureAdmin::allowed($request->user()),
        ]);
    }

    /** @throws Throwable */
    public function store(Request $request, Section $section): RedirectResponse
    {
        $topic = DB::transaction(function () use ($request, $section) {
            $section = $this->lockForum($section);
            abort_unless($this->canStart($request, $section), 403);
            ConversationContext::check($request, $section);
            abort_if($request->hasAny(['is_read_only', 'is_archived', 'is_pinned']) && ! EnsureAdmin::allowed($request->user()), 403);

            $input = $request->validate([
                'title' => ['required', 'string', 'max:160', 'not_regex:/[\r\n]/', 'regex:/[^\s\p{Z}\p{Cf}]/u'],
                'message' => self::MESSAGE_RULES,
                'is_read_only' => ['boolean'],
                'is_archived' => ['boolean'],
                'is_pinned' => ['boolean'],
            ]);
            $topic = new ForumTopic([
                'title' => $input['title'],
                'is_read_only' => $input['is_read_only'] ?? false,
                'is_archived' => $input['is_archived'] ?? false,
                'is_pinned' => $input['is_pinned'] ?? false,
            ]);
            $section->topics()->save($topic);
            $this->postMessage($request, $section, $topic, $input['message']);

            return $topic;
        }, 5);

        return to_route('anslet.topics.show', [$section, $topic]);
    }

    public function show(Request $request, Section $section, string $topic): View
    {
        /** @var ForumTopic $topic */
        $topic = $section->topics()->with('openingMessage')->findOrFail($topic);
        $userId = $request->user() ? (string) $request->user()->getAuthIdentifier() : null;
        $page = MessageHistory::page($request, $topic->messages(), $topic->visibleMessages());
        /** @var ForumMessage|null $answer */
        $answer = $topic->accepted_message_id ? $topic->visibleMessages()->find($topic->accepted_message_id) : null;

        /** @var Collection<int, ForumMessage> $messages */
        $messages = $page->getCollection()->reverse();

        return view('anslet::forum.show', [
            'page' => $page,
            'context' => ConversationContext::fingerprint($request, $section, $topic->id),
            'answer' => $answer,
            'subscribed' => $userId !== null && $topic->readers()->where('user_id', $userId)->where('is_subscribed', true)->exists(),
        ] + $this->conversation($request, $topic, $messages, $answer));
    }

    public function update(Request $request, Section $section, string $topic): RedirectResponse
    {
        /** @var ForumTopic $topic */
        $topic = $section->topics()->findOrFail($topic);
        $topic->update($request->validate([
            'is_read_only' => ['required_without_all:is_archived,is_pinned', 'boolean'],
            'is_archived' => ['required_without_all:is_read_only,is_pinned', 'boolean'],
            'is_pinned' => ['required_without_all:is_read_only,is_archived', 'boolean'],
        ]));

        return to_route('anslet.topics.show', [$section, $topic]);
    }

    public function subscription(Request $request, Section $section, string $topic): RedirectResponse
    {
        /** @var ForumTopic $topic */
        $topic = $section->topics()->findOrFail($topic);
        $input = $request->validate(['is_subscribed' => ['required', 'boolean']]);
        $readers = $topic->readers();
        $readers->updateOrCreate(['user_id' => (string) $request->user()->getAuthIdentifier()], $input);

        return to_route('anslet.topics.show', [$section, $topic])->with('anslet.forum', $input['is_subscribed']
            ? 'Following this topic. New replies will appear in Following and the sections menu.'
            : 'You’re no longer following this topic.');
    }

    /** @throws Throwable */
    public function messages(Request $request, Section $section, string $topic): JsonResponse
    {
        /** @var ForumTopic $topic */
        $topic = $section->topics()->findOrFail($topic);
        ConversationContext::check($request, $section, $topic->id);
        $input = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $messages = $topic->messages()->where('id', '>', $input['after'])->orderBy('id')->limit(MessageHistory::PAGE_SIZE)->get();

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('anslet::forum.messages', $this->conversation($request, $topic, $messages))->render(),
            'open' => $request->user() && $topic->acceptsReplies(),
            'revision' => $topic->revision,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function reply(Request $request, Section $section, string $topic): RedirectResponse|Response
    {
        DB::transaction(function () use ($request, $section, $topic) {
            $section = $this->lockForum($section);
            /** @var ForumTopic $topic */
            $topic = $section->topics()->lockForUpdate()->findOrFail($topic);
            ConversationContext::check($request, $section, $topic->id);
            abort_unless($topic->acceptsReplies(), 403);
            $input = $request->validate(['message' => self::MESSAGE_RULES]);
            $this->postMessage($request, $section, $topic, $input['message']);
        }, 5);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect(route('anslet.topics.show', [$section, $topic]).'#reply');
    }

    private function lockForum(Section $section): Section
    {
        $section = Section::query()->lockForUpdate()->findOrFail($section->id);
        abort_unless($section->type === SectionType::Forum, 404);
        abort_unless(EnsureCanViewSection::allowed($section), 403);

        return $section;
    }

    private function canStart(Request $request, Section $section): bool
    {
        return $request->user() && (EnsureAdmin::allowed($request->user()) || $section->forumSettings?->allow_user_topics);
    }

    /** @throws CommonMarkException */
    private function postMessage(Request $request, Section $section, ForumTopic $topic, string $body): void
    {
        $message = new ForumMessage(['user_id' => (string) $request->user()->getAuthIdentifier(), 'body' => $body]);
        $topic->messages()->save($message);
        Mention::record($section, $message);
    }

    /** @param Collection<int, ForumMessage> $messages */
    private function conversation(Request $request, ForumTopic $topic, Collection $messages, ?ForumMessage $answer = null): array
    {
        $userId = $request->user() ? (string) $request->user()->getAuthIdentifier() : null;
        $admin = EnsureAdmin::allowed($request->user());
        if ($userId !== null && $messages->isNotEmpty()) {
            ForumReader::markRead($topic, $userId, $messages->last()->id);
            $messages->loadCount(['reports' => fn ($reports) => $reports->when(! $admin, fn ($own) => $own->where('user_id', $userId))]);
        }
        $authorIds = ($admin ? $messages : $messages->where('is_hidden', false))->pluck('user_id');
        if ($answer) {
            $authorIds->push($answer->user_id);
        }

        return [
            'section' => $request->route('section'),
            'topic' => $topic,
            'userId' => $userId,
            'admin' => $admin,
            'canChooseAnswer' => $userId !== null && $topic->canChooseAnswer($userId, $admin),
            'markdown' => new MessageMarkdown(mentions: true),
            'messages' => $messages,
            'authors' => Profile::participants($authorIds, $request->user()),
        ];
    }
}
