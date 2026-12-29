@use('Anslet\Http\Middleware\EnsureAdmin')
<x-anslet::reader :section="$section" :title="$section->name">
    <div class="title section-title">
        <h1>@include('anslet::icon', ['source' => $section]) {{ $section->name }}</h1>
        @if (EnsureAdmin::allowed(auth()->user()))
            <a href="{{ route('anslet.faqs.index', $section) }}">Manage FAQs</a>
        @endif
    </div>
    <section class="panel faq-list" aria-label="Frequently asked questions">
        @forelse ($faqs as $faq)
            @include('anslet::faqs.question')
        @empty
            <div class="empty"><h2>No questions yet</h2></div>
        @endforelse
    </section>
</x-anslet::reader>
