<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $entry_id
 * @property string $user_id
 * @property string $body
 * @property Carbon $created_at
 */
class FeedReply extends Model
{
    protected $table = 'anslet_feed_replies';

    protected $fillable = ['user_id', 'body'];
}
