@use('Anslet\Http\Middleware\EnsureCanViewSection')
@if (EnsureCanViewSection::allowed($section))
    @foreach ($section->publishedFaqs()->orderBy('id')->get() as $faq)
        <details>
            <summary>{{ $faq->question }}</summary>
            <div>{{ $faq->formattedAnswer() }}</div>
        </details>
    @endforeach
@endif
