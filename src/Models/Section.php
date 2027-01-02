<?php

namespace Anslet\Models;

use Anslet\Enums\SectionNavigation;
use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Http\SectionRoutes;
use Anslet\Support\HostLayouts;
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
 * @property ?string $prefix
 * @property-read string $route_path
 * @property bool $show_in_navigation
 * @property bool $show_on_desktop
 * @property SectionNavigation $navigation
 * @property string|null $layout
 * @property string|null $icon
 * @property string|null $icon_color
 * @property SectionType $type
 * @property int $position
 * @property ?SectionVisibility $visibility
 * @property list<string>|null $roles
 * @property ?ForumSettings $forumSettings
 * @property ?TicketSettings $ticketSettings
 * @property ?KnowledgeBaseSettings $knowledgeBaseSettings
 * @property ?ChannelSettings $channelSettings
 * @property ?DirectMessageSettings $directMessageSettings
 */
class Section extends Model
{
    protected $table = 'anslet_sections';

    protected $fillable = [
        'name', 'type', 'slug', 'prefix', 'position', 'visibility', 'roles', 'icon', 'icon_color',
        'show_in_navigation', 'show_on_desktop', 'navigation', 'layout',
    ];

    protected function casts(): array
    {
        return [
            'type' => SectionType::class,
            'visibility' => SectionVisibility::class,
            'show_in_navigation' => 'boolean',
            'show_on_desktop' => 'boolean',
            'navigation' => SectionNavigation::class,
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

    /** @return HasOne<TicketSettings, $this> */
    public function ticketSettings(): HasOne
    {
        return $this->hasOne(TicketSettings::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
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

    /** @return HasOne<DirectMessageSettings, $this> */
    public function directMessageSettings(): HasOne
    {
        return $this->hasOne(DirectMessageSettings::class);
    }

    /** @return HasMany<DirectMessage, $this> */
    public function directMessages(): HasMany
    {
        return $this->hasMany(DirectMessage::class);
    }

    /** @return HasMany<IncomingWebhook, $this> */
    public function webhooks(): HasMany
    {
        return $this->hasMany(IncomingWebhook::class);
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
            SectionType::SupportTickets => $this->tickets()->exists(),
            SectionType::Channel => $this->posts()->exists() || $this->webhooks()->exists(),
            SectionType::DirectMessages => $this->directMessages()->exists(),
            SectionType::KnowledgeBase, SectionType::Documentation => KnowledgeBaseArticle::query()->where('section_id', $this->id)->exists(),
            default => false,
        };
    }

    public static function urlPrefix(): string
    {
        return Str::finish('/'.trim(config('anslet.base_url'), '/'), '/');
    }

    public function layoutComponent(): ?string
    {
        if (request()->attributes->has(DesktopDevice::class)) {
            return null;
        }

        return $this->type->supportsHostLayout() ? HostLayouts::component($this->layout) : null;
    }

    // A null prefix follows the host configuration. An empty prefix puts the section at the root.
    public function sectionPrefix(): string
    {
        return $this->prefix ?? rtrim(static::urlPrefix(), '/');
    }

    public function setPrefixAttribute(?string $value): void
    {
        if ($value === null || trim($value, '/') === trim(static::urlPrefix(), '/')) {
            $this->attributes['prefix'] = null;

            return;
        }

        $prefix = trim($value, '/');
        $this->attributes['prefix'] = $prefix === '' ? '' : '/'.$prefix;
    }

    public function getRoutePathAttribute(): string
    {
        return ltrim($this->sectionPrefix().'/'.$this->slug, '/');
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== 'route_path') {
            return parent::resolveRouteBinding($value, $field);
        }

        /** @var static|null $section */
        $section = static::query()->where('slug', Str::afterLast($value, '/'))->first();

        return $section?->route_path === $value ? $section : null;
    }

    public static function dashboardSlug(?string $prefix = null): ?string
    {
        $prefix = $prefix === null ? static::urlPrefix() : Str::finish('/'.trim($prefix, '/'), '/');
        $dashboard = '/'.trim(config('anslet.dashboard.path'), '/');

        return str_starts_with($dashboard, $prefix) ? Str::before(Str::after($dashboard, $prefix), '/') : null;
    }

    public static function defaultSlug(string $name, ?string $prefix = null): string
    {
        $slug = Str::slug($name);
        if ($slug === static::dashboardSlug($prefix)) {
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
        ?string $prefix = null,
        bool $showInNavigation = true,
        ?SectionNavigation $navigation = null,
        ?string $layout = null,
        bool $showOnDesktop = true,
    ): self {
        $attributes = compact('name', 'type', 'visibility', 'roles', 'icon', 'prefix') + [
            'icon_color' => $iconColor,
            'show_in_navigation' => $showInNavigation,
            'show_on_desktop' => $showOnDesktop,
            'navigation' => $navigation ?? SectionNavigation::forType($type),
            'layout' => $type->supportsHostLayout() ? $layout : null,
        ];

        return DB::transaction(function () use ($attributes, $type, $slug) {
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

            $section = static::createWithSlug($attributes + ['position' => $position], $slug);
            SectionRoutes::validate($section);
            if ($type === SectionType::Channel) {
                $section->channelSettings()->create();
            } elseif ($type === SectionType::DirectMessages) {
                $section->directMessageSettings()->create();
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
        $slug = $generated ? static::defaultSlug($attributes['name'], $attributes['prefix']) : $slug;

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
