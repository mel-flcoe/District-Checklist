<?php

namespace App\Support;

/**
 * Strips Word / Copilot / Office paste cruft while keeping bold, headings, lists, and links.
 */
class HtmlPasteCleaner
{
    public function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $html = $this->stripConditionalComments($html);
        $html = $this->stripXmlNamespaceTags($html);
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<?xml encoding="UTF-8"><div id="dc-paste-root">'.$html.'</div>';
        $document->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('dc-paste-root');
        if (! $root) {
            return trim($html);
        }

        $this->cleanNode($root);

        $cleaned = '';
        foreach ($root->childNodes as $child) {
            $cleaned .= $document->saveHTML($child);
        }

        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/>\s+</u', '><', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }

    private function stripConditionalComments(string $html): string
    {
        $html = preg_replace('/<!--\[if[\s\S]*?<!\[endif\]-->/i', '', $html) ?? $html;
        $html = preg_replace('/<!\[if[\s\S]*?<!\[endif\]>/i', '', $html) ?? $html;

        return $html;
    }

    private function stripXmlNamespaceTags(string $html): string
    {
        $html = preg_replace('/<\/?(?:o|w|v|m):[^>]*>/i', '', $html) ?? $html;
        $html = preg_replace('/<\/?xml[^>]*>/i', '', $html) ?? $html;

        return $html;
    }

    private function cleanNode(\DOMNode $node): void
    {
        if ($node instanceof \DOMElement) {
            $tag = strtolower($node->tagName);

            if (in_array($tag, ['script', 'style', 'meta', 'link', 'xml', 'title'], true)) {
                $node->parentNode?->removeChild($node);

                return;
            }

            $this->cleanAttributes($node);

            if ($this->isEmptySpan($node)) {
                $this->unwrap($node);

                return;
            }
        }

        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            $this->cleanNode($child);
        }
    }

    private function cleanAttributes(\DOMElement $element): void
    {
        $allowed = match (strtolower($element->tagName)) {
            'a' => ['href', 'title', 'target', 'rel'],
            'img' => ['src', 'alt', 'title', 'width', 'height', 'class'],
            'td', 'th' => ['colspan', 'rowspan'],
            default => ['class'],
        };

        $remove = [];
        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->name);
            if (
                str_starts_with($name, 'on')
                || str_starts_with($name, 'data-')
                || in_array($name, ['style', 'lang', 'dir', 'id', 'align'], true)
                || str_starts_with($name, 'mso-')
                || ! in_array($name, $allowed, true)
            ) {
                $remove[] = $attribute->name;
            }
        }

        foreach ($remove as $name) {
            $element->removeAttribute($name);
        }

        if ($element->hasAttribute('class')) {
            $classes = preg_split('/\s+/', (string) $element->getAttribute('class')) ?: [];
            $kept = array_values(array_filter($classes, function (string $class): bool {
                $lower = strtolower($class);

                return str_starts_with($lower, 'dc-')
                    || in_array($lower, ['dc-img-left', 'dc-img-center', 'dc-img-right'], true);
            }));

            if ($kept === []) {
                $element->removeAttribute('class');
            } else {
                $element->setAttribute('class', implode(' ', $kept));
            }
        }

        if (strtolower($element->tagName) === 'a' && $element->hasAttribute('href')) {
            $href = trim((string) $element->getAttribute('href'));
            if ($href === '' || preg_match('/^(javascript|vbscript|data):/i', $href)) {
                $element->removeAttribute('href');
            }
        }
    }

    private function isEmptySpan(\DOMElement $element): bool
    {
        if (strtolower($element->tagName) !== 'span') {
            return false;
        }

        return ! $element->hasAttributes();
    }

    private function unwrap(\DOMElement $element): void
    {
        $parent = $element->parentNode;
        if (! $parent) {
            return;
        }

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
