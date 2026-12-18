<?php

namespace Tests\Unit;

use App\Support\HtmlWordTeaser;
use PHPUnit\Framework\TestCase;

class HtmlWordTeaserTest extends TestCase
{
    public function test_returns_empty_string_for_blank_html(): void
    {
        $this->assertSame('', HtmlWordTeaser::fromHtml(null));
        $this->assertSame('', HtmlWordTeaser::fromHtml(''));
        $this->assertSame('', HtmlWordTeaser::fromHtml('   '));
        $this->assertSame('', HtmlWordTeaser::fromHtml('<p></p>'));
    }

    public function test_strips_tags_and_keeps_short_text(): void
    {
        $this->assertSame(
            'Check fire exits tonight',
            HtmlWordTeaser::fromHtml('<p>Check <strong>fire</strong> exits tonight</p>'),
        );
    }

    public function test_truncates_to_twenty_words_with_ellipsis(): void
    {
        $words = [];
        for ($i = 1; $i <= 25; $i++) {
            $words[] = 'word'.$i;
        }

        $html = '<p>'.implode(' ', $words).'</p>';
        $teaser = HtmlWordTeaser::fromHtml($html);

        $this->assertSame(HtmlWordTeaser::WORD_LIMIT, 20);
        $this->assertSame(
            implode(' ', array_slice($words, 0, 20)).'...',
            $teaser,
        );
        $this->assertStringNotContainsString('word21', $teaser);
    }

    public function test_collapses_whitespace_and_decodes_entities(): void
    {
        $this->assertSame(
            'A & B ready',
            HtmlWordTeaser::fromHtml("<p>A &amp; B\n\nready</p>"),
        );
    }

    public function test_separates_words_across_block_elements(): void
    {
        $this->assertSame(
            'What changed Please review Early release',
            HtmlWordTeaser::fromHtml('<h2>What changed</h2><p>Please review</p><ul><li>Early release</li></ul>'),
        );
    }
}
