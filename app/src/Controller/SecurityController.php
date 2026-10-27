<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Service\EmailService;
use App\Entity\User;
use App\DTO\Api\PublicContactPayload;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

class SecurityController extends AbstractController
{
    use JsonErrorResponseTrait;

    public function __construct(private EmailService $emailService) {}

    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $error = $authenticationUtils->getLastAuthenticationError();
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
            'user' => false,
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        // Cette méthode peut rester vide - elle sera interceptée par la configuration de sécurité
    }

    #[Route('/api/contact', name: 'app_account_contact', methods: ['POST'])]
    public function contact(
        Request $request,
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] PublicContactPayload $payload,
        RateLimiterFactoryInterface $contactPublicLimiter
    ): JsonResponse {
        /** @var User|null $user */
        $user = $this->getUser();

        // Route ouverte aux visiteurs non connectés : limite par IP (par compte quand l'utilisateur est connecté).
        $limitKey = $user instanceof User ? 'user_'.$user->getId() : 'ip_'.($request->getClientIp() ?? 'unknown');
        $limit = $contactPublicLimiter->create($limitKey)->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyRequests($limit);
        }

        $userMainFaction = '';

        if (!$user instanceof User) {
            $emailFrom = $payload->email;
        } else {
            $emailFrom = $user->getEmail();
            if ($payload->isGeneric()) {
                $userMainFaction = '';
            } elseif ($user->getFaction()) {
                $userMainFaction = $user->getFaction();
            } elseif ($user->hasMainCharacter()) {
                $userMainFaction = $user->getMainCharacter()->getFaction();
            }
        }

        if (!$emailFrom) {
            return new JsonResponse(['error' => 'Email manquant'], 400);
        } elseif (!filter_var($emailFrom, FILTER_VALIDATE_EMAIL)) {
            return new JsonResponse(['error' => 'Email invalide'], 400);
        }

        $orgaEmail = \App\Entity\OrgasType::getEmail($userMainFaction);

        try {
            $this->emailService->sendContactToOrga($orgaEmail, (string) $payload->subject, (string) $payload->message, $emailFrom, $user);

            return new JsonResponse(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, [], 'Une erreur est survenue lors de l\'envoi du message.');
        }
    }
}
