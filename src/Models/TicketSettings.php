<?php

namespace Anslet\Models;

use Anslet\Enums\TicketRole;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $section_id
 * @property list<string> $posting_roles
 * @property list<string> $agent_roles
 * @property int $inactivity_days
 * @property bool $email_enabled
 * @property ?string $sla_message
 */
class TicketSettings extends Model
{
    protected $table = 'anslet_ticket_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['posting_roles', 'agent_roles', 'inactivity_days', 'email_enabled', 'sla_message'];

    protected function casts(): array
    {
        return ['posting_roles' => 'array', 'agent_roles' => 'array', 'inactivity_days' => 'integer', 'email_enabled' => 'boolean'];
    }

    public function roleFor(array $keys): ?TicketRole
    {
        if (array_intersect($this->agent_roles, $keys)) {
            return TicketRole::Agent;
        }

        return array_intersect($this->posting_roles, $keys) ? TicketRole::Poster : null;
    }
}
