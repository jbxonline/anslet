<?php

namespace Anslet\Models;

use Anslet\Roles\Role;
use Anslet\Roles\RoleUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $driver
 * @property ?string $spatie_role_id
 * @property string $display_name
 * @property string $icon
 * @property string $color
 */
class RoleRecord extends Model
{
    protected $table = 'anslet_roles';

    protected $fillable = ['driver', 'spatie_role_id', 'display_name', 'color', 'icon'];

    protected $attributes = ['color' => Role::DEFAULT_COLOR, 'icon' => Role::DEFAULT_ICON];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(RoleUsers::model(), 'anslet_role_user', 'role_id', 'user_id');
    }
}
