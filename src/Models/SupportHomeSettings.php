<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string|null $heading
 * @property list<string>|null $shortcuts
 */
class SupportHomeSettings extends Model
{
    public const string DEFAULT_HEADING = 'How can we help?';

    protected $table = 'anslet_support_home';

    protected $fillable = ['heading', 'shortcuts'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['shortcuts' => 'array'];
    }

    public static function lockForSectionChange(): self
    {
        // SQLite ignores FOR UPDATE. Acquire the write lock before reading positions
        // so concurrent transactions wait instead of trying to upgrade a read lock.
        if ((new static)->getConnection()->getDriverName() === 'sqlite') {
            static::query()->whereKey(1)->update(['id' => 1]);
        }

        return static::query()->lockForUpdate()->findOrFail(1);
    }
}
