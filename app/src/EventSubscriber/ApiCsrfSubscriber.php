<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Protection CSRF commune des requêtes qui modifient des données (POST, PUT, PATCH, DELETE).
 *
 * Le jeton (identifiant `api`) est exposé aux gabarits par la fonction Twig `api_csrf_token()` et la balise
 * `<meta name="csrf-token">` ; le JS le renvoie dans l'en-tête `X-CSRF-Token` (voir templates/partials/_csrf.html.twig).
 * Pour les formulaires HTML classiques, le champ caché `_csrf_token` (même jeton) est aussi accepté.
 *
 * Le contrôle s'exécute après le pare-feu (priorité 0 < 8) : un anonyme est d'abord redirigé vers /login ou refusé
 * par le contrôle d'accès, et ne voit un 403 CSRF que sur les routes publiques.
 */
class ApiCsrfSubscriber implements EventSubscriberInterface
{
    public const TOKEN_ID = 'api';
    public const HEADER = 'X-CSRF-Token';
    public const FORM_FIELD = '_csrf_token';

    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS', 'TRACE'];

    /**
     * Routes exclues, par nom :
     *  - le webhook HelloAsso (serveur à serveur, authentifié par IP) ;
     *  - la connexion (jeton `authenticate` vérifié par le pare-feu) ;
     *  - les formulaires d'administration qui vérifient déjà leur propre jeton.
     */
    private const EXEMPT_ROUTES = [
        'helloasso_webhook',
        'app_login',
        'app_logout',
        'app_admin_add_participation',
        'app_admin_import_tickets',
        'app_admin_place_pj_faction_sync',
    ];

    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 0],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!$this->requiresCsrfToken($request)) {
            return;
        }

        $submitted = $request->headers->get(self::HEADER);
        if (null === $submitted || '' === $submitted) {
            $field = $request->request->get(self::FORM_FIELD);
            $submitted = \is_string($field) ? $field : null;
        }

        if (\is_string($submitted) && '' !== $submitted
            && $this->csrfTokenManager->isTokenValid(new CsrfToken(self::TOKEN_ID, $submitted))) {
            return;
        }

        $event->setResponse(new JsonResponse(
            ['success' => false, 'error' => 'Jeton de sécurité invalide ou manquant. Rechargez la page et réessayez.'],
            403
        ));
    }

    private function requiresCsrfToken(Request $request): bool
    {
        if (\in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            return false;
        }

        $route = $request->attributes->get('_route');
        // Route inconnue (404) ou route technique de Symfony (_profiler, _wdt...) : rien à protéger.
        if (!\is_string($route) || str_starts_with($route, '_')) {
            return false;
        }

        return !\in_array($route, self::EXEMPT_ROUTES, true);
    }
}
