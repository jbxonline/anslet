<?php

namespace Anslet\TicketEmail;

use Anslet\Models\TicketMessage;
use DOMDocument;
use DOMXPath;
use League\CommonMark\Exception\CommonMarkException;

final class ReplyText
{
    /**
     * Prefer the plain part. Never insert the sender's HTML into the conversation.
     *
     * @throws CommonMarkException
     */
    public static function extract(?string $text, ?string $html): ?string
    {
        if (blank($text) && filled($html)) {
            $text = self::fromHtml($html);
        }

        $reply = [];
        foreach (preg_split('/\R/u', $text ?? '') as $line) {
            $line = rtrim($line);
            if (str_contains(strtolower($line), strtolower(TicketEmail::MARKER))
                || preg_match('/^\s*(?:>|On .+ wrote:\s*$|-+\s*Original Message\s*-+|From:\s+.+@|--$)/i', $line)) {
                break;
            }
            $reply[] = $line;
        }
        $body = trim(implode("\n", $reply));
        if (mb_strlen($body) > TicketMessage::MAX_LENGTH || ! TicketMessage::hasContent($body)) {
            return null;
        }

        return $body;
    }

    private static function fromHtml(string $html): string
    {
        $doc = new DOMDocument;
        $doc->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">'.$html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('//script|//style|//head|//blockquote|//template|//*[contains(@class,"gmail_quote")]') as $element) {
            $element->parentNode?->removeChild($element);
        }
        foreach ($xpath->query('//br|//div|//p|//li|//tr|//hr') as $element) {
            $element->parentNode->insertBefore($doc->createTextNode("\n"), $element);
            if ($element->nodeName !== 'br') {
                $element->parentNode->insertBefore($doc->createTextNode("\n"), $element->nextSibling);
            }
        }

        return $doc->textContent;
    }
}
