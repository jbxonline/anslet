<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $message_id
 * @property string $user_id
 * @property ?string $reason
 */
class ForumReport extends Model
{
    protected $table = 'anslet_forum_reports';

    protected $fillable = ['user_id', 'reason'];
}
