<?php

namespace App\Controller;

use App\Exception\UserFacingException;
use App\Entity\Character;
use App\Entity\User;
use App\Entity\FactionType;
use App\Entity\ClassType;
use App\Repository\CharacterRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Entity\Skill;
use App\Entity\SkillLearned;
use App\Entity\Gear;
use App\Entity\Possession;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Psr\Log\LoggerInterface;
use App\Entity\CharacterType;
use App\Entity\ValidationType;
use App\DTO\CreateCharacterDTO;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Service\CharacterService;
use App\Service\RichTextSanitizer;
use App\DTO\Api\CharacterNamePayload;
use App\DTO\Api\GearAddPayload;
use App\DTO\Api\PossessionIdPayload;
use App\DTO\Api\SkillAddPayload;
use App\DTO\Api\SkillIdPayload;
use App\DTO\Api\XpPayload;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

#[Route('/characters')]
#[IsGranted('ROLE_USER')]
class CharacterController extends AbstractController
{
    use JsonErrorResponseTrait;

    private LoggerInterface $logger;
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CharacterService $characterService,
        LoggerInterface $logger,
        private RichTextSanitizer $richTextSanitizer
    ) {
        $this->logger = $logger;
    }

    #[Route('/', name: 'app_character_index', methods: ['GET'])]
    public function index(CharacterRepository $characterRepository): Response
    {
        return $this->render('character/index.html.twig', [
            'characters' => $characterRepository->findVisibleForUser($this->getUser()),
            'breadcrumb' => ['Liste des personnages'],
            'factions' => FactionType::getChoices(),
            'user' => $this->getUser(),
        ]);
    }

    #[Route('/new', name: 'app_character_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ValidatorInterface $validator): Response
    {
        if ($request->isMethod('POST')) {
            try {
                // Récupérer les données soit du formulaire, soit du JSON
                $data = $request->getContent() ? json_decode($request->getContent(), true) : $request->request->all();
                if (!$data) {
                    throw new UserFacingException('Données invalides');
                }

                $dto = new CreateCharacterDTO();
                $dto->setCharacterName($data['character_name'] ?? '');
                $dto->setFaction($data['faction'] ?? '');
                $dto->setClassFromLabel($data['class'] ?? '');
                $dto->setUserId($this->getUser()->getId());
                $dto->setBackground($data['background'] ?? null);

                $errors = $validator->validate($dto);
                if (count($errors) > 0) {
                    $errorMessages = [];
                    foreach ($errors as $error) {
                        $errorMessages[] = $error->getMessage();
                    }
                    throw new UserFacingException(implode(', ', $errorMessages));
                }

                $character = $this->characterService->createCharacter($dto, $this->getUser());

                if ($request->getContent()) {
                    return $this->json(['success' => true]);
                }

                $this->addFlash('success', 'Votre personnage a été créé avec succès.');
                return $this->redirectToRoute('app_character_index');
            } catch (\Exception $e) {
                if ($request->getContent()) {
                    return $this->jsonError($e, 400);
                }
                $this->logger->error('Erreur lors de la création d\'un personnage', ['exception' => $e]);
                $this->addFlash('error', $e instanceof UserFacingException ? $e->getMessage() : 'Une erreur est survenue lors de la création du personnage.');
                return $this->redirectToRoute('app_character_new');
            }
        }

        return $this->render('character/new.html.twig', [
            'factions' => FactionType::getChoices(),
            'classes' => ClassType::getChoices(),
        ]);
    }

    #[Route('/main', name: 'app_character_main', methods: ['GET'])]
    public function main(CharacterRepository $characterRepository): Response
    {
        // check if user has a main character
        $mainCharacter = $characterRepository->findOneBy(['user' => $this->getUser(), 'type' => CharacterType::MAIN]);
        if (!$mainCharacter) {
            return $this->redirectToRoute('app_character_index');
        }

        return $this->redirectToRoute('app_character_edit', ['id' => $mainCharacter->getId()]);
    }

    #[Route('/{id}/check', name: 'app_character_check', methods: ['GET'])]
    public function check(Character $character): Response
    {
        $user = $this->getUser();
        $route = 'app_character_edit';
        /** @var User $user */
        if ($user->isOrga() && $user->modeCheckin()) {
            $route = 'orga_checkin';
        } elseif($user->isOrga()) {
            $route = 'app_orga_character_edit';
        }
        // redirect to edit page
        return $this->redirectToRoute($route, ['id' => $character->getId()]);
    }

    #[Route('/{id}/edit', name: 'app_character_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id, CharacterRepository $characterRepository): Response
    {
        // Récupérer le personnage par son ID
        $character = $characterRepository->find($id);

        // Rediriger si le personnage n'existe pas
        if (!$character) {
            return $this->redirectToRoute('app_character_index');
        }

        // Vérifier que l'utilisateur est propriétaire du personnage
        if ($character->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Vous n\'êtes pas autorisé à modifier ce personnage.');
        }

        if ($character->getType() === CharacterType::ARCHIVED) {
            $this->addFlash('error', 'Ce personnage est archivé et n\'est plus accessible.');
            return $this->redirectToRoute('app_character_index');
        }

        return $this->render('character/edit.html.twig', [
            'character' => $character,
            'navRelative' => false,
            'breadcrumb' => [
                $this->generateUrl('app_character_index') => 'Liste des personnages',
                'Fiche personnage : <b>' . $character->getName() . '</b>'
            ],
        ]);
    }

    #[Route('/api/classes/{faction}', name: 'api_classes_by_faction', methods: ['GET'])]
    public function getClassesByFaction(FactionType $faction): JsonResponse
    {
        return $this->json(ClassType::getChoicesForFaction($faction));
    }


    #[Route('/{id}/delete', name: 'character_delete', methods: ['POST'])]
    public function delete(Character $character): JsonResponse
    {
        // Vérifier que l'utilisateur est propriétaire du personnage
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        if ($character->isMain()) {
            $owner = $character->getUser();
            foreach ($owner->getCharacters() as $other) {
                if ($other !== $character && $other->isSecondary()) {
                    $other->setType(CharacterType::MAIN);
                    break;
                }
            }
        }

        // Possessions, compétences apprises et assets partent avec le personnage (cascade remove Doctrine).
        // Supprimer le personnage
        $this->entityManager->remove($character);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/{id}/archive', name: 'character_archive', methods: ['POST'])]
    public function archive(Character $character): JsonResponse
    {
        try {
            $this->characterService->archiveMainCharacter($character, $this->getUser());
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        return $this->json(['success' => true]);
    }

    #[Route('/{id}/promote-main', name: 'character_promote_main', methods: ['POST'])]
    public function promoteMain(Character $character): JsonResponse
    {
        try {
            $this->characterService->promoteToMain($character, $this->getUser());
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        return $this->json(['success' => true]);
    }

    #[Route('/{id}/submit', name: 'character_submit', methods: ['POST'])]
    public function submit(Character $character): JsonResponse
    {
        // Vérifier que le personnage n'est pas déjà validé
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->checkCharacterValidation($character);
            // Vérifier que le personnage a un nom, une faction et une classe
            if (empty($character->getName()) || empty($character->getFaction()) || empty($character->getClass())) {
                throw new UserFacingException('Votre personnage doit avoir un nom, une faction et une classe avant d\'être soumis.');
            }
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        $character->setValidationType(ValidationType::EN_COURS);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }

    #[Route('/api/character/{id}/background', name: 'app_character_background', methods: ['GET', 'POST'])]
    public function background(Request $request, Character $character): JsonResponse
    {
        // Vérifier que l'utilisateur est propriétaire du personnage
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }


        if ($request->isMethod('POST')) {
            // Si la requête est en JSON (Content-Type application/json, avec ou sans charset)
            if ('json' === $request->getContentTypeFormat()) {
                try {
                    $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    return $this->json(['success' => false, 'error' => 'Requête invalide : le corps doit être un objet JSON valide.'], 400);
                }
                if (!is_array($data) || !is_string($data['background'] ?? null) || mb_strlen($data['background']) > 1000000) {
                    return $this->json(['success' => false, 'error' => 'Le background est invalide ou dépasse 1 000 000 caractères.'], 400);
                }
                $background = $data['background'];

                $character->setBackground($this->richTextSanitizer->sanitize($background));
                $this->entityManager->flush();

                return $this->json(['success' => true]);
            }

            // Sinon, traitement du formulaire classique
            // $character->setDescription($request->request->get('description', ''));
            $character->setBackground($this->richTextSanitizer->sanitize((string) $request->request->get('background', '')));

            $this->entityManager->flush();

            $this->addFlash('success', 'Le background a été sauvegardé avec succès.');
            return $this->json(['success' => true]);
        }

        return $this->json(['error' => 'Méthode non autorisée'], 405);
    }

    #[Route('/api/character/{id}/available-skills', name: 'api_character_available_skills', methods: ['GET'])]
    public function getAvailableSkills(Character $character): JsonResponse
    {
        // Seul le propriétaire du personnage ou un orga peut lire le catalogue qui lui est proposé.
        $currentUser = $this->getUser();
        try {
            if (!$currentUser instanceof User) {
                throw new UserFacingException('Accès refusé');
            }
            $this->characterService->checkCharacterAccess($character, $currentUser);
        } catch (\Exception $e) {
            return $this->jsonError($e, 403);
        }

        try {

            $skills = $this->entityManager->getRepository(Skill::class)->findAvailableSkillsForCharacter($character);

            if (!$skills) {
                return $this->json(['error' => 'Aucune compétence disponible pour ce personnage.'], 404);
            }

            // sort by label
            usort($skills, function ($a, $b) {
                return strcmp($a->getLabel(), $b->getLabel());
            });

            return $this->json($skills);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, [], 'Erreur lors du chargement des compétences disponibles.');
        }
    }

    #[Route('/api/character/{id}/skill/add', name: 'api_character_skill_add', methods: ['POST'])]
    public function addSkillApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] SkillAddPayload $payload): JsonResponse
    {
        $isOrga = $this->getUser()->isOrga();

        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $skill = $this->entityManager->getRepository(Skill::class)->find((int) $payload->skillIdOrNull());
            if (!$skill) {
                throw new UserFacingException('Compétence non trouvée.');
            }
            $this->characterService->addSkill(
                $character,
                $skill,
                $isOrga ? $payload->costOrNull() : null,
                $isOrga ? $payload->skillNote : null,
                $isOrga ? $payload->skillNoteOrga : null,
                $isOrga
            );
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        return $this->json(['success' => true]);
    }

    #[Route('/api/character/{id}/skill/delete', name: 'api_character_skill_delete', methods: ['POST'])]
    public function deleteSkillApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] SkillIdPayload $payload): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->deleteSkill($character, (int) $payload->skillIdOrNull(), $this->getUser()->isOrga());
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        return $this->json(['success' => true]);
    }


    #[Route('/api/character/{id}/skill/xp/remove', name: 'api_character_skill_xp_remove', methods: ['POST'])]
    public function removeSkillXpApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] XpPayload $payload): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->removeSkillXp($character, $payload->xp());
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/skill/xp/add', name: 'api_character_skill_xp_add', methods: ['POST'])]
    public function addSkillXpApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] XpPayload $payload): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->addSkillXp($character, $payload->xp());
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/gear/delete', name: 'api_character_gear_delete', methods: ['POST'])]
    public function deleteGearApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] PossessionIdPayload $payload): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->deleteGear($character, (int) $payload->possessionIdOrNull(), $this->getUser()->isOrga());
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        return $this->json(['success' => true]);
    }

    #[Route('/api/character/{id}/gear/xp/add', name: 'api_character_gear_xp_add', methods: ['POST'])]
    public function addGearXpApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] XpPayload $payload): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->addGearXp($character, $payload->xp());
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/gear/xp/remove', name: 'api_character_gear_xp_remove', methods: ['POST'])]
    public function removeGearXpApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] XpPayload $payload): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->removeGearXp($character, $payload->xp());
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/name/update', name: 'api_character_name_update', methods: ['POST'])]
    public function updateNameApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] CharacterNamePayload $payload): JsonResponse
    {
        // Vérifier que le personnage n'est pas déjà validé
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $this->characterService->checkCharacterValidation($character);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        try {
            $character->setName(trim((string) $payload->name));
            $this->entityManager->flush();
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, [], 'Erreur lors de la mise à jour du nom');
        }
    }

    #[Route('/api/character/{id}/available-gear', name: 'api_character_available_gear', methods: ['GET'])]
    public function getAvailableGear(Character $character): JsonResponse
    {
        // Seul le propriétaire du personnage ou un orga peut lire le catalogue qui lui est proposé.
        $currentUser = $this->getUser();
        try {
            if (!$currentUser instanceof User) {
                throw new UserFacingException('Accès refusé');
            }
            $this->characterService->checkCharacterAccess($character, $currentUser);
        } catch (\Exception $e) {
            return $this->jsonError($e, 403);
        }

        try {

            $gear = $this->entityManager->getRepository(Gear::class)->findBy(['visibility' => true]);

            if (!$gear) {
                return $this->json(['error' => 'Aucun équipement disponible.'], 404);
            }

            return $this->json($gear);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, [], 'Erreur lors du chargement des équipements disponibles.');
        }
    }

    #[Route('/api/character/{id}/gear/add', name: 'api_character_gear_add', methods: ['POST'])]
    public function addGearApi(Character $character, #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] GearAddPayload $payload): JsonResponse
    {
        $isOrga = $this->getUser()->isOrga();
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            $gear = $this->entityManager->getRepository(Gear::class)->find((int) $payload->gearIdOrNull());
            if (!$gear) {
                throw new UserFacingException('Équipement non trouvé.');
            }
            $this->characterService->addGear(
                $character,
                $gear,
                $isOrga ? $payload->costOrNull() : $gear->getBaseCost(),
                $isOrga ? $payload->gearNote : '',
                $isOrga ? $payload->gearNoteOrga : '',
                $isOrga
            );
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/{id}/set-type/{type}', name: 'character_set_type', methods: ['POST'])]
    public function setType(Character $character, string $type): JsonResponse
    {
        try {
            $this->characterService->checkCharacterAccess($character, $this->getUser());
            // Vérifier que le type est valide
            if (!in_array($type, ['main', 'secondary'])) {
                throw new UserFacingException('Type de personnage invalide.');
            }

        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        if ($type === 'main') {
            try {
                $this->characterService->promoteToMain($character, $this->getUser());
            } catch (\Exception $e) {
                return $this->jsonError($e, 400);
            }
            return $this->json(['success' => true]);
        }

        // Secondary: garder les règles actuelles de modification (validation, unicité)
        try {
            $this->characterService->checkCharacterValidation($character);
            if ($this->getUser()->hasSecondaryCharacter()) {
                throw new UserFacingException('Vous avez déjà un personnage secondaire.');
            }
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }

        $character->setType(CharacterType::SECONDARY);
        $this->entityManager->flush();

        return $this->json(['success' => true]);
    }
}
