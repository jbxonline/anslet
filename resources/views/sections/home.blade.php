@use('Anslet\Http\Middleware\EnsureAdmin')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @php($url = route('anslet.sections.show', $section))
    <div class="support-home">
        <div class="panel home-welcome">
            <h1>{{ $heading }}</h1>
            @if ($searchable)
                <div class="home-search">
                    <form role="search" data-control action="{{ $url }}">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                        </svg>
                        <input type="search" name="query" maxlength="200" value="{{ $query }}"
                               placeholder="Search support" aria-label="Search articles and FAQs"
                               @error('query') aria-invalid="true" aria-describedby="query-error" @enderror>
                        <button type="submit">Search</button>
                    </form>
                    <x-anslet::form-error name="query" />
                </div>
            @endif
        </div>

        @if ($query !== '')
            <div class="home-results">
                <h2>Results for “{{ $query }}”</h2>
                <a href="{{ $url }}">Clear search</a>
            </div>
            @if ($articles->isEmpty() && $faqs->isEmpty())
                <div class="panel empty">
                    <h2>No matching results</h2>
                    <p>Try another search or <a href="{{ $url }}">browse support</a>.</p>
                </div>
            @endif
        @elseif ($sources->isEmpty())
            <div class="panel empty">
                @include('anslet::empty')
                @if (EnsureAdmin::allowed(auth()->user()))
                    <h2>Set up your support home</h2>
                    <p><a href="{{ route('anslet.dashboard') }}">Add a section or change access</a> to give readers somewhere to start.</p>
                @else
                    <h2>No sections available</h2>
                @endif
            </div>
        @else
            @if ($shortcuts->isNotEmpty())
                <nav aria-label="Start here" class="home-links">
                    <h2>Start here</h2>
                    @foreach ($shortcuts as $shortcut)
                        <a href="{{ $shortcut['url'] }}">{{ $shortcut['label'] }} <span aria-hidden="true">→</span></a>
                    @endforeach
                </nav>
            @endif
            <section aria-labelledby="browse-support">
                <h2 id="browse-support">Browse support</h2>
                <div class="home-grid">
                    @foreach ($sources as $item)
                        <a class="panel" href="{{ route('anslet.sections.show', $item) }}">
                            @include('anslet::icon', ['type' => $item->type])
                            <span>{{ $item->name }}</span>
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <path d="m6 3 5 5-5 5"/>
                            </svg>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="home-lists">
            @if ($articles->isNotEmpty())
                <section aria-labelledby="home-articles">
                    <h2 id="home-articles">{{ $query !== '' ? 'Articles' : ($articles->first()->publish_date ? 'Latest articles' : 'Explore guides') }}</h2>
                    <div class="panel">
                        @foreach ($articles as $article)
                            @php($library = $sources[$article->section_id])
                            <a class="home-article" href="{{ $article->url(route('anslet.sections.show', $library)) }}">
                                <span>{{ $article->title }}</span>
                                <span class="home-source">
                                    {{ $library->name }}
                                    @if ($article->publish_date)
                                        · <time datetime="{{ $article->publish_date->toDateString() }}">{{ $article->publish_date->format('M j, Y') }}</time>
                                    @endif
                                </span>
                            </a>
                        @endforeach
                        @if ($query !== '')
                            @include('anslet::sections.home-pages', ['results' => $articles, 'label' => 'Article results'])
                        @endif
                    </div>
                </section>
            @endif
            @if ($faqs->isNotEmpty())
                <section aria-labelledby="home-questions">
                    <h2 id="home-questions">{{ $query !== '' ? 'FAQs' : 'Frequently asked questions' }}</h2>
                    <div class="panel">
                        @foreach ($faqs as $faq)
                            @include('anslet::faqs.question', ['source' => $sources[$faq->section_id]])
                        @endforeach
                        @if ($query !== '')
                            @include('anslet::sections.home-pages', ['results' => $faqs, 'label' => 'FAQ results'])
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>
@endsection
