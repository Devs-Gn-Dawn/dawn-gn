<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\EmergencyContact;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Entity\Allergy;
use App\Entity\Note;
use App\Entity\Registration;
use App\Entity\EventType;
use App\Repository\RegistrationRepository;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use App\Entity\User;
use App\Service\UserService;
use App\DTO\Api\AllergyPayload;
use App\DTO\Api\EmergencyContactPayload;
use App\DTO\Api\LoginInfoPayload;
use App\DTO\Api\NotePayload;
use App\DTO\Api\ProfilePayload;
use App\DTO\Api\RegistrationPayload;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

#[IsGranted('ROLE_USER')]
class AccountController extends AbstractController
{
    use JsonErrorResponseTrait;


    public function __construct(
        private RegistrationRepository $registrationRepository,
        private UserService $userService
    ) {}

    #[Route('/account', name: 'app_account')]
    public function index(): Response
    {
        $user = $this->getUser();

        return $this->render('account/index.html.twig', [
            'user' => $user,
            'breadcrumb' => [
                '/account' => 'Mes informations',
            ],
            'eventTypes' => EventType::getChoices(EventType::STATUS_OPEN),
        ]);
    }

    #[Route('/account/emergency-contact/add', name: 'app_account_emergency_contact_add', methods: ['POST'])]
    public function addEmergencyContact(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] EmergencyContactPayload $payload, EntityManagerInterface $entityManager): JsonResponse
    {
        $contact = new EmergencyContact();
        $contact->setName(trim((string) $payload->name));
        $contact->setPhone(trim((string) $payload->phone));
        $contact->setUser($this->getUser());

        $entityManager->persist($contact);
        $entityManager->flush();

        return new JsonResponse([
            'id' => $contact->getId(),
            'name' => $contact->getName(),
            'phone' => $contact->getPhone()
        ]);
    }

    #[Route('/account/emergency-contact/{id}/edit', name: 'app_account_emergency_contact_edit', methods: ['POST'])]
    public function editEmergencyContact(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] EmergencyContactPayload $payload, EntityManagerInterface $entityManager, EmergencyContact $contact): JsonResponse
    {
        // Vérifier que le contact appartient bien à l'utilisateur connecté
        if ($contact->getUser() !== $this->getUser()) {
            return new JsonResponse(['error' => 'Contact non trouvé'], 404);
        }

        $contact->setName(trim((string) $payload->name));
        $contact->setPhone(trim((string) $payload->phone));

        $entityManager->flush();

        return new JsonResponse([
            'id' => $contact->getId(),
            'name' => $contact->getName(),
            'phone' => $contact->getPhone()
        ]);
    }

    #[Route('/account/emergency-contact/{id}/delete', name: 'app_account_emergency_contact_delete', methods: ['POST', 'DELETE'])]
    public function deleteEmergencyContact(EntityManagerInterface $entityManager, EmergencyContact $contact): JsonResponse
    {
        // Vérifier que le contact appartient bien à l'utilisateur connecté
        if ($contact->getUser() !== $this->getUser()) {
            return new JsonResponse(['error' => 'Contact non trouvé'], 404);
        }

        $entityManager->remove($contact);
        $entityManager->flush();

        return new JsonResponse(null, 204);
    }

    #[Route('/api/allergy/add', name: 'app_account_allergy_add', methods: ['POST'])]
    public function addAllergy(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] AllergyPayload $payload, EntityManagerInterface $entityManager): JsonResponse
    {
        $user = $this->getUser();

        $allergy = new Allergy();
        $allergy->setName(trim((string) $payload->name));
        $allergy->setUser($user);

        $entityManager->persist($allergy);
        $entityManager->flush();

        return new JsonResponse(['message' => 'Allergie ajoutée avec succès']);
    }

    #[Route('/api/allergy/{id}/edit', name: 'app_account_allergy_edit', methods: ['POST'])]
    public function editAllergy(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] AllergyPayload $payload, Allergy $allergy, EntityManagerInterface $entityManager): JsonResponse
    {
        if ($allergy->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $allergy->setName(trim((string) $payload->name));

        $entityManager->flush();

        return new JsonResponse(['message' => 'Allergie modifiée avec succès']);
    }

    #[Route('/api/allergy/{id}/delete', name: 'app_account_allergy_delete', methods: ['POST', 'DELETE'])]
    public function deleteAllergy(Allergy $allergy, EntityManagerInterface $entityManager): JsonResponse
    {
        if ($allergy->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $entityManager->remove($allergy);
        $entityManager->flush();

        return new JsonResponse(['message' => 'Allergie supprimée avec succès']);
    }

    #[Route('/api/note/add', name: 'app_account_note_add', methods: ['POST'])]
    public function addNote(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] NotePayload $payload, EntityManagerInterface $entityManager): JsonResponse
    {
        $user = $this->getUser();

        $note = new Note();
        $note->setTitle(trim((string) $payload->title));
        $note->setContent((string) $payload->content);
        $note->setUser($user);

        $entityManager->persist($note);
        $entityManager->flush();

        return new JsonResponse(['message' => 'Note ajoutée avec succès']);
    }

    #[Route('/api/note/{id}/edit', name: 'app_account_note_edit', methods: ['POST'])]
    public function editNote(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] NotePayload $payload, Note $note, EntityManagerInterface $entityManager): JsonResponse
    {
        if ($note->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $note->setTitle(trim((string) $payload->title));
        $note->setContent((string) $payload->content);

        $entityManager->flush();

        return new JsonResponse(['message' => 'Note modifiée avec succès']);
    }

    #[Route('/api/note/{id}/delete', name: 'app_account_note_delete', methods: ['POST', 'DELETE'])]
    public function deleteNote(Note $note, EntityManagerInterface $entityManager): JsonResponse
    {
        if ($note->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $entityManager->remove($note);
        $entityManager->flush();

        return new JsonResponse(['message' => 'Note supprimée avec succès']);
    }

    #[Route('/account/registration/add', name: 'app_account_registration_add', methods: ['POST'])]
    public function addRegistration(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] RegistrationPayload $payload, EntityManagerInterface $entityManager): JsonResponse
    {
        try {
            $currentUser = $this->getUser();
            /** @var User $currentUser */
            $targetUserId = $payload->userIdOrNull();
            // Seul un orga peut inscrire quelqu'un d'autre ; sinon c'est toujours le compte connecté.
            if ($currentUser->isOrga() && null !== $targetUserId && $currentUser->getId() !== $targetUserId) {
                $user = $entityManager->getRepository(User::class)->find($targetUserId);
                if (!$user) {
                    return new JsonResponse(['error' => 'Utilisateur non trouvé'], 404);
                }
            } else {
                $user = $currentUser;
            }
            // TODO helloasso api : vérifier la validité du billet

            // check if the event is already registered
            $existingRegistration = $this->registrationRepository->findOneBy([
                'user' => $user,
                'event' => $payload->event
            ]);

            if ($existingRegistration) {
                return new JsonResponse(['error' => 'Événement déjà enregistré'], 400);
            }

            $registration = new Registration();
            $registration->setUser($user);
            $registration->setEvent((string) $payload->event);
            $registration->setHelloassoTicket(trim((string) $payload->ticket));

            $entityManager->persist($registration);
            $entityManager->flush();

            return new JsonResponse(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, [], 'Une erreur est survenue lors de la création de l\'inscription');
        }
    }

    #[Route('/account/registration/{id}/edit', name: 'app_account_registration_edit', methods: ['POST'])]
    public function editRegistration(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] RegistrationPayload $payload, Registration $registration, EntityManagerInterface $entityManager): JsonResponse
    {
        // Un joueur ne peut modifier que ses propres inscriptions ; les orgas peuvent modifier toutes les inscriptions.
        $currentUser = $this->getUser();
        /** @var User $currentUser */
        if (!$currentUser->isOrga() && $registration->getUser() !== $currentUser) {
            return new JsonResponse(['error' => 'Accès refusé'], 403);
        }

        try {
            $registration->setEvent((string) $payload->event);
            $registration->setHelloassoTicket(trim((string) $payload->ticket));
            $entityManager->flush();

            return new JsonResponse(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, [], 'Une erreur est survenue lors de la modification de l\'inscription');
        }
    }

    #[Route('/account/profile/edit', name: 'app_account_profile_edit', methods: ['POST'])]
    public function editProfile(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] ProfilePayload $payload): JsonResponse
    {
        try {
            $user = $this->getUser();
            /** @var User $user */
            $this->userService->updateProfile($user, $payload);
            return new JsonResponse(['message' => 'Profil modifié avec succès']);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/account/login/edit', name: 'app_account_login_edit', methods: ['POST'])]
    public function editLoginInfo(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] LoginInfoPayload $payload, UserPasswordHasherInterface $passwordHasher): JsonResponse
    {
        try {
            $user = $this->getUser();
            /** @var User $user */
            $this->userService->updateLoginInfo($user, $payload, $passwordHasher);
            return new JsonResponse(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }
}
