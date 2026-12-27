@foreach ($section->publishedFaqs()->orderBy('id')->get() as $faq)
    <details>
        <summary>{{ $faq->question }}</summary>
        <div>{{ $faq->formattedAnswer() }}</div>
    </details>
@endforeach
