<?php

namespace App\Models;

use DOMDocument;
use DOMNode;

final class MenuEditor
{
    public const MAX_LENGTH = 50000;

    private const TAGS = ['p', 'div', 'br', 'h2', 'h3', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote'];

    /** Rebuild the document from allowed tags and escaped text, without any HTML attributes. */
    public static function clean(?string $input): ?string
    {
        if ($input === null || trim($input) === '') {
            return null;
        }
        $dom = new DOMDocument;
        $dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$input.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $dom->getElementsByTagName('body')->item(0);
        $html = $body ? self::children($body) : '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/[^\s\p{Z}\p{Cf}]/u', $text) ? $html : null;
    }

    private static function children(DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $html .= htmlspecialchars($node->nodeValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                continue;
            }
            $tag = $node->nodeName;
            if ($node->nodeType !== XML_ELEMENT_NODE || in_array($tag, ['script', 'style', 'svg', 'math', 'iframe', 'object', 'template'], true)) {
                continue;
            }
            if ($tag === 'br') {
                $html .= '<br>';

                continue;
            }
            $inner = self::children($node);
            $html .= in_array($tag, self::TAGS, true) ? '<'.$tag.'>'.$inner.'</'.$tag.'>' : $inner;
        }

        return $html;
    }
}
