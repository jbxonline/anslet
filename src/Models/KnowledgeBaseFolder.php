<?php

namespace Anslet\Models;

use Anslet\Support\KnowledgeBaseLinks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $path
 * @property KnowledgeBaseArticle|null $overview
 */
class KnowledgeBaseFolder extends Model
{
    protected $table = 'anslet_knowledge_base_folders';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function overview(): HasOne
    {
        return $this->hasOne(KnowledgeBaseArticle::class, 'folder_id')->whereNull('slug');
    }

    public function title(): string
    {
        return $this->overview?->title ?? Str::headline(Str::afterLast($this->path, '/'));
    }

    public function url(string $libraryUrl): string
    {
        return KnowledgeBaseLinks::folderUrl($libraryUrl, $this->path);
    }

    public static function parentPath(string $path): string
    {
        return str_contains($path, '/') ? Str::beforeLast($path, '/') : '';
    }
}
