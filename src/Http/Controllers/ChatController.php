<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ChatMessage;
use Anslet\Models\ChatReader;
use Anslet\Models\Mention;
use Anslet\Models\Section;
use Anslet\Support\MessageHistory;
use Anslet\Support\MessageMarkdown;
use Anslet\Support\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ChatController
{
    public function index(Request $request, Section $section): View
    {
        $profile = Profile::forUser($request->user());
        if (! $profile->canInteract()) {
            return view('anslet::sections.community', compact('section', 'profile'));
        }

        $page = MessageHistory::page($request, $section->chatMessages());

        return view('anslet::chat.index', [
            'section' => $section,
            'profile' => $profile,
            'page' => $page,
            'context' => $this->context($request, $section),
        ] + $this->conversation($request, $section, $page->getCollection()->reverse()));
    }

    /** @throws Throwable */
    public function messages(Request $request, Section $section): JsonResponse
    {
        $this->ensureChannel($request, $section);
        $input = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $messages = $section->chatMessages()->where('id', '>', $input['after'])
            ->orderBy('id')->limit(MessageHistory::PAGE_SIZE + 1)->get();
        $more = $messages->count() > MessageHistory::PAGE_SIZE;
        if ($more) {
            $messages->pop();
        }

        return response()->json([
            'html' => $messages->isEmpty() ? '' : view('anslet::chat.messages', $this->conversation($request, $section, $messages))->render(),
            'more' => $more,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function store(Request $request, Section $section): RedirectResponse|Response
    {
        DB::transaction(function () use ($request, $section) {
            // Serialize the first message with type changes and recheck the current audience.
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            abort_unless(EnsureCanViewSection::allowed($section), 403);
            $this->ensureChannel($request, $section);
            $input = $request->validate([
                'message' => ['required', 'string', 'max:'.ChatMessage::MAX_LENGTH, 'regex:/[^\s\p{Z}\p{Cf}]/u'],
            ]);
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

    private function ensureChannel(Request $request, Section $section): void
    {
        abort_unless($section->is_active && $section->type === SectionType::Chat, 404);
        abort_unless(Profile::forUser($request->user())->canInteract(), 403);
        abort_if($request->has('context') && $request->input('context') !== $this->context($request, $section), 409);
    }

    private function context(Request $request, Section $section): string
    {
        // Stop an open composer if the slug is reused, the account switches or the audience changes.
        return hash('sha256', serialize([
            $section->id, $request->user()->getAuthIdentifier(),
            $section->chatSettings?->visibility, $section->chatSettings?->roles,
        ]));
    }

    /** @param Collection<int, ChatMessage> $messages */
    private function conversation(Request $request, Section $section, Collection $messages): array
    {
        if ($messages->isNotEmpty()) {
            ChatReader::markRead($section, (string) $request->user()->getAuthIdentifier(), $messages->last()->id);
        }

        return [
            'messages' => $messages,
            'markdown' => new MessageMarkdown(mentions: true),
            'authors' => Profile::participants($messages->pluck('user_id'), $request->user()),
        ];
    }
}
