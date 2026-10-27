<?php

namespace App\Controller;

use App\Exception\UserFacingException;
use App\Entity\RoleType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Character;
use App\Entity\Registration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Entity\ValidationType;
use Symfony\Component\HttpFoundation\Request;
use App\Entity\FactionType;
use App\Entity\ClassType;
use App\Service\EmailService;
use App\Entity\User;
use App\Entity\EventType;
use App\Entity\CharacterType;
use App\Entity\CharacterAsset;
use App\Entity\Asset;
use App\Entity\Skill;
use App\Entity\SkillLearned;
use App\Entity\Possession;
use App\Entity\RarityType;
use App\Entity\AssetType;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\DTO\CreateCharacterDTO;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Service\CharacterService;
use Psr\Log\LoggerInterface;
use App\DTO\Api\AssetAddPayload;
use App\DTO\Api\AssetEditPayload;
use App\DTO\Api\ContactPlayerPayload;
use App\DTO\Api\CreateCharacterPayload;
use App\DTO\Api\GearEditPayload;
use App\DTO\Api\ModeCheckinPayload;
use App\DTO\Api\SkillEditPayload;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

#[IsGranted(RoleType::ROLE_ORGA)]
class OrgaController extends AbstractController
{
    use JsonErrorResponseTrait;

    private $entityManager;

    public function __construct(
        EntityManagerInterface $entityManager,
        private EmailService $emailService,
        private CharacterService $characterService,
        private LoggerInterface $logger
    ) {
        $this->entityManager = $entityManager;
    }

    #[Route('/orga', name: 'app_orga')]
    public function index(): Response
    {
        $openEventTypes = EventType::getOpenEventTypes();
        $openSlugs = array_map(static fn (EventType $t) => $t->value, $openEventTypes);
        $openLabels = array_map(static fn (EventType $t) => $t->getLabel(), $openEventTypes);

        $registeredDistinct = null;
        $validatedMainCount = null;
        $orgaFactionRows = [];
        $pendingByFaction = $this->entityManager
            ->getRepository(Character::class)
            ->countPendingValidationByFaction();
        if ($openSlugs !== []) {
            $registrationRepo = $this->entityManager->getRepository(Registration::class);
            $characterRepo = $this->entityManager->getRepository(Character::class);
            $registeredDistinct = $registrationRepo->countDistinctUsersByEventSlugs($openSlugs);
            $validatedMainCount = $characterRepo->countValidatedMainForUsersRegisteredToEvents($openSlugs);
            $byUserFaction = $registrationRepo->countDistinctUsersByEventSlugsGroupedByUserFaction($openSlugs);
            $byCharFaction = $characterRepo->countValidatedMainForUsersRegisteredToEventsGroupedByCharacterFaction($openSlugs);
            $orgaFactionRows = $this->buildOrgaFactionBreakdownRows($byUserFaction, $byCharFaction, $pendingByFaction);
        }

        return $this->render('orga/index.html.twig', [
            'breadcrumb' => [
                '/orga' => 'Organisation',
            ],
            'orga_open_event_labels' => $openLabels,
            'orga_no_open_event' => $openSlugs === [],
            'orga_registered_distinct' => $registeredDistinct,
            'orga_validated_main_count' => $validatedMainCount,
            'orga_faction_rows' => $orgaFactionRows,
            'orga_pending_validation_total' => array_sum($pendingByFaction),
        ]);
    }

    /**
     * @param array<string, int> $registeredByUserFaction
     * @param array<string, int> $validatedByCharacterFaction
     * @param array<string, int> $pendingByFaction Fiches en attente de validation, clé = `FactionType::value`
     *
     * @return list<array{label: string, registered: int, validated_mains: int, pending_validations: int, hint?: string}>
     */
    private function buildOrgaFactionBreakdownRows(array $registeredByUserFaction, array $validatedByCharacterFaction, array $pendingByFaction = []): array
    {
        $rows = [];
        foreach (FactionType::cases() as $f) {
            $v = $f->value;
            $rows[] = [
                'label' => $f->getLabel(),
                'registered' => $registeredByUserFaction[$v] ?? 0,
                'validated_mains' => $validatedByCharacterFaction[$v] ?? 0,
                'pending_validations' => $pendingByFaction[$v] ?? 0,
            ];
        }

        $nullReg = $registeredByUserFaction['__null__'] ?? 0;
        $otherVal = $validatedByCharacterFaction['__other__'] ?? 0;
        if ($nullReg > 0 || $otherVal > 0) {
            $rows[] = [
                'label' => 'Non renseigné / autre',
                'hint' => 'Inscrits : ni profil ni personnage principal avec faction reconnue. Principaux validés : fiche sans faction ou valeur inconnue.',
                'registered' => $nullReg,
                'validated_mains' => $otherVal,
                'pending_validations' => 0,
            ];
        }

        return $rows;
    }

