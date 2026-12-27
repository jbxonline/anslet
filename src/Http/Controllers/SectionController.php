<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Facades\AnsletRoles;
use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanManageRoles;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\FeedSettings;
use Anslet\Models\Section;
use Anslet\Models\SupportHomeSettings;
use Anslet\Support\KnowledgeBasePath;
use Anslet\Support\SupportHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class SectionController
{
    public function home(Request $request): RedirectResponse
    {
        $first = EnsureCanViewSection::visibleSections()->first();
        if ($first) {
            return to_route('anslet.sections.show', $first);
        }

        abort_unless(EnsureAdmin::allowed($request->user()), 403);

        return to_route('anslet.dashboard');
    }

    public function index(): View
    {
        $sections = Section::inDisplayOrder();

        return view('anslet::dashboard', [
            'sections' => $sections,
            'canManageRoles' => EnsureCanManageRoles::allowed(),
            'home' => $sections->firstWhere('type', SectionType::SupportHome),
            'types' => SectionType::cases(),
            'audienceRoles' => AnsletRoles::all(countUsers: false),
            'slugExample' => Section::defaultSlug('Getting started'),
        ]);
    }

    /** @throws Throwable */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->details($request);
        $section = DB::transaction(function () use ($request, $validated) {
            $section = Section::add($validated['name'], SectionType::from($validated['type']), $validated['slug'] ?? null);
            $this->saveAudienceSettings($request, $section);

            return $section;
        }, 5);

        return to_route('anslet.dashboard')->with('anslet.created', $section->name);
    }

    /** @throws Throwable */
    public function reorder(Request $request): Response
    {
        $validated = $request->validate([
            'order' => ['required', 'array', 'list'],
            'order.*' => ['integer', 'min:1', 'distinct'],
        ]);

        Section::reorder(array_map('intval', $validated['order']));

        return response()->noContent();
    }

    public function show(Request $request, Section $section): View
    {
        abort_unless($section->is_active || $section->type === SectionType::Faq, 404);

        return match ($section->type) {
            SectionType::SupportHome => $this->supportHome($request, $section),
            SectionType::KnowledgeBase => app(KnowledgeBaseController::class)->index($request, $section),
            SectionType::Faq => EnsureAdmin::allowed($request->user())
                ? app(FaqController::class)->index($section)
                : app(FaqController::class)->read($section),
            SectionType::Forum => app(ForumController::class)->index($request, $section),
            SectionType::Chat => app(ChatController::class)->index($request, $section),
            SectionType::SystemFeed => app(FeedController::class)->index($request, $section),
        };
    }

    private function supportHome(Request $request, Section $section): View
    {
        $input = $request->validate(['query' => ['nullable', 'string', 'max:200']]);
        $settings = SupportHomeSettings::query()->findOrFail(1);
        $home = new SupportHome(EnsureCanViewSection::visibleSections());

        return view('anslet::sections.home', [
            'section' => $section,
            'heading' => $settings->heading ?? SupportHomeSettings::DEFAULT_HEADING,
        ] + $home->content($settings->shortcuts ?? [], Str::squish($input['query'] ?? '')));
    }

    public function edit(Section $section): View
    {
        $isHome = $section->type === SectionType::SupportHome;
        $hasContent = $section->hasContent();

        return view('anslet::sections.edit', [
            'section' => $section,
            'types' => $isHome ? [SectionType::SupportHome] : array_filter(SectionType::cases(), fn ($type) => $type !== SectionType::SupportHome),
            'settings' => $isHome ? SupportHomeSettings::query()->findOrFail(1) : null,
            'options' => $isHome ? (new SupportHome(EnsureCanViewSection::visibleSections()))->shortcutOptions() : [],
            'minPosition' => ! $isHome && Section::hasHome() ? 1 : 0,
            'hasContent' => $hasContent,
            'audienceRoles' => ! $isHome && (! $hasContent || $section->type->audienceKey())
                ? AnsletRoles::all(countUsers: false) : null,
            'directory' => $section->type === SectionType::KnowledgeBase ? (new KnowledgeBasePath($section))->path : null,
        ]);
    }

    /** @throws Throwable */
    public function update(Request $request, Section $section): RedirectResponse
    {
        $section = DB::transaction(function () use ($request, $section) {
            $settings = SupportHomeSettings::lockForSectionChange();
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            $validated = $this->details($request, $section);

            if (isset($validated['type']) && $validated['type'] !== $section->type->value && $section->hasContent()) {
                throw ValidationException::withMessages(['type' => 'This section contains content. Its type cannot be changed.']);
            }

            if ($section->type === SectionType::SupportHome) {
                $settings->update($this->homeSettings($request));
            }

            $previous = $section->type;
            $section->update($validated);
            $this->saveAudienceSettings($request, $section, $previous);

            return $section;
        }, 5);

        return to_route('anslet.dashboard')->with('anslet.updated', $section->name);
    }

    private function saveAudienceSettings(Request $request, Section $section, ?SectionType $previous = null): void
    {
        $new = $previous !== $section->type;
        if ($new && $previous?->audienceKey()) {
            $section->{$previous->audienceKey().'Settings'}()->delete();
        }

        $key = $section->type->audienceKey();
        if (! $key || (! $new && ! $request->has($key))) {
            return;
        }

        $relation = $key.'Settings';
        $visibility = ['public', 'private'];
        if (! $new && $section->type->isInteractive() && ($section->$relation?->visibility ?? 'host') === 'host') {
            $visibility[] = 'host';
        }
        $toggles = match ($key) {
            'chat' => [],
            'forum' => ['allow_user_topics'],
            'feed' => ['allow_reactions', 'allow_replies'],
        };
        $defaults = ['visibility' => 'private'];
        $rules = [
            "$key.visibility" => ['required', 'string', Rule::in($visibility)],
            "$key.roles" => ['array', 'list'],
            "$key.roles.*" => ['string', 'distinct'],
        ];
        foreach ($toggles as $toggle) {
            $rules["$key.$toggle"] = ['boolean'];
        }
        if ($key === 'feed') {
            // Older dashboard forms have no feed settings at all.
            $defaults['channel'] = trim(preg_replace('/[^a-z]+/', '-', strtolower($section->slug)), '-') ?: 'updates';
            $rules['feed.channel'] = [
                ...FeedSettings::CHANNEL_RULES,
                Rule::unique(FeedSettings::class, 'channel')->ignore($section->id, 'section_id'),
            ];
        }
        $rules[$key] = [Rule::array([...array_keys($defaults), 'roles', ...$toggles])];
        $input = Validator::make([$key => $request->input($key, $defaults)], $rules, [
            'feed.channel.regex' => 'Use lowercase letters separated by single hyphens.',
            'feed.channel.unique' => 'This channel name is already in use.',
            'feed.channel.required' => 'Enter a channel name.',
        ])->validate()[$key];

        $input['roles'] = $input['visibility'] === 'private' ? ($input['roles'] ?? []) : [];
        if ($input['roles'] && array_diff($input['roles'], AnsletRoles::all(countUsers: false)->map->key()->all())) {
            throw ValidationException::withMessages(["$key.roles" => 'Choose roles available to this application.']);
        }

        $section->$relation()->updateOrCreate([], $input + array_fill_keys($toggles, false));
    }

    private function homeSettings(Request $request): array
    {
        $settings = $request->validate([
            'heading' => ['nullable', 'string', 'max:120'],
            'shortcuts' => ['array', 'list', 'max:3'],
            'shortcuts.*' => ['nullable', 'string', 'distinct', 'regex:/^(?:(?:section|faq):[1-9]\d{0,18}|article:[0-9a-f]{64})$/D'],
        ]);

        if (isset($settings['shortcuts'])) {
            $keys = array_values(array_filter($settings['shortcuts']));
            $home = new SupportHome(EnsureCanViewSection::visibleSections());
            if (array_diff($keys, array_keys($home->shortcutOptions($keys)))) {
                throw ValidationException::withMessages(['shortcuts' => 'Choose an available section, article or published FAQ.']);
            }
            $settings['shortcuts'] = $keys;
        }

        return $settings;
    }

    private function details(Request $request, ?Section $section = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['bail', $section ? 'required' : 'nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::notIn([Section::dashboardSlug()])],
            'type' => [$section ? 'sometimes' : 'required', 'string', Rule::enum(SectionType::class)],
        ];

        if ($section) {
            $rules['slug'][] = Rule::unique(Section::class)->ignore($section);
            $rules['is_active'] = ['boolean'];
            if ($section->type === SectionType::SupportHome) {
                $rules['type'] = ['sometimes', Rule::in([SectionType::SupportHome->value])];
                $rules['position'] = ['integer', 'in:0'];
            } else {
                $rules['type'][] = Rule::notIn([SectionType::SupportHome->value]);
                $rules['position'] = ['integer', Section::hasHome() ? 'min:1' : 'min:0', 'max:2147483647'];
            }
        }

        return $request->validate($rules, [
            'slug.alpha_dash' => 'Use letters, numbers, hyphens or underscores for the slug.',
            'slug.not_in' => 'This slug is reserved for the dashboard.',
        ]);
    }
}
