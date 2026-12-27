<?php

namespace Anslet\Models;

use Anslet\Facades\AnsletRoles;
use Anslet\Http\Middleware\EnsureAdmin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** @property list<string> $author_roles */
class KnowledgeBaseSettings extends Model
{
    protected $table = 'anslet_knowledge_base_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['author_roles'];

    protected function casts(): array
    {
        return ['author_roles' => 'array'];
    }

    // The section's reader middleware also applies to every authoring route.
    public static function canWrite(Section $section, ?Authenticatable $user): bool
    {
        if (EnsureAdmin::allowed($user)) {
            return true;
        }

        if (! $user instanceof Model || ! $user->exists) {
            return false;
        }

        $roles = $section->knowledgeBaseSettings?->author_roles;

        return $roles && AnsletRoles::rolesFor($user)->contains(fn ($role) => in_array($role->key(), $roles, true));
    }
}
