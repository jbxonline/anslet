<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Random\RandomException;

/**
 * @property int $id
 * @property int $section_id
 * @property string $name
 * @property ?string $icon
 * @property ?string $icon_color
 * @property string $token_hash
 * @property ?Carbon $last_used_at
 */
class IncomingWebhook extends Model
{
    protected $table = 'anslet_incoming_webhooks';

    protected $fillable = ['name', 'icon', 'icon_color'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /** @throws RandomException */
    public function issueToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->token_hash = hash('sha256', $token);
        $this->last_used_at = null;
        $this->save();

        return $token;
    }
}
