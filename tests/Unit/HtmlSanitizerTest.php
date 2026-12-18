<?php

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_it_preserves_basic_formatting_and_text_align_while_stripping_unsafe_tags(): void
    {
        $dirty = '<p style="text-align: center; background: red;" onmouseover="alert(1)">Judul <strong>Rapat</strong></p>'
            .'<script>alert("xss")</script>'
            .'<ul><li><a href="javascript:alert(1)">Poin 1</a></li></ul>';

        $cleaned = HtmlSanitizer::clean($dirty);

        $this->assertStringContainsString('<p style="text-align: center">Judul <strong>Rapat</strong></p>', $cleaned);
        $this->assertStringContainsString('<ul><li>Poin 1</li></ul>', $cleaned);
        $this->assertStringNotContainsString('<script>', $cleaned);
        $this->assertStringNotContainsString('onmouseover', $cleaned);
        $this->assertStringNotContainsString('javascript:', $cleaned);
    }
}
