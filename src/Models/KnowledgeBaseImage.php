<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $section_id
 * @property string|null $article_id
 * @property string|null $uploaded_by
 * @property Carbon|null $expires_at
 * @property string|null $storage_disk
 * @property string $path
 * @property string $data_uri
 */
class KnowledgeBaseImage extends Model
{
    protected $table = 'anslet_knowledge_base_images';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $hidden = ['uploaded_by', 'storage_disk'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function mimeType(): string
    {
        return match (pathinfo($this->path, PATHINFO_EXTENSION)) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };
    }
}
