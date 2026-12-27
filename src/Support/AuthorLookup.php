<?php

namespace Anslet\Support;

use Anslet\Models\ProfileRecord;
use finfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class AuthorLookup
{
    /** @return array{name: string, avatar: ?string}|null */
    public function resolve(string|int|null $author): ?array
    {
        $reference = trim((string) $author);
        if ($reference === '') {
            return null;
        }

        $email = str_contains($reference, '@');
        if (! $email && ! ctype_digit($reference) && ! Str::isUuid($reference) && ! Str::isUlid($reference)) {
            return ['name' => $reference, 'avatar' => null];
        }

        return $this->lookup($reference, $email, config('anslet.authors'));
    }

    /** @return array{name: string, avatar: ?string}|null */
    private function lookup(string $reference, bool $email, array $settings): ?array
    {
        $provider = config('auth.guards.'.auth()->getDefaultDriver().'.provider');
        $model = config("auth.providers.$provider.model");
        $user = is_subclass_of($model, Model::class) ? new $model : null;
        $table = $settings['users_table'] ?? $user?->getTable() ?? config("auth.providers.$provider.table");
        if (! $table) {
            return null;
        }

        // Keep the host's global scopes and connection when using its Eloquent user table.
        $useModel = $user && $user->getTable() === $table;
        $query = $useModel ? $user->newQuery() : DB::table($table);
        $id = $settings['id_column'] ?? ($useModel ? $user->getKeyName() : 'id');
        $column = $email ? $settings['email_column'] : $id;
        $query->where("$table.$column", $reference);

        if (Profile::usesAnslet()) {
            $userId = $query->value("$table.$id");
            if ($userId === null || (! $email && strcasecmp((string) $userId, $reference) !== 0)) {
                return null;
            }

            $profile = ProfileRecord::query()->find((string) $userId);
            if (blank($profile?->display_name)) {
                return null;
            }

            return [
                'name' => $profile->display_name,
                'avatar' => $this->avatar($profile->avatar_path, config('anslet.profile.avatar_disk'), ProfileRecord::AVATAR_DIRECTORY),
            ];
        }

        // Model accessors for the default avatar may depend on other user attributes.
        $avatar = $settings['avatar_column'];
        $query->select($avatar ? "$table.$id" : "$table.*");
        $name = $this->field($query, $table, $id, $settings['name_column'], $settings['name_user_column'], 'author_name');

        if ($avatar) {
            $source = $settings['avatar_table'] ?? $table;
            $field = str_contains($avatar, '.') ? $avatar : "$source.$avatar";
            $avatar = $this->field($query, $table, $id, $field, $settings['avatar_user_column'], 'author_avatar');
        }

        $row = $query->first();
        if (! $row || blank($row->{$name} ?? null)) {
            return null;
        }

        // Some databases coerce a string beginning with digits to an integer key.
        if (! $email && strcasecmp((string) $row->{$id}, $reference) !== 0) {
            return null;
        }

        $value = $avatar
            ? ($row->{$avatar} ?? null)
            : ($row->avatar_url ?? $row->profile_photo_url ?? $row->avatar ?? null);

        return ['name' => $row->{$name}, 'avatar' => $this->avatar($value, $settings['avatar_disk'], $settings['avatar_directory'])];
    }

    private function field(Builder|QueryBuilder $query, string $table, string $id, string $field, string $foreignKey, string $alias): string
    {
        [$source, $column] = str_contains($field, '.') ? explode('.', $field, 2) : [$table, $field];
        if ($source === $table) {
            $query->addSelect("$table.$column");

            return $column;
        }

        $query->leftJoin("$source as $alias", "$alias.$foreignKey", '=', "$table.$id")
            ->addSelect("$alias.$column as $alias");

        return $alias;
    }

    private function avatar(mixed $value, ?string $diskName, string $directory): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        if (! $diskName) {
            return Avatar::url($value);
        }

        $directory = trim($directory, '/').'/';
        if (! str_starts_with($value, $directory) || ! preg_match('~^[a-zA-Z0-9_/-]+\.(?:png|jpe?g|webp|gif)$~iD', $value)) {
            return null;
        }

        try {
            $disk = Storage::disk($diskName);
            if (! $disk->exists($value) || $disk->size($value) > 2 * 1024 * 1024) {
                return null;
            }

            $contents = $disk->get($value);
        } catch (RuntimeException) {
            return null;
        }

        if (! $contents) {
            return null;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}