    #[Route('/orga/characters', name: 'app_orga_characters')]
    public function characters(Request $request): Response
    {
        /** @var User|null $user */
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $where = ['validationType' => ValidationType::EN_COURS];
        $characters = $this->entityManager->getRepository(Character::class)->findBy($where);
        if ($user->getFaction()) {
            $characters = array_filter($characters, function (Character $character) use ($user) {
                return $character->getFaction() == $user->getFaction()->value && $character->getUser()->getFaction() == null
                    || $character->getUser()->getFaction() == $user->getFaction();
            });
        }
        return $this->render('orga/characters.html.twig', [
            'title' => 'Personnages en cours de validation',
            'breadcrumb' => [
                '/orga' => 'Organisation',
                '/orga/characters' => 'Gestion des personnages',
            ],
            'characters' => $characters
        ]);
    }

    #[Route('/orga/all_characters', name: 'app_orga_all_characters')]
    public function allCharacters(): Response
    {
        return $this->render('orga/characters.html.twig', [
            'title' => 'Tous les personnages',
            'breadcrumb' => ['/orga' => 'Organisation', '/orga/all_characters' => 'Tous les personnages'],
            'characters' => $this->entityManager->getRepository(Character::class)->findAll()
        ]);
    }

    #[Route('/orga/players', name: 'app_orga_players')]
    public function players(): Response
    {
        $players = $this->entityManager->getRepository(User::class)
            ->createQueryBuilder('u')
            ->leftJoin('u.registrations', 'r')->addSelect('r')
            ->leftJoin('u.characters', 'c')->addSelect('c')
            ->orderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('orga/players.html.twig', [
            'breadcrumb' => ['/orga' => 'Organisation', '/orga/players' => 'Liste des joueureuses'],
            'players' => $players
        ]);
    }

    #[Route('/orga/player/{id}', name: 'app_orga_player')]
    public function player(User $player): Response
    {
        return $this->render('orga/player.html.twig', [
            'user' => $player,
            'eventTypes' => EventType::getChoices(EventType::STATUS_OPEN),
            'breadcrumb' => ['/orga' => 'Organisation', '/orga/players' => 'Liste des joueureuses', '/orga/player/' . $player->getId() => $player->getFullName()],
            'factions' => FactionType::getChoices(),
        ]);
    }

    #[Route('/api/character/{id}/validate', name: 'api_character_validate', methods: ['POST'])]
    public function validateCharacter(Character $character): JsonResponse
    {
        try {
            $this->characterService->validateCharacter($character);
            $this->emailService->sendCharacterValidationEmail($character, 'validated');
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Une erreur est survenue lors de la validation du personnage.'], 500);
        }
    }

    #[Route('/api/character/{id}/reject', name: 'api_character_reject', methods: ['POST'])]
    public function rejectCharacter(Character $character): JsonResponse
    {
        try {
            $this->characterService->rejectCharacter($character);
            $this->emailService->sendCharacterValidationEmail($character, 'rejected');
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Une erreur est survenue lors du rejet du personnage.'], 500);
        }
    }

