<div class="faq-row">
    <details id="faq-{{ $faq->id }}" @if (request()->query('faq') === (string) $faq->id) open @endif>
        <summary>{{ $faq->question }}</summary>
        <div class="answer markdown">{{ $faq->formattedAnswer() }}</div>
    </details>
    @isset($source)
        <a class="home-source" href="{{ route('anslet.sections.show', [$source, 'faq' => $faq->id]) }}#faq-{{ $faq->id }}">{{ $source->name }}</a>
    @endisset
</div>
