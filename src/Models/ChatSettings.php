<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $section_id
 * @property string $visibility
 * @property list<string> $roles
 */
class ChatSettings extends Model
{
    protected $table = 'anslet_chat_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['visibility', 'roles'];

    protected function casts(): array
    {
        return ['roles' => 'array'];
    }
}
