<?php

namespace Anslet\Models;

use Anslet\Enums\SectionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property SectionType $type
 * @property int $position
 * @property bool $is_active
 */
class Section extends Model
{
    protected $table = 'anslet_sections';

    protected $fillable = ['name', 'type', 'slug'];

    protected function casts(): array
    {
        return [
            'type' => SectionType::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Faq, $this> */
    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class);
    }

    /** @return HasMany<Faq, $this> */
    public function publishedFaqs(): HasMany
    {
        return $this->faqs()
            ->where('is_published', true)
            ->whereHas('section', fn ($query) => $query->where('type', SectionType::Faq)->where('is_active', true));
    }

    public static function add(string $name, SectionType $type): self
    {
        $slug = Str::substr(Str::slug($name), 0, 200) ?: 'section';
        $attributes = ['name' => $name, 'type' => $type];

        // Let the unique index arbitrate concurrent submissions for the same slug.
        $section = static::createOrFirst(['slug' => $slug], $attributes);

        return $section->wasRecentlyCreated
            ? $section
            : static::create($attributes + ['slug' => $slug.'-'.Str::lower(Str::random(8))]);
    }
}
