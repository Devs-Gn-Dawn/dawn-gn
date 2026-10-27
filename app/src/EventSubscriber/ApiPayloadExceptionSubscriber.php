<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Transforme les rejets de #[MapRequestPayload] (JSON vide ou invalide, mauvais Content-Type,
 * contraintes non respectées) en réponse JSON propre `{success:false, error, errors}` :
 * jamais de page HTML, de trace ou de message technique côté client.
 */
class ApiPayloadExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 10]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof HttpExceptionInterface || !$this->isJsonRequest($event->getRequest())) {
            return;
        }

        $status = $exception->getStatusCode();
        $previous = $exception->getPrevious();

        if ($previous instanceof ValidationFailedException) {
            $errors = [];
            foreach ($previous->getViolations() as $violation) {
                $errors[$violation->getPropertyPath() ?: '_'] ??= (string) $violation->getMessage();
            }
            $message = (string) (reset($errors) ?: 'Données invalides.');
            $event->setResponse(new JsonResponse(['success' => false, 'error' => $message, 'errors' => $errors], 400 === $status || 422 === $status ? 400 : $status));

            return;
        }

        if (415 === $status) {
            $event->setResponse(new JsonResponse(['success' => false, 'error' => 'Format non supporté : envoyez un corps JSON (Content-Type: application/json).'], 415));

            return;
        }

        // Corps vide, JSON invalide ou propriété inattendue/mal typée : message générique.
        if (400 === $status && null !== $previous) {
            $event->setResponse(new JsonResponse(['success' => false, 'error' => 'Requête invalide : le corps doit être un objet JSON valide.'], 400));
        }
    }

    private function isJsonRequest(Request $request): bool
    {
        return 'json' === $request->getContentTypeFormat()
            || str_contains($request->getPathInfo(), '/api/')
            || str_contains((string) $request->headers->get('Accept'), 'json');
    }
}
