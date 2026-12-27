<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $section_id
 * @property string $user_id
 * @property string $body
 * @property Carbon $created_at
 */
class ChatMessage extends Model
{
    public const int MAX_LENGTH = 5000;

    protected $table = 'anslet_chat_messages';

    protected $fillable = ['user_id', 'body'];

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
