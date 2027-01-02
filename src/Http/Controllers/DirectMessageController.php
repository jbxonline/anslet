<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\DirectMessage;
use Anslet\Models\FeedEntry;
use Anslet\Models\Section;
use Anslet\Support\ConversationContext;
use Anslet\Support\DirectReactions;
use Anslet\Support\MemberDirectory;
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
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DirectMessageController
{
    public function index(Request $request, Section $section): View
    {
        $profile = Profile::forUser($request->user());
        if (! $profile->canDirectMessage()) {
            return view('anslet::sections.community', compact('section', 'profile'));
        }

        return view('anslet::direct.index', compact('section', 'profile') + $this->directory($request, $section));
    }

    /** @throws Throwable */
    public function contacts(Request $request, Section $section): JsonResponse
    {
        $this->viewer($request, $section);
        $data = $this->directory($request, $section);

        return response()->json([
            'html' => view('anslet::direct.contacts', compact('section') + $data)->render(),
            'unread' => $data['counts']->sum(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function directory(Request $request, Section $section): array
    {
        $input = $request->validate(['query' => ['nullable', 'string', 'max:100']]);

        return MemberDirectory::contacts($section, ltrim(trim($input['query'] ?? ''), '@'));
    }

    public function avatar(Request $request, Section $section, string $member): StreamedResponse
    {
        abort_unless(Profile::usesAnslet(), 404);
        $this->viewer($request, $section);
        $this->recipient($member, $section);

        return ProfileController::photo($member);
    }

    public function emoji(): BinaryFileResponse
    {
        return response()->file(DirectReactions::PALETTE, ['Content-Type' => 'application/json'])
            ->setPrivate()->setMaxAge(86400);
    }

    public function show(Request $request, Section $section, string $member): Response
    {
        $profile = $this->viewer($request, $section);
        $contact = $this->recipient($member, $section);
        $thread = $this->thread($request, $section, $member);
        $page = MessageHistory::page($request, DirectMessage::timeline($section, $member, $thread?->id))
            ->appends($request->only('thread'));
        $messages = $page->getCollection()->reverse();
        $data = $this->timeline($section, $member, $profile, $contact, $messages, $thread?->id);
        if ($thread) {
            // The reply cursor and read position belong only to this thread.
            $main = MessageHistory::around(DirectMessage::timeline($section, $member, null), $thread->id, 'timeline')
                ->setCursorName('cursor');
            $data['mainChat'] = [
                'page' => $main,
                'messages' => $main->getCollection()->reverse(),
                'context' => ConversationContext::fingerprint($request, $section, $member),
                'reactions' => DirectReactions::summary($main->getCollection()->pluck('id')->all()),
            ];
        }

        return response()->view('anslet::direct.show', [
            'page' => $page,
            'profile' => $profile,
            'contact' => $contact,
            'thread' => $thread,
            'unreadThread' => $thread ? null : $this->unreadThread($section, $member),
        ] + $data)
            ->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function messages(Request $request, Section $section, string $member): JsonResponse
    {
        $profile = $this->viewer($request, $section);
        $contact = $this->recipient($member, $section);
        $thread = $this->thread($request, $section, $member);
        $input = $request->validate([
            'after' => ['required', 'integer', 'min:0'],
            'entries' => ['sometimes', 'string', 'regex:/^[0-9]{1,19}(?:,[0-9]{1,19}){0,49}$/D'],
        ]);
        $scope = DirectMessage::timeline($section, $member, $thread?->id);
        $messages = (clone $scope)->where('id', '>', $input['after'])
            ->orderBy('id')->limit(MessageHistory::PAGE_SIZE + 1)->get();
        $more = $messages->count() > MessageHistory::PAGE_SIZE;
        if ($more) {
            $messages->pop();
        }
        $entries = isset($input['entries']) ? $scope->whereKey(explode(',', $input['entries']))->get() : collect();
        $settings = $section->directMessageSettings;

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('anslet::direct.messages',
                $this->timeline($section, $member, $profile, $contact, $messages, $thread?->id))->render(),
            'more' => $more,
            'canPost' => ! $thread || $settings->allow_replies,
            'activity' => [
                'replies' => $entries->pluck('replies_count', 'id'),
                'unread' => $entries->pluck('unread_replies', 'id'),
                'unreadThread' => $thread ? null : $this->unreadThread($section, $member),
                'reactions' => DirectReactions::summary($entries->pluck('id')->all()),
                'canReact' => $settings->allow_reactions,
                'canReply' => $settings->allow_replies,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function unreadThread(Section $section, string $member): ?int
    {
        return $section->directMessages()->where('user_id', $member)->where('recipient_id', (string) auth()->id())
            ->whereNotNull('parent_id')->whereNull('read_at')->orderBy('id')->value('parent_id');
    }

    /** @param Collection<int, DirectMessage> $messages */
    private function timeline(Section $section, string $member, Profile $profile, Profile $contact, Collection $messages, ?int $parent): array
    {
        $me = (string) auth()->id();
        /** @var DirectMessage|null $last */
        $last = $messages->last();
        if ($last) {
            $read = $section->directMessages()->where('user_id', $member)->where('recipient_id', $me)
                ->where('parent_id', $parent)->whereNull('read_at')->where('id', '<=', $last->id)
                ->getQuery()->update(['read_at' => now()]);
            if ($read) {
                Realtime::directChanged($section->id, $me, null, 'read', $parent);
            }
        }

        return [
            'section' => $section,
            'settings' => $section->directMessageSettings,
            'member' => $member,
            'messages' => $messages,
            'context' => ConversationContext::fingerprint(request(), $section, self::target($member, $parent)),
            'reactions' => DirectReactions::summary($messages->pluck('id')->all()),
            'authors' => collect([$me => $profile, $member => $contact]),
            'markdown' => new MessageMarkdown,
        ];
    }

    /** @throws Throwable */
    public function store(Request $request, Section $section, string $member): Response|RedirectResponse
    {
        DB::transaction(function () use ($request, $section, $member) {
            $section = $this->lock($request, $section, $member);
            $thread = $this->thread($request, $section, $member);
            abort_if($thread && ! $section->directMessageSettings->allow_replies, 403);
            $input = $request->validate(['message' => FeedEntry::MESSAGE_RULES]);
            $me = (string) $request->user()->getAuthIdentifier();
            $section->directMessages()->save(new DirectMessage([
                'user_id' => $me,
                'recipient_id' => $member,
                'parent_id' => $thread?->id,
                'body' => $input['message'],
            ]));
            Realtime::directChanged($section->id, $me, $member, $thread ? 'reply' : 'post', $thread?->id);
        }, 5);

        return $request->expectsJson() ? response()->noContent() : to_route('anslet.direct.show', [$section, $member] + $request->only('thread'));
    }

    /** @throws Throwable */
    public function react(Request $request, Section $section, string $member, string $message): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $section, $member, $message) {
            $section = $this->lock($request, $section, $member);
            abort_unless($section->directMessageSettings->allow_reactions, 403);
            /** @var DirectMessage $entry */
            $entry = DirectMessage::conversation($section, $member)->findOrFail($message);
            ConversationContext::check($request, $section, self::target($member, $entry->parent_id));
            $input = $request->validate(['reaction' => ['required', 'string', 'max:64']]);
            DirectReactions::toggle($entry->id, $input['reaction']);
            Realtime::directChanged($section->id, (string) auth()->id(), $member, 'reaction', $entry->id);
        }, 5);

        return $request->expectsJson()
            ? response()->json(DirectReactions::summary([$message])->get($message, []))->header('Cache-Control', 'private, no-store')
            : back();
    }

    private function lock(Request $request, Section $section, string $member): Section
    {
        $section = Section::query()->lockForUpdate()->findOrFail($section->id);
        abort_unless(EnsureCanViewSection::allowed($section), 403);
        $this->viewer($request, $section);
        $this->recipient($member, $section);

        return $section;
    }

    private static function target(string $member, ?int $parent): string
    {
        return $parent === null ? $member : serialize([$member, $parent]);
    }

    private function thread(Request $request, Section $section, string $member): ?DirectMessage
    {
        $input = $request->validate(['thread' => ['sometimes', 'integer', 'min:1']]);
        /** @var DirectMessage|null $thread */
        $thread = isset($input['thread'])
            ? DirectMessage::conversation($section, $member)->whereNull('parent_id')->findOrFail($input['thread']) : null;
        ConversationContext::check($request, $section, self::target($member, $thread?->id));

        return $thread;
    }

    private function viewer(Request $request, Section $section): Profile
    {
        abort_unless($section->type === SectionType::DirectMessages, 404);
        $profile = Profile::forUser($request->user());
        abort_unless($profile->canDirectMessage(), 403);

        return $profile;
    }

    private function recipient(string $member, Section $section): Profile
    {
        return MemberDirectory::recipient($section, $member) ?? abort(404);
    }
}
