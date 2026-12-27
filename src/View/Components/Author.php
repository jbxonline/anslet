<?php

namespace Anslet\View\Components;

use Anslet\Support\AuthorLookup;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Author extends Component
{
    private ?array $byline;

    public function __construct(AuthorLookup $lookup, string|int|null $author = null)
    {
        $this->byline = $lookup->resolve($author);
    }

    public function shouldRender(): bool
    {
        return $this->byline !== null;
    }

    public function render(): View
    {
        return view('anslet::components.author', $this->byline ?? []);
    }
}
