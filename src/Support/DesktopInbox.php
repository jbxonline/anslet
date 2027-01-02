<?php

namespace Anslet\Support;

use Anslet\Enums\SectionType;
use Anslet\Enums\TicketRole;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ChatReader;
use Anslet\Models\ForumMessage;
use Anslet\Models\Mention;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Models\TicketMessage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use League\CommonMark\Exception\CommonMarkException;

final readonly class DesktopInbox
{
    private Collection $sections;

    private Profile $profile;

    public function __construct(private string $user, private bool $previews)
    {
        $this->sections = EnsureCanViewSection::visibleSections()->keyBy('id');
        $this->profile = Profile::forUser(auth()->user());
    }

    // Recheck the current audience, membership, moderation and read position on every delivery.
    public function resolve(array $event): ?array
    {
        $section = $this->sections->get($event['section']);
        if (! $section) {
            return null;
        }

        $id = $event['source'];

        return match ($event['kind']) {
            'chat_mention', 'forum_mention' => $this->mention($section, $id, $event['kind'] === 'chat_mention'),
            'following' => $this->following($section, $id),
            'direct' => $this->direct($section, $id),
            'assignment', 'reply' => $this->ticket($section, $id, $event['kind'] === 'assignment'),
            'announcement' => $this->announcement($section, $id),
            default => null,
        };
    }

    private function item(string $kind, string $title, string $url, ?string $text = null): array
    {
        if (! $this->previews) {
            return compact('kind', 'url');
        }
        try {
            $preview = $text ? Str::limit(Str::squish((new MessageMarkdown)->plainText($text)), 140) : null;
        } catch (CommonMarkException $exception) {
            report($exception);
            $preview = null;
        }

        return compact('kind', 'title', 'url', 'preview');
    }

    private function mention(Section $section, int $id, bool $chat): ?array
    {
        if (! $this->profile->canInteract()) {
            return null;
        }
        $mention = Mention::visibleTo($this->user, new Collection([$section]))
            ->whereNull('anslet_mentions.read_at')
            ->where($chat ? 'anslet_mentions.chat_message_id' : 'anslet_mentions.forum_message_id', $id)
            ->addSelect('chat.body as chat_body', 'reply.body as forum_body')->first();
        if (! $mention) {
            return null;
        }
        $url = $chat ? route('anslet.sections.show', [$section, 'message' => $id])
            : route('anslet.topics.show', [$section, $mention->topic_id, 'message' => $id]);
        /** @var Profile|null $sender */
        $sender = $this->previews
            ? Profile::participants(collect([$mention->chat_author ?? $mention->forum_author]), auth()->user())->first()
            : null;
        $title = ($sender?->label() ?? 'Someone').' mentioned you in '.$section->name;

        return $this->item('mention', $title, $url.'#message-'.$id, $mention->chat_body ?? $mention->forum_body)
            + ['mention' => $mention->id];
    }

    private function following(Section $section, int $id): ?array
    {
        if ($section->type !== SectionType::Forum || ! $this->profile->canInteract()) {
            return null;
        }
        $entry = ForumMessage::query()->where('is_hidden', false)->where('user_id', '!=', $this->user)
            ->whereHas('topic', fn ($topics) => $topics->where('section_id', $section->id)
                ->whereHas('readers', fn ($readers) => $readers->where('user_id', $this->user)
                    ->where('is_subscribed', true)->where('last_read_message_id', '<', $id)))
            ->with('topic')->find($id);

        return $entry ? $this->item('following', 'New reply in '.$entry->topic->title,
            route('anslet.topics.show', [$section, $entry->topic_id, 'message' => $id]).'#message-'.$id, $entry->body) : null;
    }

    private function direct(Section $section, int $id): ?array
    {
        if ($section->type !== SectionType::DirectMessages || ! $this->profile->canDirectMessage()) {
            return null;
        }
        $entry = $section->directMessages()->where('recipient_id', $this->user)->whereNull('read_at')->find($id);
        if (! $entry || ! ($sender = MemberDirectory::recipient($section, $entry->user_id))) {
            return null;
        }

        return $this->item('direct', 'Direct message from '.$sender->label(),
            route('anslet.direct.show', [$section, $entry->user_id, 'thread' => $entry->parent_id, 'message' => $id]).'#message-'.$id,
            $entry->body);
    }

    private function ticket(Section $section, int $id, bool $assignment): ?array
    {
        $role = EnsureCanViewSection::ticketRole($section);
        if (! $role) {
            return null;
        }
        $entry = $assignment ? null : TicketMessage::query()->find($id);
        $ticket = Ticket::visibleTo($section, $role, $this->user)->find($assignment ? $id : $entry?->ticket_id);
        if (! $ticket || ($assignment && ($ticket->closed_at || $ticket->assignee_id !== $this->user))) {
            return null;
        }
        if ($role !== TicketRole::Poster && $ticket->assignee_id !== null && $ticket->assignee_id !== $this->user) {
            return null;
        }
        if ($ticket->readers()->where('user_id', $this->user)
            ->where('last_read_message_id', '>=', $assignment ? $ticket->last_message_id : $id)->exists()) {
            return null;
        }
        $url = route('anslet.tickets.show', [$section, $ticket, 'message' => $entry?->id]);
        $title = $assignment ? 'Ticket assigned to you' : 'Ticket reply';

        return $this->item($assignment ? 'assignment' : 'reply', $title.' · '.$ticket->title,
            $assignment ? $url : $url.'#message-'.$id, $entry?->body);
    }

    private function announcement(Section $section, int $id): ?array
    {
        if ($section->type !== SectionType::Channel || (! $this->profile->canInteract() && $section->hasChat())) {
            return null;
        }
        $read = ChatReader::query()->where('section_id', $section->id)->where('user_id', $this->user)->first();
        if ($read && max($read->last_read_message_id, $read->last_read_update_id) >= $id) {
            return null;
        }
        $post = $section->posts()->whereNull('chat_message_id')->find($id);

        return $post ? $this->item('announcement', 'Announcement in '.$section->name,
            route('anslet.feed.thread', [$section, $post->id]).'#update-'.$id, $post->message) : null;
    }
}
