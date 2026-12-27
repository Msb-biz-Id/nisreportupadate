<?php

namespace App\Support;

/**
 * Saring HTML dari editor surat: hanya tag pemformatan dasar, tanpa atribut selain perataan teks.
 */
class HtmlSanitizer
{
    private const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'ol', 'ul', 'li', 'h2', 'h3', 'h4', 'blockquote', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];

    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'link', 'meta', 'title', 'head', 'form'];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('root');
        if (! $root) {
            return '';
        }
        self::walk($root, $doc);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(\DOMNode $node, \DOMDocument $doc): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMText && ! $child instanceof \DOMCdataSection) {
                continue;
            }
            if (! $child instanceof \DOMElement || in_array(strtolower($child->tagName), self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }

            self::walk($child, $doc);
            $tag = strtolower($child->tagName);

            // Baris baru dari contentEditable memakai <div>.
            if ($tag === 'div') {
                $paragraph = $doc->createElement('p');
                while ($child->firstChild) {
                    $paragraph->appendChild($child->firstChild);
                }
                if ($align = self::align($child)) {
                    $paragraph->setAttribute('style', $align);
                }
                $node->replaceChild($paragraph, $child);
                continue;
            }
            if (! in_array($tag, self::TAGS, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $style = self::align($child);
            $type = $tag === 'ol' && preg_match('/^[1aAiI]$/', $child->getAttribute('type')) ? $child->getAttribute('type') : null;
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->name);
            }
            if ($style) {
                $child->setAttribute('style', $style);
            }
            if ($type) {
                $child->setAttribute('type', $type);
            }
        }
    }

    private static function align(\DOMElement $element): ?string
    {
        $value = $element->getAttribute('align');
        if (preg_match('/text-align\s*:\s*(left|right|center|justify)/i', $element->getAttribute('style'), $m)) {
            $value = $m[1];
        }

        return in_array(strtolower($value), ['left', 'right', 'center', 'justify'], true) ? 'text-align: ' . strtolower($value) : null;
    }
}
