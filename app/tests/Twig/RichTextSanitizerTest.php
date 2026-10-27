<?php

namespace App\Tests\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Non-régression XSS : le HTML saisi par les utilisateurs (background Quill) doit être assaini.
 */
class RichTextSanitizerTest extends KernelTestCase
{
    private function render(string $template, array $context): string
    {
        self::bootKernel(['environment' => 'test', 'debug' => false]);
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        return $twig->createTemplate($template)->render($context);
    }

    public function testSanitizeHtmlRemovesScriptAndEventHandlers(): void
    {
        $html = $this->render('{{ bg|sanitize_html }}', [
            'bg' => '<p onclick="alert(1)">Salut <strong>toi</strong></p><script>alert(2)</script><img src=x onerror=alert(3)>',
        ]);

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('alert(2)', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('onerror', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('<strong>toi</strong>', $html);
    }

    public function testSanitizeHtmlBlocksJavascriptLinks(): void
    {
        $html = $this->render('{{ bg|sanitize_html }}', [
            'bg' => '<a href="javascript:alert(1)">clic</a><a href="https://example.org">ok</a>',
        ]);

        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringContainsString('https://example.org', $html);
        self::assertStringContainsString('noopener', $html);
    }

    public function testSanitizeHtmlHandlesNull(): void
    {
        self::assertSame('', $this->render('{{ bg|sanitize_html }}', ['bg' => null]));
    }

    public function testCharacterNameWithScriptIsEscapedByDefault(): void
    {
        $html = $this->render('<h5>{{ name }}</h5>', ['name' => '<script>alert("xss")</script>']);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testNavbarBreadcrumbEscapesCharacterName(): void
    {
        $html = $this->render("{% include 'partials/_navbar.html.twig' with {navRelative: true, breadcrumb: breadcrumb} %}", [
            'breadcrumb' => [
                '/orga/characters' => 'Liste <i>des</i> personnages',
                ['label' => 'Fiche personnage :', 'strong' => '<script>alert(1)</script>'],
            ],
        ]);

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('<b>&lt;script&gt;alert(1)&lt;/script&gt;</b>', $html);
        self::assertStringNotContainsString('<i>des</i>', $html);
    }
}
