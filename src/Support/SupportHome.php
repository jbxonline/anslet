<?php

namespace Anslet\Support;

use Anslet\Enums\SectionType;
use Anslet\Models\Faq;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class SupportHome
{
    /** @var Collection<int, Section> */
    private Collection $sources;

    private array $libraries;

    private array $faqSections;

    /** @param Collection<int, Section> $visible */
    public function __construct(Collection $visible)
    {
        $this->sources = $visible->toBase()->reject(fn (Section $section) => $section->type === SectionType::SupportHome)->keyBy('id');
        $this->libraries = $this->sources->where('type', SectionType::KnowledgeBase)->keys()->all();
        $this->faqSections = $this->sources->where('type', SectionType::Faq)->keys()->all();
    }

    public function content(array $references, string $query): array
    {
        $hasArticles = $this->libraries && $this->articles()->exists();
        $hasFaqs = $this->faqSections && $this->faqs()->exists();
        $data = [
            'sources' => $this->sources,
            'query' => $query,
            'searchable' => $hasArticles || $hasFaqs,
        ];

        if ($query !== '') {
            return $data + [
                'articles' => $hasArticles ? KnowledgeBaseArticle::search($query)
                    ->whereIn('section_id', $this->libraries)
                    ->query(fn ($articles) => $this->scopeArticles($articles))
                    ->simplePaginate(10, 'articles')->appends('query', $query) : collect(),
                'faqs' => $hasFaqs ? $this->faqs()->whereLike('question', '%'.$query.'%')->orderBy('id')
                    ->simplePaginate(10, ['*'], 'questions')->appends('query', $query) : collect(),
            ];
        }

        $options = $this->shortcutOptions($references);
        $shortcuts = collect($references)->map(fn ($key) => $options[$key] ?? null)->filter();

        return $data + [
            'shortcuts' => $shortcuts,
            'articles' => $hasArticles ? $this->latest(self::ids($references, 'article')) : collect(),
            'faqs' => $hasFaqs ? $this->questions(self::ids($references, 'faq')) : collect(),
        ];
    }

    /** Only the settings page needs the complete list of available targets. */
    public function shortcutOptions(?array $references = null): array
    {
        if ($references === []) {
            return [];
        }

        $options = [];
        foreach ($this->sources as $section) {
            $key = 'section:'.$section->id;
            if ($references === null || in_array($key, $references, true)) {
                $options[$key] = ['section' => $section, 'label' => $section->name, 'url' => route('anslet.sections.show', $section)];
            }
        }

        $articles = $this->articles()->whereNotNull('slug');
        $faqs = $this->faqs();
        if ($references !== null) {
            $articles->whereKey(self::ids($references, 'article'));
            $faqs->whereKey(self::ids($references, 'faq'));
        }

        /** @var KnowledgeBaseArticle $article */
        foreach ($articles->orderBy('title')->get(['id', 'section_id', 'title', 'slug', 'path']) as $article) {
            $section = $this->sources[$article->section_id];
            $options['article:'.$article->id] = [
                'section' => $section,
                'label' => $article->title,
                'url' => $article->url(route('anslet.sections.show', $section)),
            ];
        }

        /** @var Faq $faq */
        foreach ($faqs->orderBy('question')->get(['id', 'section_id', 'question']) as $faq) {
            $section = $this->sources[$faq->getAttribute('section_id')];
            $options['faq:'.$faq->id] = [
                'section' => $section,
                'label' => $faq->question,
                'url' => route('anslet.sections.show', [$section, 'faq' => $faq->id]).'#faq-'.$faq->id,
            ];
        }

        return $options;
    }

    private static function ids(array $references, string $type): array
    {
        return collect($references)->filter(fn ($key) => str_starts_with($key, $type.':'))
            ->map(fn ($key) => Str::after($key, ':'))->values()->all();
    }

    private function articles(): Builder
    {
        return $this->scopeArticles(KnowledgeBaseArticle::query());
    }

    private function scopeArticles(Builder $articles): Builder
    {
        return $articles->whereIn('section_id', $this->libraries)->where('published', true)
            ->where(fn ($dates) => $dates->whereNull('publish_date')->orWhere('publish_date', '<=', today()->toDateString()));
    }

    private function faqs(): Builder
    {
        return Faq::query()->whereIn('section_id', $this->faqSections)->where('is_published', true);
    }

    private function latest(array $featured): Collection
    {
        $guides = $this->articles()->whereNotNull('slug')->whereNotIn('id', $featured);
        if ((clone $guides)->whereNotNull('publish_date')->exists()) {
            $guides->whereNotNull('publish_date')->orderByDesc('publish_date');
        }

        return $guides->orderBy('title')->orderBy('id')->limit(5)
            ->get(['id', 'section_id', 'slug', 'path', 'title', 'publish_date']);
    }

    private function questions(array $featured): Collection
    {
        // Take one answer per section before showing a second from any section.
        $available = fn ($faqs) => $faqs->whereNotIn('id', $featured);
        $sections = Section::query()->whereKey($this->faqSections)->whereHas('publishedFaqs', $available)
            ->orderBy('position')->orderBy('id')->limit(5)
            ->with(['publishedFaqs' => fn ($faqs) => $available($faqs)->orderBy('id')->limit(5)])->get();

        $questions = collect();
        for ($round = 0; $round < 5; $round++) {
            foreach ($sections as $section) {
                if (isset($section->publishedFaqs[$round])) {
                    $questions->push($section->publishedFaqs[$round]);
                    if ($questions->count() === 5) {
                        return $questions;
                    }
                }
            }
        }

        return $questions;
    }
}