    #[Route('/orga/character/{id}/reopen-validation', name: 'app_orga_character_reopen_validation', methods: ['POST'])]
    public function reopenValidationWorkflow(Character $character): JsonResponse
    {
        $actor = $this->getUser();
        if (!$actor instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié.'], 401);
        }

        try {
            $result = $this->characterService->reopenValidationWorkflowForStaff($character, $actor);
            $this->emailService->sendCharacterValidationEmail($character, 'reopened');

            return $this->json([
                'success' => true,
                'previousValidationType' => $result['previousValidationType'],
            ]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/orga/character/{id}/edit', name: 'app_orga_character_edit')]
    public function editCharacter(Character $character): Response
    {
        return $this->render('orga/character_edit.html.twig', [
            'character' => $character,
            'navRelative' => false,
            'factionChoices' => FactionType::getChoices(),
            'breadcrumb' => [
                $this->generateUrl('app_orga_characters') => 'Liste des personnages',
                // Libellé + partie en gras fournis séparément : l'échappement est fait par le template
                ['label' => 'Fiche personnage :', 'strong' => $character->getName()],
            ],
        ]);
    }

    #[Route('/orga/character/{id}/faction-class/preview', name: 'app_orga_character_faction_class_preview', methods: ['POST'])]
    public function previewFactionClassChange(Character $character, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $parse = $this->parseFactionClassRequestPayload($data);
        if ($parse['error'] !== null) {
            return $this->json(['error' => $parse['error']], 400);
        }
        /** @var FactionType $faction */
        $faction = $parse['faction'];
        /** @var ClassType $class */
        $class = $parse['class'];

        $actor = $this->getUser();
        if (!$actor instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié.'], 401);
        }

        try {
            $preview = $this->characterService->previewFactionClassChangeForStaff($character, $faction, $class, $actor);

            return $this->json(array_merge(['success' => true], $preview));
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/orga/character/{id}/faction-class', name: 'app_orga_character_faction_class', methods: ['POST'])]
    public function applyFactionClassChange(Character $character, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $parse = $this->parseFactionClassRequestPayload($data);
        if ($parse['error'] !== null) {
            return $this->json(['error' => $parse['error']], 400);
        }
        /** @var FactionType $faction */
        $faction = $parse['faction'];
        /** @var ClassType $class */
        $class = $parse['class'];

        $actor = $this->getUser();
        if (!$actor instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié.'], 401);
        }

        try {
            $result = $this->characterService->changeFactionAndClassForStaff($character, $faction, $class, $actor);

            return $this->json(array_merge(['success' => true], $result));
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    /**
     * @return array{error: ?string, faction: ?FactionType, class: ?ClassType}
     */
    private function parseFactionClassRequestPayload(array $data): array
    {
        $factionRaw = $data['faction'] ?? null;
        $classRaw = $data['class'] ?? null;
        if (!\is_string($factionRaw) || $factionRaw === '') {
            return ['error' => 'Le champ « faction » est obligatoire (valeur d\'enum, ex. Nomads).', 'faction' => null, 'class' => null];
        }
        if (!\is_string($classRaw) || $classRaw === '') {
            return ['error' => 'Le champ « class » est obligatoire (valeur d\'enum, ex. Runners).', 'faction' => null, 'class' => null];
        }

        $faction = FactionType::tryFrom($factionRaw);
        if ($faction === null) {
            return ['error' => sprintf('Faction inconnue : « %s ».', $factionRaw), 'faction' => null, 'class' => null];
        }

        $class = ClassType::tryFrom($classRaw);
        if ($class === null) {
            return ['error' => sprintf('Classe inconnue : « %s ».', $classRaw), 'faction' => null, 'class' => null];
        }

        return ['error' => null, 'faction' => $faction, 'class' => $class];
    }

    #[Route('/orga/character/{id}/type', name: 'app_orga_character_type', methods: ['POST'])]
    public function changeCharacterType(Character $character, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $typeRaw = $data['type'] ?? null;
        if (!\is_string($typeRaw) || $typeRaw === '') {
            return $this->json(['error' => 'Le champ « type » est obligatoire (valeurs acceptées : Main, Secondary, Draft).'], 400);
        }

        $newType = CharacterType::tryFrom($typeRaw);
        if ($newType === null) {
            return $this->json([
                'error' => sprintf('Type inconnu : « %s ». Utilisez Main, Secondary ou Draft.', $typeRaw),
            ], 400);
        }

        $actor = $this->getUser();
        if (!$actor instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié.'], 401);
        }

        try {
            $result = $this->characterService->changeCharacterTypeForStaff($character, $newType, $actor);

            return $this->json(array_merge(['success' => true], $result));
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/contact_player', name: 'api_contact_player', methods: ['POST'])]
    public function contactPlayer(
        #[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] ContactPlayerPayload $payload,
        RateLimiterFactoryInterface $contactPlayerLimiter
    ): JsonResponse {
        // Limite d'envois par orga : évite qu'un compte (ou un jeton volé) serve de relais de spam.
        $limit = $contactPlayerLimiter->create((string) $this->getUser()?->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyRequests($limit);
        }

        try {
            $user = $this->entityManager->getRepository(User::class)->find((int) $payload->userIdOrNull());
            if (!$user) {
                throw new UserFacingException('Utilisateur non trouvé');
            }

            $this->emailService->sendContactEmail($user, (string) $payload->title, (string) $payload->message, $this->getUser());

            return new JsonResponse(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500, ['success' => false]);
        }
    }

    #[Route('/api/create_character', name: 'app_orga_character_create', methods: ['POST'])]
    public function createCharacter(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] CreateCharacterPayload $payload): JsonResponse
    {
        try {
            $dto = new CreateCharacterDTO();
            $dto->setCharacterName((string) $payload->character_name);
            $dto->setFaction((string) $payload->faction);
            $dto->setClass(ClassType::from((string) $payload->class));
            $dto->setUserId((int) $payload->userIdOrNull());
            $dto->setBackground($payload->background);

            $user = $this->entityManager->getRepository(User::class)->find($dto->getUserId());
            if (!$user) {
                throw new UserFacingException('Utilisateur non trouvé');
            }

            $this->characterService->createCharacter($dto, $user, true);

            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 500);
        }
    }

    #[Route('/api/character/asset/{characterAssetId}/delete', name: 'api_character_asset_delete', methods: ['POST'])]
    public function deleteAsset(Request $request, $characterAssetId): JsonResponse
    {
        try {
            $characterAsset = $this->entityManager->getRepository(CharacterAsset::class)->find($characterAssetId);
            if (!$characterAsset) {
                return $this->json(['error' => 'Asset non trouvé'], 400);
            }
            $this->characterService->deleteAsset($characterAsset->getCharacter(), $characterAssetId);
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/asset/add', name: 'api_character_asset_add', methods: ['POST'])]
    public function addAsset(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] AssetAddPayload $payload, Character $character): JsonResponse
    {
        try {
            $this->characterService->addAsset($character, $payload->toServiceArray(), true);
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/skill/edit', name: 'api_character_skill_edit', methods: ['POST'])]
    public function editSkill(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] SkillEditPayload $payload, Character $character): JsonResponse
    {
        try {
            $skill = $this->entityManager->getRepository(Skill::class)->find((int) $payload->skillIdOrNull());
            if (!$skill) {
                return $this->json(['error' => 'Compétence non trouvée'], 400);
            }
            $this->characterService->editSkill($character, $skill, $payload->costValue(), (string) $payload->note, (string) $payload->noteOrga);
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/gear/edit', name: 'api_character_gear_edit', methods: ['POST'])]
    public function editGear(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] GearEditPayload $payload, Character $character): JsonResponse
    {
        try {
            $this->characterService->editGear($character, (int) $payload->possessionIdOrNull(), $payload->costValue(), (string) $payload->note, (string) $payload->noteOrga);
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/character/{id}/assets', name: 'api_character_available_assets', methods: ['GET'])]
    public function getAvailableAssets(Character $character): JsonResponse
    {
        $assetsInCatalog = $this->entityManager->getRepository(Asset::class)->findBy(['is_catalog' => true]);
        $availableAssets = [];
        foreach ($assetsInCatalog as $asset) {
            $availableAssets[] = [
                'id' => $asset->getId(),
                'label' => $asset->getLabel(),
                'description' => $asset->getDescription(),
                'short' => $asset->getShort(),
                'type' => $asset->getType(),
                'baseNote' => $asset->getBaseNote(),
                'baseNoteOrga' => $asset->getBaseNoteOrga(),
            ];
        }
        usort($availableAssets, function ($a, $b) {
            return strcmp($a['label'], $b['label']);
        });
        return $this->json(['success' => true, 'assets' => $availableAssets]);
    }

    #[Route('/api/character/{id}/asset/edit', name: 'api_character_asset_edit', methods: ['POST'])]
    public function editAsset(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] AssetEditPayload $payload, Character $character): JsonResponse
    {
        try {
            $this->characterService->editAsset($character, (int) $payload->characterAssetIdOrNull(), $payload->toServiceArray());
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/api/mode-checkin', name: 'api_mode_checkin', methods: ['POST'])]
    public function modeCheckin(#[MapRequestPayload(acceptFormat: 'json', validationFailedStatusCode: 400)] ModeCheckinPayload $payload): JsonResponse
    {
        try {
            $user = $this->getUser();
            /** @var User $user */
            $user->setModeCheckin((bool) $payload->modeCheckin);
            $this->entityManager->flush();
            return $this->json(['success' => true]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du changement de mode check-in', ['exception' => $e]);
            return $this->jsonError($e, 400);
        }
    }

    #[Route('/orga/check-in/{id}', name: 'orga_checkin', methods: ['GET'])]
    public function checkIn(Character $character): Response
    {
        return $this->render('orga/checkin.html.twig', [
            'character' => $character,
        ]);
    }
}
