<?php

namespace Tests\Unit;

use App\Support\TaskDescriptionTeaser;
use PHPUnit\Framework\TestCase;

class TaskDescriptionTeaserTest extends TestCase
{
    public function test_returns_empty_string_for_blank_html(): void
    {
        $this->assertSame('', TaskDescriptionTeaser::fromHtml(null));
        $this->assertSame('', TaskDescriptionTeaser::fromHtml(''));
        $this->assertSame('', TaskDescriptionTeaser::fromHtml('   '));
        $this->assertSame('', TaskDescriptionTeaser::fromHtml('<p></p>'));
    }

    public function test_strips_tags_and_keeps_short_text(): void
    {
        $this->assertSame(
            'Check fire exits tonight',
            TaskDescriptionTeaser::fromHtml('<p>Check <strong>fire</strong> exits tonight</p>'),
        );
    }

    public function test_truncates_to_twenty_words_with_ellipsis(): void
    {
        $words = [];
        for ($i = 1; $i <= 25; $i++) {
            $words[] = 'word'.$i;
        }

        $html = '<p>'.implode(' ', $words).'</p>';
        $teaser = TaskDescriptionTeaser::fromHtml($html);

        $this->assertSame(TaskDescriptionTeaser::WORD_LIMIT, 20);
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
            TaskDescriptionTeaser::fromHtml("<p>A &amp; B\n\nready</p>"),
        );
    }
}
