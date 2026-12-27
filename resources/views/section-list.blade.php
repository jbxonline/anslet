@use('Anslet\Enums\SectionType')

<section class="panel" aria-labelledby="sections">
    <div class="panel-head">
        <h2 id="sections">Sections</h2>
        <span class="count">{{ $sections->count() }}</span>
    </div>
    @if (session()->has('anslet.created'))
        <p class="notice" role="status">Added <strong>{{ session('anslet.created') }}</strong>.</p>
    @endif
    @if ($sections->isEmpty())
        <div class="empty">
            @include('anslet::empty')
            <h3>No sections yet</h3>
            <p>Give your first section a name and choose the type of support you want to offer.</p>
        </div>
    @else
        <table>
            <thead>
                <tr><th scope="col">Name</th><th scope="col">Type</th></tr>
            </thead>
            <tbody>
            @foreach ($sections as $section)
                <tr>
                    <td>
                        <div class="section-name">
                            @include('anslet::icon', ['type' => $section->type])
                            @if ($section->type === SectionType::Faq)
                                <a href="{{ route('anslet.faqs.index', $section) }}">{{ $section->name }}</a>
                            @elseif ($section->type === SectionType::KnowledgeBase && $section->is_active)
                                <a href="{{ route('anslet.knowledge-base.index', $section) }}">{{ $section->name }}</a>
                            @else
                                <span>{{ $section->name }}</span>
                            @endif
                        </div>
                    </td>
                    <td>{{ $section->type->label() }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
