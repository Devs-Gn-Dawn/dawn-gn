<?php

namespace App\Tests\Service;

use App\Service\PlainTextSanitizer;
use PHPUnit\Framework\TestCase;

class PlainTextSanitizerTest extends TestCase
{
    public function testLineRemovesHtmlAndLineBreaks(): void
    {
        $result = PlainTextSanitizer::line("Sujet <b>gras</b><script>alert(1)</script>\r\nBcc: pirate@example.test", 150);

        self::assertStringNotContainsString('<', $result);
        self::assertStringNotContainsString("\n", $result);
        self::assertStringNotContainsString("\r", $result);
    }

    public function testLineIsTruncatedToTheMaximumLength(): void
    {
        self::assertLessThanOrEqual(150, mb_strlen(PlainTextSanitizer::line(str_repeat('é', 1000), 150)));
    }

    public function testMultilineKeepsLineBreaksButNoHtml(): void
    {
        $result = PlainTextSanitizer::multiline("Ligne 1\nLigne 2 <img src=x onerror=alert(1)> <a href=\"http://evil\">lien</a>", 5000);

        self::assertStringContainsString("\n", $result);
        self::assertStringNotContainsString('<', $result);
        self::assertStringNotContainsString('onerror', $result);
        self::assertStringContainsString('lien', $result);
    }

    public function testMultilineIsTruncatedToTheMaximumLength(): void
    {
        self::assertLessThanOrEqual(5000, mb_strlen(PlainTextSanitizer::multiline(str_repeat('a', 20000), 5000)));
    }

    public function testControlCharactersAreRemoved(): void
    {
        self::assertSame('a b', PlainTextSanitizer::line("a\x00\x07b", 10));
    }
}
