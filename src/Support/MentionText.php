<?php

namespace Anslet\Support;

use League\CommonMark\Extension\Mention\Mention;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

final class MentionText implements InlineParserInterface, NodeRendererInterface
{
    public const string HANDLE = '[\pL\pN_]+(?:[.-][\pL\pN_]+)*';

    private const string PATTERN = '(?<![\pL\pN_@\x2F\\\\])@('.self::HANDLE.')(?![\pL\pN_@])';

    // Let CommonMark consume code, escapes and link destinations before looking for mentions.
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex(self::PATTERN);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $inlineContext->getContainer()->appendChild(new Mention('user', '@', $inlineContext->getSubMatches()[0]));
        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());

        return true;
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        return '<span class="mention">'.$childRenderer->renderNodes($node->children()).'</span>';
    }
}
