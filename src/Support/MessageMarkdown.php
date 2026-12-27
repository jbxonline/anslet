<?php

namespace Anslet\Support;

use Illuminate\Support\HtmlString;
use League\CommonMark\Exception\CommonMarkException;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\Mention\Mention;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

final readonly class MessageMarkdown
{
    private GithubFlavoredMarkdownConverter $converter;

    public function __construct(bool $mentions = false)
    {
        $this->converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            'max_delimiters_per_line' => 1000,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        if ($mentions) {
            $parser = new MentionText;
            $this->converter->getEnvironment()->addInlineParser($parser)->addRenderer(Mention::class, $parser);
        }

        // Show image descriptions without sending readers' browsers to third-party servers.
        $this->converter->getEnvironment()->addRenderer(Image::class, new class implements NodeRendererInterface
        {
            public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
            {
                return $childRenderer->renderNodes($node->children());
            }
        }, 10);
    }

    /** @throws CommonMarkException */
    public function render(string $message): HtmlString
    {
        return new HtmlString((string) $this->converter->convert($message));
    }

    /** @throws CommonMarkException */
    public function plainText(string $message): string
    {
        return trim(html_entity_decode(strip_tags($this->render($message)->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return list<string>
     *
     * @throws CommonMarkException
     */
    public function handles(string $message): array
    {
        $handles = [];
        foreach ($this->converter->convert($message)->getDocument()->iterator() as $node) {
            if ($node instanceof Mention) {
                $handles[] = $node->getIdentifier();
            }
        }

        return $handles;
    }
}
