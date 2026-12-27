<?php

namespace Anslet\Support;

use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\Mention;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final readonly class MentionInbox
{
    private Collection $sections;

    private ?Builder $query;

    public function __construct(Profile $profile, ?Collection $sections = null)
    {
        $this->sections = $profile->canInteract()
            ? EnsureCanViewSection::visibleSections($sections)->filter(fn ($section) => $section->type->isInteractive())->keyBy('id')
            : new Collection;
        $this->query = $this->sections->isEmpty() ? null : Mention::visibleTo((string) auth()->id(), $this->sections);
    }

    public function unread(): int
    {
        return $this->query?->clone()->whereNull('read_at')->count() ?? 0;
    }

    public function page(int $page = 1): array
    {
        $notifications = $this->query?->clone()->latest('anslet_mentions.id')->simplePaginate(10, page: $page);
        $authors = $notifications?->getCollection()->map(fn (Mention $item) => $item->chat_author ?? $item->forum_author);

        return [
            'notifications' => $notifications,
            'senders' => Profile::participants($authors ?? collect(), auth()->user()),
            'destinations' => $this->sections,
        ];
    }

    public function open(string $id): string
    {
        abort_unless($this->query, 404);
        /** @var Mention $item */
        $item = $this->query->clone()->findOrFail($id);
        $section = $this->sections->get($item->channel_id ?? $item->forum_id);
        $message = $item->chat_message_id ?? $item->forum_message_id;
        $url = $item->chat_message_id
            ? route('anslet.sections.show', [$section, 'message' => $message])
            : route('anslet.topics.show', [$section, $item->topic_id, 'message' => $message]);

        if (! $item->read_at) {
            Mention::query()->whereKey($item->id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return $url.'#message-'.$message;
    }
}
