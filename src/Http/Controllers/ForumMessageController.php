<?php

namespace Anslet\Http\Controllers;

use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Models\ForumMessage;
use Anslet\Models\ForumTopic;
use Anslet\Models\Section;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ForumMessageController
{
    /** @throws Throwable */
    public function answer(Request $request, Section $section, string $topic, string $message): RedirectResponse
    {
        DB::transaction(function () use ($request, $section, $topic, $message) {
            /** @var ForumTopic $topic */
            $topic = $section->topics()->lockForUpdate()->findOrFail($topic);
            $user = $request->user();
            abort_unless($topic->canChooseAnswer((string) $user->getAuthIdentifier(), EnsureAdmin::allowed($user)), 403);
            /** @var ForumMessage $reply */
            $reply = $topic->visibleMessages()->findOrFail($message);
            abort_if($reply->is($topic->openingMessage), 422);
            $input = $request->validate(['accepted' => ['required', 'boolean']]);
            // A stale "Remove answer" form must not clear a newer selection.
            if ($input['accepted'] || $topic->accepted_message_id === $reply->id) {
                ForumTopic::query()->whereKey($topic->id)->increment('revision', 1, ['accepted_message_id' => $input['accepted'] ? $reply->id : null]);
            }
        }, 5);

        return to_route('anslet.topics.show', [$section, $topic]);
    }

    /** @throws Throwable */
    public function report(Request $request, Section $section, string $topic, string $message): RedirectResponse
    {
        $input = $request->validateWithBag("report-$message", ['reason' => ['nullable', 'string', 'max:500']]);
        DB::transaction(function () use ($request, $section, $topic, $message, $input) {
            /** @var ForumTopic $topic */
            $topic = $section->topics()->lockForUpdate()->findOrFail($topic);
            /** @var ForumMessage $entry */
            $entry = $topic->visibleMessages()->findOrFail($message);
            $userId = (string) $request->user()->getAuthIdentifier();
            abort_if($entry->user_id === $userId, 403);
            $entry->reports()->firstOrCreate(['user_id' => $userId], $input);
        }, 5);

        return to_route('anslet.topics.show', [$section, $topic])->with('anslet.forum', 'Message reported to the forum admins.');
    }

    public function reports(Request $request, Section $section): View
    {
        $messages = ForumMessage::reportedIn($section)->with(['topic', 'reports'])->latest('id')->paginate(20);

        return view('anslet::forum.reports', [
            'section' => $section,
            'messages' => $messages,
            'markdown' => new MessageMarkdown,
            'authors' => Profile::participants($messages->getCollection()->pluck('user_id'), $request->user()),
        ]);
    }

    /** @throws Throwable */
    public function moderate(Request $request, Section $section, string $topic, string $message): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'string', 'in:hide,restore,dismiss']])['action'];
        DB::transaction(function () use ($section, $topic, $message, $action) {
            /** @var ForumTopic $topic */
            $topic = $section->topics()->lockForUpdate()->findOrFail($topic);
            /** @var ForumMessage $entry */
            $entry = $topic->messages()->findOrFail($message);
            if ($action !== 'dismiss') {
                $entry->is_hidden = $action === 'hide';
                $entry->save();
                $clearAnswer = $entry->is_hidden && $topic->accepted_message_id === $entry->id;
                ForumTopic::query()->whereKey($topic->id)->increment('revision', 1, $clearAnswer ? ['accepted_message_id' => null] : []);
            }
            $entry->reports()->delete();
        }, 5);

        $response = $request->boolean('from_reports')
            ? to_route('anslet.topics.reports', $section)
            : to_route('anslet.topics.show', [$section, $topic]);

        return $response->with('anslet.forum', match ($action) {
            'hide' => 'Message hidden from members.',
            'restore' => 'Message restored.',
            'dismiss' => 'Reports dismissed. The message is still visible.',
        });
    }
}
