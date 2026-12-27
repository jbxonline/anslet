<?php

namespace Anslet\Models;

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $icon
 * @property string|null $icon_color
 * @property SectionType $type
 * @property int $position
 * @property ?SectionVisibility $visibility
 * @property list<string>|null $roles
 * @property ?ForumSettings $forumSettings
 * @property ?KnowledgeBaseSettings $knowledgeBaseSettings
 * @property ?ChannelSettings $channelSettings
 */
class Section extends Model
{
    protected $table = 'anslet_sections';

    protected $fillable = ['name', 'type', 'slug', 'position', 'visibility', 'roles', 'icon', 'icon_color'];

    protected function casts(): array
    {
        return [
            'type' => SectionType::class,
            'visibility' => SectionVisibility::class,
            'roles' => 'array',
        ];
    }

    /** @return Collection<int, self> */
    public static function inDisplayOrder(): Collection
    {
        return static::query()->orderBy('position')->orderBy('id')->get();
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
            ->whereHas('section', fn ($query) => $query->where('type', SectionType::Faq));
    }

    /** @return HasOne<KnowledgeBaseSettings, $this> */
    public function knowledgeBaseSettings(): HasOne
    {
        return $this->hasOne(KnowledgeBaseSettings::class);
    }

    /** @return HasOne<ForumSettings, $this> */
    public function forumSettings(): HasOne
    {
        return $this->hasOne(ForumSettings::class);
    }

    /** @return HasMany<ForumTopic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(ForumTopic::class);
    }

    /** @return HasMany<ChatMessage, $this> */
    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /** @return HasOne<ChannelSettings, $this> */
    public function channelSettings(): HasOne
    {
        return $this->hasOne(ChannelSettings::class);
    }

    public function hasChat(): bool
    {
        return $this->type === SectionType::Channel && ($this->channelSettings->posting !== 'nobody' || $this->chatMessages()->exists());
    }

    /** @return HasMany<FeedEntry, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(FeedEntry::class);
    }

    public function hasContent(): bool
    {
        return match ($this->type) {
            SectionType::Faq => $this->faqs()->exists(),
            SectionType::Forum => $this->topics()->exists(),
            SectionType::Channel => $this->posts()->exists(),
            SectionType::KnowledgeBase, SectionType::Documentation => KnowledgeBaseArticle::query()->where('section_id', $this->id)->exists(),
            default => false,
        };
    }

    public static function urlPrefix(): string
    {
        return Str::finish('/'.trim(config('anslet.base_url'), '/'), '/');
    }

    public static function dashboardSlug(): ?string
    {
        $prefix = static::urlPrefix();
        $dashboard = '/'.trim(config('anslet.dashboard.path'), '/');

        return str_starts_with($dashboard, $prefix) ? Str::before(Str::after($dashboard, $prefix), '/') : null;
    }

    public static function defaultSlug(string $name): string
    {
        $slug = Str::slug($name);
        if ($slug === static::dashboardSlug()) {
            $slug .= '-section';
        }

        return $slug === '' ? 'section' : Str::substr($slug, 0, 255);
    }

    /**
     * @param  list<string>  $roles
     *
     * @throws Throwable
     */
    public static function add(
        string $name,
        SectionType $type,
        ?string $slug = null,
        ?SectionVisibility $visibility = null,
        array $roles = [],
        ?string $icon = null,
        ?string $iconColor = null,
    ): self {
        return DB::transaction(function () use ($name, $type, $slug, $visibility, $roles, $icon, $iconColor) {
            SupportHomeSettings::lockForSectionChange();
            $hasHome = static::hasHome();
            $position = 0;

            if ($type === SectionType::SupportHome) {
                if ($hasHome) {
                    throw ValidationException::withMessages(['type' => 'Support Home already exists.']);
                }

                static::query()->increment('position');
            } elseif ($hasHome) {
                $position = static::query()->max('position') + 1;
            }

            $attributes = compact('name', 'type', 'position', 'visibility', 'roles', 'icon');
            $section = static::createWithSlug($attributes + ['icon_color' => $iconColor], $slug);
            if ($type === SectionType::Channel) {
                $section->channelSettings()->create();
            }

            return $section;
        }, 5);
    }

    /**
     * @param  list<int>  $order  All section IDs in display order, including hidden sections.
     *
     * @throws ValidationException If the list has changed or Support Home would move.
     * @throws Throwable
     */
    public static function reorder(array $order): void
    {
        DB::transaction(function () use ($order) {
            SupportHomeSettings::lockForSectionChange();
            $sections = static::query()->get()->keyBy('id');

            if (count($order) !== $sections->count() || array_diff($sections->modelKeys(), $order)) {
                throw ValidationException::withMessages(['order' => 'The section list has changed. Refresh the dashboard and try again.']);
            }

            $home = $sections->firstWhere('type', SectionType::SupportHome);
            if ($home && $order[0] !== $home->getKey()) {
                throw ValidationException::withMessages(['order' => 'Support Home must stay first.']);
            }

            foreach ($order as $position => $id) {
                $sections[$id]->update(['position' => $position]);
            }
        }, 5);
    }

    public static function hasHome(): bool
    {
        return static::query()->where('type', SectionType::SupportHome)->exists();
    }

    private static function createWithSlug(array $attributes, ?string $slug): self
    {
        $generated = blank($slug);
        $slug = $generated ? static::defaultSlug($attributes['name']) : $slug;

        // Let the unique index arbitrate concurrent submissions for the same slug.
        $section = static::createOrFirst(['slug' => $slug], $attributes);

        if ($section->wasRecentlyCreated) {
            return $section;
        }

        if (! $generated) {
            throw ValidationException::withMessages(['slug' => 'This slug is already in use.']);
        }

        $suffix = '-'.Str::lower(Str::random(8));

        return static::create($attributes + ['slug' => Str::substr($slug, 0, 255 - strlen($suffix)).$suffix]);
    }
}
