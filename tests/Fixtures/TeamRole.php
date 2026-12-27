<?php

namespace Anslet\Tests\Fixtures;

use Spatie\Permission\Models\Role;

// Eloquent caches the guardable columns by model class. This schema includes team_id.
class TeamRole extends Role {}
