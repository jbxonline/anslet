@use('Anslet\Enums\SectionType')
@php($canReorder = $sections->count() > ($home ? 2 : 1))

<section class="panel section-list" aria-labelledby="sections">
    <div class="panel-head">
        <h2 id="sections">Sections</h2>
        <span class="count">{{ $sections->count() }}</span>
        @if ($canReorder)
            <span class="order-status" role="status"></span>
        @endif
    </div>
    @if (session()->has('anslet.created'))
        <p class="notice" role="status">Added <strong>{{ session('anslet.created') }}</strong>.</p>
    @elseif (session()->has('anslet.updated'))
        <p class="notice" role="status">Updated <strong>{{ session('anslet.updated') }}</strong>.</p>
    @endif
    @if ($sections->isEmpty())
        <div class="empty">
            @include('anslet::empty')
            <h3>No sections yet</h3>
            <p>Give your first section a name and choose the type of support you want to offer.</p>
        </div>
    @else
        <table class="sections">
            <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col" class="section-type">Type</th>
                    <th scope="col" class="section-actions" aria-label="Settings"></th>
                </tr>
            </thead>
            <tbody>
            @foreach ($sections as $section)
                @php($sectionPath = route('anslet.sections.show', $section, false))
                <tr data-section-id="{{ $section->id }}">
                    <td>
                        <div class="section-name">
                            @if ($canReorder)
                                @if ($section->type === SectionType::SupportHome)
                                    <span class="section-pin" title="Support Home always appears first" hidden>
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M6 3h12M8 3v7l-3 4v1h14v-1l-3-4V3M12 15v6"/>
                                        </svg>
                                    </span>
                                @else
                                    <button type="button" class="section-handle" aria-label="Move {{ $section->name }}"
                                            title="Drag to reorder or use the up and down arrow keys" aria-keyshortcuts="ArrowUp ArrowDown" hidden>
                                        <svg width="18" height="20" viewBox="0 0 18 20" fill="currentColor" aria-hidden="true">
                                            <circle cx="6" cy="4" r="1.6"/><circle cx="12" cy="4" r="1.6"/>
                                            <circle cx="6" cy="10" r="1.6"/><circle cx="12" cy="10" r="1.6"/>
                                            <circle cx="6" cy="16" r="1.6"/><circle cx="12" cy="16" r="1.6"/>
                                        </svg>
                                    </button>
                                @endif
                            @endif
                            @include('anslet::icon', ['type' => $section->type])
                            <div>
                                @if ($section->is_active || $section->type === SectionType::Faq)
                                    <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
                                @else
                                    <span>{{ $section->name }}</span>
                                @endif
                                @if (! $section->is_active)
                                    <span class="status">Inactive</span>
                                @endif
                                <p class="section-slug" title="{{ $sectionPath }}">{{ $sectionPath }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="section-type">{{ $section->type->label() }}</td>
                    <td class="section-actions">
                        <a href="{{ route('anslet.sections.edit', $section) }}" class="section-settings"
                           aria-label="Configure {{ $section->name }}" title="Section settings">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.7" stroke-linejoin="round" aria-hidden="true">
                                <path d="M10.4 2h3.2l.6 2.4 1.6.6L18 3.8 20.2 6 19 8.2l.6 1.6 2.4.6v3.2l-2.4.6-.6 1.6 1.2 2.2-2.2 2.2-2.2-1.2-1.6.6-.6 2.4h-3.2l-.6-2.4-1.6-.6L6 20.2 3.8 18 5 15.8l-.6-1.6-2.4-.6v-3.2l2.4-.6L5 8.2 3.8 6 6 3.8 8.2 5l1.6-.6Z"/>
                                <circle cx="12" cy="12" r="3.5"/>
                            </svg>
                        </a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($canReorder)
            @include('anslet::sections.reorder')
        @endif
    @endif
</section>
