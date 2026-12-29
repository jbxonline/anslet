<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $last_read_message_id
 */
class TicketReader extends Model
{
    protected $table = 'anslet_ticket_readers';

    public $timestamps = false;

    protected $fillable = ['user_id', 'last_read_message_id'];
}
