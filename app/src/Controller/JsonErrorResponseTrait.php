<?php

namespace App\Controller;

use App\Exception\UserFacingException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Réponses d'erreur JSON sans fuite d'information : le message d'une exception technique
 * (SQL, chemins, stack, etc.) n'est jamais renvoyé au client.
 */
trait JsonErrorResponseTrait
{
    private ?LoggerInterface $jsonErrorLogger = null;

    #[Required]
    public function setJsonErrorLogger(LoggerInterface $logger): void
    {
        $this->jsonErrorLogger = $logger;
    }

    /**
     * @param array<string, mixed> $extra Champs supplémentaires à ajouter à la réponse (ex. ['success' => false])
     */
    protected function jsonError(
        \Throwable $e,
        int $status = 400,
        array $extra = [],
        string $genericMessage = 'Une erreur est survenue. Veuillez réessayer ou contacter un organisateur.'
    ): JsonResponse {
        if ($e instanceof UserFacingException) {
            $message = $e->getMessage();
        } else {
            $message = $genericMessage;
            $this->jsonErrorLogger?->error('Erreur masquée dans une réponse JSON', [
                'exception' => $e,
                'status' => $status,
            ]);
        }

        return new JsonResponse($extra + ['error' => $message], $status);
    }
}
