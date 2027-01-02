<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionNavigation;
use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\AnsletRoles;
use Anslet\Http\Middleware\EnsureAdmin;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Http\RootRedirect;
use Anslet\Http\SectionRoutes;
use Anslet\Models\ChannelSettings;
use Anslet\Models\DesktopDevice;
use Anslet\Models\Section;
use Anslet\Models\SupportHomeSettings;
use Anslet\Models\TicketMessage;
use Anslet\Models\TicketSettings;
use Anslet\Support\FontAwesome;
use Anslet\Support\HostLayouts;
use Anslet\Support\Realtime;
use Anslet\Support\SupportHome;
use Anslet\Support\TicketAssignments;
use Anslet\TicketEmail\TicketEmail;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class SectionController
{
    /** @throws AuthenticationException */
    public function home(Request $request): RedirectResponse|View
    {
        $sections = EnsureCanViewSection::visibleSections();
        if ($sections->isNotEmpty()) {
            $target = $request->attributes->get(RootRedirect::class);

            return to_route('anslet.sections.show', $sections->find($target) ?? $sections->first());
        }

        if (! $request->user()) {
            throw new AuthenticationException;
        }
        if (EnsureAdmin::allowed($request->user())) {
            return to_route('anslet.dashboard');
        }
        abort_unless($request->attributes->has(DesktopDevice::class), 403);

        return view('anslet::desktop.empty');
    }

    public function index(): View
    {
        $sections = Section::inDisplayOrder();

        return view('anslet::dashboard', [
            'sections' => $sections,
            'home' => $sections->firstWhere('type', SectionType::SupportHome),
            'types' => SectionType::cases(),
            'audienceRoles' => AnsletRoles::all(countUsers: false),
            'slugExample' => Section::defaultSlug('Getting started'),
        ]);
    }

    /** @throws Throwable */
    public function store(Request $request): RedirectResponse
    {
        [$validated, $settings] = $this->details($request);
        $section = DB::transaction(function () use ($settings, $validated) {
            $section = Section::add(
                $validated['name'], SectionType::from($validated['type']), $validated['slug'] ?? null,
                SectionVisibility::from($validated['visibility']), $validated['roles'],
                $validated['icon'] ?? null, $validated['icon_color'] ?? null,
                prefix: $validated['prefix'] ?? null,
                showInNavigation: $validated['show_in_navigation'] ?? true,
                navigation: isset($validated['navigation']) ? SectionNavigation::from($validated['navigation']) : null,
                layout: $validated['layout'] ?? null,
                showOnDesktop: $validated['show_on_desktop'] ?? true,
            );
            $this->saveTypeSettings($settings, $section);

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

    /** @throws Throwable */
    public function show(Request $request, Section $section): View
    {
        return match ($section->type) {
            SectionType::SupportHome => $this->supportHome($request, $section),
            SectionType::KnowledgeBase, SectionType::Documentation => app(KnowledgeBaseController::class)->index($request, $section),
            SectionType::Faq => EnsureAdmin::allowed($request->user()) && ! $section->layoutComponent()
                ? app(FaqController::class)->index($section)
                : app(FaqController::class)->read($section),
            SectionType::Forum => app(ForumController::class)->index($request, $section),
            SectionType::SupportTickets => app(TicketController::class)->index($request, $section),
            SectionType::Channel => app(ChannelController::class)->index($request, $section),
            SectionType::DirectMessages => app(DirectMessageController::class)->index($request, $section),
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
            'audienceRoles' => AnsletRoles::all(countUsers: false),
        ]);
    }

    /** @throws Throwable */
    public function update(Request $request, Section $section): RedirectResponse
    {
        $section = DB::transaction(function () use ($request, $section) {
            $settings = SupportHomeSettings::lockForSectionChange();
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            [$validated, $typeSettings] = $this->details($request, $section);

            if (isset($validated['type']) && $validated['type'] !== $section->type->value && $section->hasContent()) {
                throw ValidationException::withMessages(['type' => 'This section contains content. Its type cannot be changed.']);
            }

            if ($section->type === SectionType::SupportHome) {
                $settings->update($this->homeSettings($request));
            }

            $previous = $section->type;
            $section->fill($validated);
            SectionRoutes::validate($section);
            $section->save();
            $this->saveTypeSettings($typeSettings, $section, $previous);
            if ($previous === SectionType::Channel) {
                Realtime::changed($section->id, 'settings');
            }

            return $section;
        }, 5);

        return to_route('anslet.dashboard')->with('anslet.updated', $section->name);
    }

    /** @throws Throwable */
    private function saveTypeSettings(?array $settings, Section $section, ?SectionType $previous = null): void
    {
        if ($previous !== $section->type) {
            match ($previous) {
                SectionType::KnowledgeBase, SectionType::Documentation => $section->knowledgeBaseSettings()->delete(),
                SectionType::Forum => $section->forumSettings()->delete(),
                SectionType::SupportTickets => $section->ticketSettings()->delete(),
                SectionType::Channel => $section->channelSettings()->delete(),
                SectionType::DirectMessages => $section->directMessageSettings()->delete(),
                default => null,
            };
        } elseif ($settings === null) {
            return;
        }

        if ($section->type->usesArticles()) {
            $section->knowledgeBaseSettings()->updateOrCreate([], ['author_roles' => $settings['author_roles'] ?? []]);
        } elseif ($section->type === SectionType::Forum) {
            $section->forumSettings()->updateOrCreate([], ['allow_user_topics' => $settings['allow_user_topics'] ?? false]);
        } elseif ($section->type === SectionType::SupportTickets) {
            /** @var TicketSettings $saved */
            $saved = $section->ticketSettings()->updateOrCreate([], $settings);
            if ($previous === SectionType::SupportTickets) {
                TicketAssignments::returnUnavailable($section->id);
            }
            if ($saved->wasChanged('inactivity_days')) {
                // If the warning window moved into the future, warn again at the new deadline.
                $warned = $section->tickets()->whereNull('closed_at')->whereNotNull('warned_at')
                    ->where('last_activity_at', '>', now()->subDays($saved->inactivity_days - 1));
                $warned->update(['warned_at' => null]);
            }
        } elseif ($section->type === SectionType::Channel) {
            $section->channelSettings()->updateOrCreate([], $settings ?? []);
        } elseif ($section->type === SectionType::DirectMessages) {
            $section->directMessageSettings()->updateOrCreate([], $settings ?? []);
        }
    }

    private function homeSettings(Request $request): array
    {
        $settings = $request->validate([
            'heading' => ['nullable', 'string', 'max:120'],
            'shortcuts' => ['array', 'list', 'max:3'],
            'shortcuts.*' => ['nullable', 'string', 'distinct', 'regex:/^(?:(?:section|faq):[1-9]\d{0,18}|article:[0-9a-f]{64})$/D'],
        ], [
            'shortcuts.*.distinct' => 'Choose a different shortcut for each position.',
            'shortcuts.*.regex' => 'Choose an available section, article or published FAQ.',
        ]);

        if (isset($settings['shortcuts'])) {
            $keys = array_values(array_filter($settings['shortcuts']));
            $home = new SupportHome(EnsureCanViewSection::visibleSections());
            $options = $home->shortcutOptions($keys);
            foreach ($settings['shortcuts'] as $index => $key) {
                if ($key && ! isset($options[$key])) {
                    throw ValidationException::withMessages(["shortcuts.$index" => 'Choose an available section, article or published FAQ.']);
                }
            }
            $settings['shortcuts'] = $keys;
        }

        return $settings;
    }

    /** @return array{array, ?array} Section attributes and type-specific settings. */
    private function details(Request $request, ?Section $section = null): array
    {
        $rules = [
            ...FontAwesome::rules(),
            'name' => ['required', 'string', 'max:100'],
            'show_in_navigation' => ['sometimes', 'boolean'],
            'show_on_desktop' => ['sometimes', 'boolean'],
            'navigation' => ['sometimes', 'required', Rule::enum(SectionNavigation::class)],
            'prefix' => ['bail', 'nullable', 'string', 'max:255', 'regex:~^/?(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/?)?$~D'],
            'visibility' => ['sometimes', 'required', Rule::enum(SectionVisibility::class)],
            'roles' => ['array', 'list'],
            'roles.*' => ['string', 'distinct'],
            'slug' => ['bail', $section ? 'required' : 'nullable', 'string', 'max:255', 'alpha_dash:ascii'],
            'type' => [$section ? 'sometimes' : 'required', 'string', Rule::enum(SectionType::class)],
        ];

        if ($section) {
            $rules['slug'][] = Rule::unique(Section::class)->ignore($section);
            if ($section->type === SectionType::SupportHome) {
                $rules['type'] = ['sometimes', Rule::in([SectionType::SupportHome->value])];
                $rules['position'] = ['integer', 'in:0'];
            } else {
                $rules['type'][] = Rule::notIn([SectionType::SupportHome->value]);
                $rules['position'] = ['integer', Section::hasHome() ? 'min:1' : 'min:0', 'max:2147483647'];
            }
        }

        $type = $request->input('type', $section?->type->value);
        if ($type === SectionType::Channel->value && is_string($request->input('name'))) {
            $request->merge(['name' => ltrim($request->input('name'), '# ')]);
        }
        $sectionType = is_string($type) ? SectionType::tryFrom($type) : null;
        if ($sectionType?->supportsHostLayout()) {
            $rules['layout'] = ['bail', 'nullable', 'string', Rule::in(array_keys(HostLayouts::options()))];
        }
        $usesArticles = $sectionType?->usesArticles();
        if ($usesArticles) {
            $rules['knowledge_base'] = [Rule::array(['author_roles'])];
            $rules['knowledge_base.author_roles'] = ['array', 'list'];
            $rules['knowledge_base.author_roles.*'] = ['string', 'distinct'];
        } elseif ($type === SectionType::Forum->value) {
            $rules['forum'] = [Rule::array(['allow_user_topics'])];
            $rules['forum.allow_user_topics'] = ['boolean'];
        } elseif ($type === SectionType::DirectMessages->value) {
            $rules['visibility'][] = Rule::notIn([SectionVisibility::Public->value]);
            $rules['direct_messages'] = [Rule::array(['recent_days', 'allow_reactions', 'allow_replies'])];
            $rules['direct_messages.recent_days'] = ['sometimes', 'required', 'integer', 'between:1,3650'];
            $rules['direct_messages.allow_reactions'] = ['boolean'];
            $rules['direct_messages.allow_replies'] = ['boolean'];
        } elseif ($type === SectionType::SupportTickets->value) {
            $fields = ['posting_roles', 'agent_roles', 'inactivity_days', 'hidden'];
            if (TicketEmail::available()) {
                array_push($fields, 'email_enabled', 'sla_message');
                $rules['tickets.email_enabled'] = ['boolean'];
                $rules['tickets.sla_message'] = [
                    Rule::excludeIf(! $request->boolean('tickets.email_enabled')),
                    ...TicketMessage::bodyRules('Include some text in the acknowledgement message.'),
                ];
            }
            $rules['tickets'] = [Rule::array($fields)];
            $rules['tickets.posting_roles'] = ['required', 'array', 'list'];
            $rules['tickets.posting_roles.*'] = ['string', 'distinct'];
            $rules['tickets.agent_roles'] = ['required', 'array', 'list'];
            $rules['tickets.agent_roles.*'] = ['string', 'distinct'];
            $rules['tickets.inactivity_days'] = ['required', 'integer', 'between:2,3650'];
            $rules['tickets.hidden'] = ['boolean'];
        } elseif ($type === SectionType::Channel->value && $request->has('channel')) {
            $rules['channel'] = [Rule::array(['posting', 'posting_roles', 'publishing_key', 'allow_system', 'allow_reactions', 'allow_replies'])];
            $rules['channel.posting'] = ['required', Rule::in(array_keys(ChannelSettings::POSTING))];
            $rules['channel.posting_roles'] = ['exclude_unless:channel.posting,roles', 'required', 'array', 'list'];
            $rules['channel.posting_roles.*'] = ['string', 'distinct'];
            $rules['channel.allow_system'] = ['boolean'];
            if ($request->boolean('channel.allow_system')) {
                $rules['channel.publishing_key'] = [
                    ...ChannelSettings::PUBLISHING_KEY_RULES,
                    Rule::unique(ChannelSettings::class, 'publishing_key')->ignore($section?->id, 'section_id'),
                ];
            }
            $rules['channel.allow_reactions'] = ['boolean'];
            $rules['channel.allow_replies'] = ['boolean'];
        }

        $input = $request->validate($rules, [
            'name.required' => 'Enter a section name.',
            'type.required' => 'Choose a section type.',
            'type.enum' => 'Choose a section type from the list.',
            'visibility.enum' => 'Choose who can view this section.',
            'visibility.not_in' => 'Direct messages require sign-in. Choose Registered users, Private or Hidden.',
            'direct_messages.recent_days.*' => 'Enter a whole number of days between 1 and 3650.',
            'position.min' => 'Set the display position to :min or higher.',
            'tickets.posting_roles.required' => 'Choose at least one posting role.',
            'tickets.agent_roles.required' => 'Choose at least one agent role.',
            'tickets.inactivity_days.required' => 'Enter the number of days before tickets close.',
            'tickets.inactivity_days.between' => 'Choose between 2 and 3650 days.',
            'tickets.inactivity_days.integer' => 'Enter a whole number of days.',
            'tickets.sla_message.required' => 'Enter the response time or service level for the acknowledgement email.',
            'tickets.sla_message.max' => 'Keep the acknowledgement message to :max characters or fewer.',
            'channel.publishing_key.regex' => 'Use lowercase letters separated by single hyphens for the publishing key.',
            'channel.publishing_key.unique' => 'This publishing key is already in use.',
            'channel.publishing_key.required' => 'Enter a publishing key.',
            'channel.posting_roles.required' => 'Choose at least one posting role.',
            'channel.posting.in' => 'Choose who can post in this channel.',
            'slug.alpha_dash' => 'Use letters, numbers, hyphens or underscores for the slug.',
            'prefix.regex' => 'Use letters, numbers, hyphens or underscores, with a single slash between path segments.',
            'navigation.enum' => 'Choose Full, Collapsed or Hidden.',
            'layout.in' => 'Choose an available page layout.',
        ]);

        if (! $sectionType->supportsHostLayout()) {
            $input['layout'] = null;
        }

        // Laravel converts an explicitly cleared input to null. Omission keeps the current prefix.
        if (array_key_exists('prefix', $input)) {
            $input['prefix'] ??= '';
        }

        if ($sectionType === SectionType::DirectMessages && ! isset($input['visibility']) && $section?->visibility === SectionVisibility::Public) {
            $input['visibility'] = SectionVisibility::Hidden->value;
        }
        if (isset($input['tickets'])) {
            if (array_intersect($input['tickets']['posting_roles'], $input['tickets']['agent_roles'])) {
                throw ValidationException::withMessages(['tickets.agent_roles' => 'Choose different roles for posters and agents.']);
            }
            // Ticket roles are the complete audience. Never inherit a public or shared audience.
            $input['visibility'] = $request->boolean('tickets.hidden') ? SectionVisibility::Hidden->value : SectionVisibility::Private->value;
            $input['roles'] = [];
            unset($input['tickets']['hidden']);
        } elseif (! $section) {
            $input['visibility'] ??= SectionVisibility::Hidden->value;
        }
        if (! isset($input['visibility'])) {
            unset($input['roles']);
        } elseif ($input['visibility'] === SectionVisibility::Private->value) {
            $input['roles'] ??= [];
        } else {
            $input['roles'] = [];
        }

        $authors = $input['knowledge_base']['author_roles'] ?? [];
        if (isset($input['channel'])) {
            $input['channel']['posting_roles'] = $input['channel']['posting'] === 'roles' ? $input['channel']['posting_roles'] : [];
            // Disabling publication reserves the existing key, even across renames.
            if (! $request->boolean('channel.allow_system')) {
                unset($input['channel']['publishing_key']);
            }
        }
        $roleGroups = array_filter([
            'roles' => $input['roles'] ?? [],
            'knowledge_base.author_roles' => $authors,
            'channel.posting_roles' => $input['channel']['posting_roles'] ?? [],
            'tickets.posting_roles' => $input['tickets']['posting_roles'] ?? [],
            'tickets.agent_roles' => $input['tickets']['agent_roles'] ?? [],
        ]);
        if ($roleGroups) {
            $available = AnsletRoles::all(countUsers: false)->map->key()->all();
            foreach ($roleGroups as $field => $keys) {
                if (array_diff($keys, $available)) {
                    throw ValidationException::withMessages([$field => 'Choose roles available to this application.']);
                }
            }
        }

        $settings = $usesArticles
            ? ['author_roles' => $authors] : ($input['forum'] ?? $input['channel'] ?? $input['tickets'] ?? $input['direct_messages'] ?? null);
        unset($input['knowledge_base'], $input['forum'], $input['channel'], $input['tickets'], $input['direct_messages']);

        return [$input, $settings];
    }
}
