<?php

namespace App\Tests\Functional;

use App\Entity\CharacterAsset;
use App\Entity\Possession;
use App\Entity\SkillLearned;
use App\Entity\User;

/**
 * Propriété des données : catalogues « disponibles » réservés au propriétaire du personnage ou à un orga,
 * et impossibilité d'agir sur une possession / un asset d'un AUTRE personnage en passant son identifiant (IDOR).
 */
class CharacterApiOwnershipTest extends DatabaseWebTestCase
{
    private User $owner;
    private User $intruder;
    private int $characterId;
    private int $otherCharacterId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createPlayer('proprietaire@example.test');
        $this->intruder = $this->createPlayer('intrus@example.test');
        $this->characterId = $this->createCharacter($this->owner, 'Perso A')->getId();
        $this->otherCharacterId = $this->createCharacter($this->intruder, 'Perso B')->getId();
        $this->createSkill();
        $this->createGear();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function catalogRoutes(): iterable
    {
        yield 'compétences disponibles' => ['available-skills'];
        yield 'équipements disponibles' => ['available-gear'];
    }

    /** @dataProvider catalogRoutes */
    public function testOwnerCanReadTheCatalog(string $route): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', "/characters/api/character/{$this->characterId}/$route");

        self::assertResponseIsSuccessful();
        self::assertNotEmpty(json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    /** @dataProvider catalogRoutes */
    public function testAnotherPlayerCannotReadTheCatalog(string $route): void
    {
        $this->client->loginUser($this->intruder);
        $this->client->request('GET', "/characters/api/character/{$this->characterId}/$route");

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->jsonResponse()['success'] ?? false);
    }

    /** @dataProvider catalogRoutes */
    public function testOrgaAndAdminCanReadTheCatalog(string $route): void
    {
        foreach ([$this->createOrga(), $this->createAdmin()] as $staff) {
            $this->client->loginUser($staff);
            $this->client->request('GET', "/characters/api/character/{$this->characterId}/$route");
            self::assertResponseIsSuccessful();
        }
    }

    /** @dataProvider catalogRoutes */
    public function testAnonymousIsRedirectedToLogin(string $route): void
    {
        $this->client->request('GET', "/characters/api/character/{$this->characterId}/$route");

        $this->assertRedirectsToLogin();
    }

    /** @dataProvider catalogRoutes */
    public function testCatalogOfAnUnknownCharacterIs404(string $route): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', "/characters/api/character/999999/$route");

        self::assertResponseStatusCodeSame(404);
    }

    // --- IDOR sur les possessions / assets ----------------------------------------------------------

    public function testPlayerCannotDeleteAGearOfAnotherCharacterThroughItsOwnCharacterUrl(): void
    {
        $possession = $this->giveGear($this->em->find(\App\Entity\Character::class, $this->otherCharacterId), $this->createGear('Arme de B'));
        $possessionId = $possession->getId();
        $this->client->loginUser($this->owner);

        $this->request('POST', "/characters/api/character/{$this->characterId}/gear/delete", ['possessionId' => (string) $possessionId]);

        self::assertResponseStatusCodeSame(400);
        $this->em->clear();
        self::assertNotNull($this->em->find(Possession::class, $possessionId));
    }

    public function testPlayerCanDeleteItsOwnUnlockedGear(): void
    {
        $possessionId = $this->giveGear($this->em->find(\App\Entity\Character::class, $this->characterId), $this->createGear('Arme de A'))->getId();
        $this->client->loginUser($this->owner);

        $this->request('POST', "/characters/api/character/{$this->characterId}/gear/delete", ['possessionId' => $possessionId]);

        self::assertResponseIsSuccessful();
        $this->em->clear();
        self::assertNull($this->em->find(Possession::class, $possessionId));
    }

    public function testPlayerCannotDeleteASkillOfAnotherCharacterThroughItsOwnCharacterUrl(): void
    {
        $learnedId = $this->giveSkill($this->em->find(\App\Entity\Character::class, $this->otherCharacterId), $this->createSkill('Compétence de B'))->getId();
        $learned = $this->em->find(SkillLearned::class, $learnedId);
        $skillId = $learned->getSkill()->getId();
        $this->client->loginUser($this->owner);

        $this->request('POST', "/characters/api/character/{$this->characterId}/skill/delete", ['skillId' => $skillId]);

        $this->em->clear();
        self::assertNotNull($this->em->find(SkillLearned::class, $learnedId));
    }

    public function testOrgaCannotEditAGearOfAnotherCharacterThroughAnotherCharacterUrl(): void
    {
        $possession = $this->giveGear($this->em->find(\App\Entity\Character::class, $this->otherCharacterId), $this->createGear('Arme de B'));
        $possessionId = $possession->getId();
        $this->client->loginUser($this->createOrga());

        $this->request('POST', "/api/character/{$this->characterId}/gear/edit", ['possessionId' => (string) $possessionId, 'cost' => '99', 'note' => 'piraté', 'noteOrga' => '']);

        self::assertResponseStatusCodeSame(400);
        $this->em->clear();
        self::assertSame(2, $this->em->find(Possession::class, $possessionId)->getCost());
    }

    public function testOrgaCannotEditAnAssetOfAnotherCharacterThroughAnotherCharacterUrl(): void
    {
        $owned = $this->giveAsset($this->em->find(\App\Entity\Character::class, $this->otherCharacterId), $this->createAsset());
        $ownedId = $owned->getId();
        $this->client->loginUser($this->createOrga());

        $this->request('POST', "/api/character/{$this->characterId}/asset/edit", ['characterAssetId' => (string) $ownedId, 'note' => 'piraté', 'noteOrga' => '', 'assetQuantity' => '1']);

        self::assertResponseStatusCodeSame(400);
        $this->em->clear();
        self::assertNotSame('piraté', $this->em->find(CharacterAsset::class, $ownedId)->getNote());
    }
}
