<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @property string $user_id
 * @property ?string $display_name
 * @property ?string $handle
 * @property ?string $avatar_path
 */
class ProfileRecord extends Model
{
    public const string AVATAR_DIRECTORY = 'anslet/avatars';

    protected $table = 'anslet_profiles';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['user_id', 'display_name', 'handle'];

    /** @throws Throwable */
    public function saveWithAvatar(?UploadedFile $upload, bool $remove): void
    {
        $old = $this->avatar_path;
        $disk = config('anslet.profile.avatar_disk');
        if ($upload) {
            $path = rescue(fn () => $upload->store(self::AVATAR_DIRECTORY, ['disk' => $disk, 'visibility' => 'private']), false);
            if (! $path) {
                throw ValidationException::withMessages(['avatar' => 'Unable to store your avatar. Please try again.']);
            }
            $this->avatar_path = $path;
        } elseif ($remove) {
            $this->avatar_path = null;
        }

        // Keep the previous file until the new handle and photo are saved together.
        try {
            $this->save();
        } catch (Throwable $exception) {
            if ($upload) {
                Storage::disk($disk)->delete($this->avatar_path);
            }

            throw $exception;
        }

        if ($old && $old !== $this->avatar_path) {
            Storage::disk($disk)->delete($old);
        }
    }
}
