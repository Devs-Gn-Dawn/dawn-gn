<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Assainit le HTML saisi via l'éditeur riche (Quill), notamment le background des personnages.
 * Le sanitizer « app.rich_text » est défini dans config/packages/framework.yaml.
 */
class RichTextSanitizer
{
    public function __construct(
        #[Target('app.rich_text')]
        private HtmlSanitizerInterface $sanitizer
    ) {}

    public function sanitize(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        return $this->sanitizer->sanitize($html);
    }
}
