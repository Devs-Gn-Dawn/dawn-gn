<?php

namespace App\Twig;

use App\Service\RichTextSanitizer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Filtre `sanitize_html` : à utiliser à la place de `|raw` pour afficher du HTML saisi par un utilisateur.
 * Le HTML est assaini à l'affichage (défense en profondeur, y compris pour les données déjà en base).
 */
class RichTextExtension extends AbstractExtension
{
    public function __construct(private RichTextSanitizer $sanitizer) {}

    public function getFilters(): array
    {
        return [
            new TwigFilter('sanitize_html', [$this->sanitizer, 'sanitize'], ['is_safe' => ['html']]),
        ];
    }
}
