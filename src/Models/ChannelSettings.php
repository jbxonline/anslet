<?php

namespace Anslet\Models;

use Anslet\Facades\AnsletRoles;
use Anslet\Http\Middleware\EnsureAdmin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $posting
 * @property list<string>|null $posting_roles
 * @property ?string $publishing_key
 * @property bool $allow_system
 * @property bool $allow_reactions
 * @property bool $allow_replies
 */
class ChannelSettings extends Model
{
    public const array PUBLISHING_KEY_RULES = ['bail', 'required', 'string', 'max:255', 'regex:/^[a-z]+(?:-[a-z]+)*$/D'];

    public const array POSTING = [
        'readers' => 'All signed-in readers',
        'roles' => 'Admins and selected roles',
        'admins' => 'Admins only',
        'nobody' => 'Nobody',
    ];

    protected $table = 'anslet_channel_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['posting', 'posting_roles', 'publishing_key', 'allow_system', 'allow_reactions', 'allow_replies'];

    protected function casts(): array
    {
        return ['posting_roles' => 'array', 'allow_system' => 'boolean', 'allow_reactions' => 'boolean', 'allow_replies' => 'boolean'];
    }

    // Section access and the profile requirement are checked separately.
    public function canPost(?Authenticatable $user): bool
    {
        return $user && match ($this->posting) {
            'readers' => true,
            'admins' => EnsureAdmin::allowed($user),
            'roles' => EnsureAdmin::allowed($user) || ($user instanceof Model && $user->exists && $this->posting_roles
                && AnsletRoles::rolesFor($user)->contains(fn ($role) => in_array($role->key(), $this->posting_roles, true))),
            default => false,
        };
    }
}
