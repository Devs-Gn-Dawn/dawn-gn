<?php

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;

/**
 * Garde-fou : interdit de réintroduire `|raw` sur des données utilisateur
 * (nom/background de personnage, nom de joueur, éléments du breadcrumb...).
 */
class NoUnsafeRawFilterTest extends TestCase
{
    /** Expressions dont l'usage de |raw est connu comme sûr (contenu statique ou json_encode). */
    private const ALLOWED = [
        '|json_encode|raw',
        'getTypeIcon()|raw',
    ];

    public function testNoRawFilterOnUserControlledData(): void
    {
        $dir = \dirname(__DIR__, 2) . '/templates';
        $offenders = [];

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            // templates d'exemple statiques, non servis par l'application
            if (!str_ends_with($file->getPathname(), '.twig') || str_contains($file->getPathname(), '/html.sample/')) {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                if (!preg_match('/\|\s*raw\b/', $line)) {
                    continue;
                }
                foreach (self::ALLOWED as $allowed) {
                    if (str_contains($line, $allowed)) {
                        continue 2;
                    }
                }
                $offenders[] = substr($file->getPathname(), \strlen($dir) + 1) . ':' . ($n + 1);
            }
        }

        self::assertSame([], $offenders, "Utilisation de |raw non autorisée (utiliser l'autoescape ou |sanitize_html) :\n" . implode("\n", $offenders));
    }
}
