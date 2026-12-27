<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $section_id
 * @property string $visibility
 * @property list<string> $roles
 * @property bool $allow_user_topics
 */
class ForumSettings extends Model
{
    protected $table = 'anslet_forum_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['visibility', 'roles', 'allow_user_topics'];

    protected function casts(): array
    {
        return ['roles' => 'array', 'allow_user_topics' => 'boolean'];
    }
}
