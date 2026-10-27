<?php

namespace App\Twig;

use App\EventSubscriber\ApiCsrfSubscriber;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fonction `api_csrf_token()` : jeton CSRF attendu par ApiCsrfSubscriber (en-tête `X-CSRF-Token`
 * ou champ de formulaire `_csrf_token`).
 */
class ApiCsrfExtension extends AbstractExtension
{
    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('api_csrf_token', $this->token(...)),
        ];
    }

    public function token(): string
    {
        return $this->csrfTokenManager->getToken(ApiCsrfSubscriber::TOKEN_ID)->getValue();
    }
}
