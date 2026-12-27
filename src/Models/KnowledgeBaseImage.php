<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $path
 * @property string $data_uri
 */
class KnowledgeBaseImage extends Model
{
    protected $table = 'anslet_knowledge_base_images';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;
}
