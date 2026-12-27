<?php

namespace Anslet\Models;

use Anslet\Support\FaqAnswer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/**
 * @property int $id
 * @property string $question
 * @property string $answer
 * @property bool $is_published
 */
class Faq extends Model
{
    protected $table = 'anslet_faqs';

    protected $fillable = ['question', 'answer'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function formattedAnswer(): HtmlString
    {
        return new HtmlString(FaqAnswer::render($this->answer));
    }
}
