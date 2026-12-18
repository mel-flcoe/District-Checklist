<?php

namespace Tests\Unit;

use App\Support\HtmlPasteCleaner;
use PHPUnit\Framework\TestCase;

class HtmlPasteCleanerTest extends TestCase
{
    public function test_keeps_bold_headings_lists_and_links(): void
    {
        $html = '<h2>Title</h2><p><strong>Bold</strong> and <a href="https://example.org">link</a></p><ul><li>One</li></ul>';
        $clean = (new HtmlPasteCleaner)->clean($html);

        $this->assertStringContainsString('<h2>', $clean);
        $this->assertStringContainsString('<strong>', $clean);
        $this->assertStringContainsString('https://example.org', $clean);
        $this->assertStringContainsString('<ul>', $clean);
        $this->assertStringContainsString('<li>', $clean);
    }

    public function test_strips_word_and_office_cruft(): void
    {
        $html = '<!--[if gte mso 9]><xml><o:OfficeDocumentSettings></o:OfficeDocumentSettings></xml><![endif]-->'
            .'<p class="MsoNormal" style="mso-margin-top-alt:0;" lang="EN-US">Hello <o:p></o:p></p>'
            .'<span style="color:red">World</span>';

        $clean = (new HtmlPasteCleaner)->clean($html);

        $this->assertStringNotContainsString('MsoNormal', $clean);
        $this->assertStringNotContainsString('mso-', $clean);
        $this->assertStringNotContainsString('o:p', $clean);
        $this->assertStringNotContainsString('OfficeDocumentSettings', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringContainsString('Hello', $clean);
        $this->assertStringContainsString('World', $clean);
    }

    public function test_keeps_dc_image_alignment_classes(): void
    {
        $html = '<p><img src="/storage/articles/body/a.jpg" class="dc-img-center MsoNormal" alt="A"></p>';
        $clean = (new HtmlPasteCleaner)->clean($html);

        $this->assertStringContainsString('dc-img-center', $clean);
        $this->assertStringNotContainsString('MsoNormal', $clean);
    }
}
