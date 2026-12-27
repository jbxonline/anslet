<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $section_id
 * @property string $title
 * @property bool $is_pinned
 * @property bool $is_archived
 * @property bool $is_read_only
 * @property ?int $accepted_message_id
 * @property int $revision
 * @property ForumMessage $openingMessage
 */
class ForumTopic extends Model
{
    protected $table = 'anslet_forum_topics';

    protected $fillable = ['title', 'is_read_only', 'is_archived', 'is_pinned'];

    protected function casts(): array
    {
        return [
            'is_read_only' => 'boolean',
            'is_archived' => 'boolean',
            'is_pinned' => 'boolean',
            'accepted_message_id' => 'integer',
        ];
    }

    /** @return HasMany<ForumMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ForumMessage::class, 'topic_id');
    }

    public function visibleMessages(): HasMany
    {
        return $this->messages()->where('is_hidden', false);
    }

    public function readers(): HasMany
    {
        return $this->hasMany(ForumReader::class, 'topic_id');
    }

    public function canChooseAnswer(string $userId, bool $admin): bool
    {
        return ! $this->is_archived && ($admin || $this->openingMessage->user_id === $userId);
    }

    /** @return HasOne<ForumMessage, $this> */
    public function openingMessage(): HasOne
    {
        return $this->messages()->one()->oldestOfMany();
    }

    public function acceptsReplies(): bool
    {
        return ! $this->is_read_only && ! $this->is_archived;
    }
}
