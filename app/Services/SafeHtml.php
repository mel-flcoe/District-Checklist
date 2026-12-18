<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitizes admin-edited HTML for digest email intros, task descriptions, and articles.
 */
class SafeHtml
{
    private HtmlSanitizer $sanitizer;

    private HtmlSanitizer $articleSanitizer;

    public function __construct()
    {
        $base = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowElement('a', ['href', 'title', 'target', 'rel'])
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks(false);

        $this->sanitizer = new HtmlSanitizer($base);

        $articleConfig = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowElement('a', ['href', 'title', 'target', 'rel'])
            ->allowElement('img', ['src', 'alt', 'title', 'width', 'height', 'class'])
            ->allowElement('h1', ['class'])
            ->allowElement('h2', ['class'])
            ->allowElement('h3', ['class'])
            ->allowElement('h4', ['class'])
            ->allowElement('p', ['class'])
            ->allowElement('div', ['class'])
            ->allowElement('span', ['class'])
            ->allowElement('ul', ['class'])
            ->allowElement('ol', ['class'])
            ->allowElement('li', ['class'])
            ->allowElement('blockquote', ['class'])
            ->allowElement('figure', ['class'])
            ->allowElement('figcaption', ['class'])
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks(true)
            ->allowMediaSchemes(['https', 'http'])
            ->allowRelativeMedias(true);

        $this->articleSanitizer = new HtmlSanitizer($articleConfig);
    }

    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return $this->sanitizer->sanitize($html);
    }

    /**
     * Article bodies may include uploaded images (relative /storage/… URLs) and headings.
     */
    public function sanitizeArticle(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $clean = $this->articleSanitizer->sanitize($html);

        return $this->stripExternalImages($clean);
    }

    /**
     * Body images must be uploaded (served from /storage/articles/…), not hotlinked.
     */
    private function stripExternalImages(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="dc-html-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('dc-html-root');
        if (! $root) {
            return $html;
        }

        $images = [];
        foreach ($root->getElementsByTagName('img') as $img) {
            $images[] = $img;
        }

        foreach ($images as $img) {
            $src = trim((string) $img->getAttribute('src'));
            if (! $this->isAllowedArticleImageSrc($src)) {
                $img->parentNode?->removeChild($img);
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $document->saveHTML($child);
        }

        return $out;
    }

    private function isAllowedArticleImageSrc(string $src): bool
    {
        if ($src === '' || str_starts_with(strtolower($src), 'data:')) {
            return false;
        }

        if (str_starts_with($src, '//')) {
            return false;
        }

        $path = parse_url($src, PHP_URL_PATH);
        $path = str_replace('\\', '/', (string) ($path ?? $src));

        // Uploaded body images only — relative or absolute URLs under /storage/articles/.
        return str_contains($path, '/storage/articles/')
            || str_starts_with($path, 'storage/articles/');
    }
}
