<?php

namespace App\Tests\Functional;

use App\Entity\Character;
use App\Entity\CharacterType;
use App\Entity\User;
use App\Entity\ValidationType;

/**
 * Accès aux personnages : un joueur ne doit ni lire ni modifier les personnages d'un autre joueur (IDOR),
 * et les redirections `/characters/main` et `/characters/{id}/check` ne doivent rien révéler ni ouvrir d'accès.
 */
class CharacterAccessTest extends DatabaseWebTestCase
{
    private User $owner;
    private User $intruder;
    private Character $character;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createPlayer('proprietaire@example.test');
        $this->intruder = $this->createPlayer('intrus@example.test');
        $this->character = $this->createCharacter($this->owner, 'Perso protégé', CharacterType::MAIN);
    }

    private function characterUrl(string $suffix): string
    {
        return '/characters/'.$this->character->getId().$suffix;
    }

    private function apiUrl(string $suffix): string
    {
        return '/characters/api/character/'.$this->character->getId().$suffix;
    }

    // --- Pages de l'application -------------------------------------------------------------

    public function testOwnerCanOpenItsCharacterSheet(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', $this->characterUrl('/edit'));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Perso protégé');
    }

    public function testAnotherPlayerCannotOpenTheCharacterSheet(): void
    {
        $this->client->loginUser($this->intruder);
        $this->client->request('GET', $this->characterUrl('/edit'));

        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('Perso protégé', (string) $this->client->getResponse()->getContent());
    }

    public function testOrgaMustUseTheOrgaSheetNotThePlayerSheet(): void
    {
        $this->client->loginUser($this->createOrga());
        $this->client->request('GET', $this->characterUrl('/edit'));

        self::assertResponseStatusCodeSame(403);
    }

    public function testOrgaCanOpenTheOrgaSheet(): void
    {
        $this->client->loginUser($this->createOrga());
        $this->client->request('GET', '/orga/character/'.$this->character->getId().'/edit');

        self::assertResponseIsSuccessful();
    }

    public function testPlayerCannotOpenOrgaSheetOfItsOwnCharacter(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/orga/character/'.$this->character->getId().'/edit');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnknownCharacterIsNotFound(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/characters/999999/check');

        self::assertResponseStatusCodeSame(404);
    }

    // --- /characters/main et /characters/{id}/check ----------------------------------------------

    public function testMainRedirectsToTheCallersOwnMainCharacterOnly(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/characters/main');
        self::assertResponseRedirects($this->characterUrl('/edit'));

        // Un autre joueur sans personnage principal n'est pas redirigé vers celui d'autrui.
        $this->client->loginUser($this->intruder);
        $this->client->request('GET', '/characters/main');
        self::assertResponseRedirects('/characters/');
    }

    public function testCheckRedirectsPlayersToThePlayerSheetWhichStaysProtected(): void
    {
        $this->client->loginUser($this->intruder);
        $this->client->request('GET', $this->characterUrl('/check'));
        self::assertResponseRedirects($this->characterUrl('/edit'));

        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(403);
    }

    public function testCheckRedirectsOrgaToTheOrgaSheet(): void
    {
        $this->client->loginUser($this->createOrga());
        $this->client->request('GET', $this->characterUrl('/check'));

        self::assertResponseRedirects('/orga/character/'.$this->character->getId().'/edit');
    }

    // --- /characters/api/classes/{faction} --------------------------------------------------------

    public function testClassesByFactionReturnsJsonForPlayers(): void
    {
        $this->client->loginUser($this->intruder);
        $this->client->request('GET', '/characters/api/classes/Nomads');

        self::assertResponseIsSuccessful();
        self::assertJson((string) $this->client->getResponse()->getContent());
    }

    public function testClassesByFactionRejectsUnknownFaction(): void
    {
        $this->client->loginUser($this->intruder);
        $this->client->request('GET', '/characters/api/classes/Inconnue');

        self::assertResponseStatusCodeSame(404);
    }

    // --- IDOR : modifications interdites sur le personnage d'autrui -------------------------------

    public function testAnotherPlayerCannotDeleteTheCharacter(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->characterUrl('/delete'));

        $this->assertDenied();
        self::assertNotNull($this->reload($this->character), 'Le personnage a été supprimé par un autre joueur.');
    }

    public function testAnotherPlayerCannotArchiveTheCharacter(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->characterUrl('/archive'));

        $this->assertDenied();
        self::assertSame(CharacterType::MAIN, $this->reload($this->character)->getType());
    }

    public function testAnotherPlayerCannotPromoteTheCharacter(): void
    {
        $secondary = $this->createCharacter($this->owner, 'Reroll', CharacterType::SECONDARY);
        $this->owner->setRoles(['ROLE_USER']);
        $this->character->setType(CharacterType::ARCHIVED);
        $this->em->flush();

        $this->client->loginUser($this->intruder);
        $this->request('POST', '/characters/'.$secondary->getId().'/promote-main');

        $this->assertDenied();
        self::assertSame(CharacterType::SECONDARY, $this->reload($secondary)->getType());
    }

    public function testAnotherPlayerCannotSetTheCharacterType(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->characterUrl('/set-type/secondary'));

        $this->assertDenied();
        self::assertSame(CharacterType::MAIN, $this->reload($this->character)->getType());
    }

    public function testAnotherPlayerCannotSubmitTheCharacter(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->characterUrl('/submit'));

        $this->assertDenied();
        self::assertSame(ValidationType::NON_VALIDE, $this->reload($this->character)->getValidationType());
    }

    public function testAnotherPlayerCannotRenameTheCharacter(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->apiUrl('/name/update'), ['name' => 'Piraté']);

        $this->assertDenied();
        self::assertSame('Perso protégé', $this->reload($this->character)->getName());
    }

    public function testAnotherPlayerCannotChangeTheBackground(): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->apiUrl('/background'), ['background' => '<p>piraté</p>']);

        $this->assertDenied();
        self::assertSame('Background', $this->reload($this->character)->getBackground());
    }

    /**
     * @dataProvider mutatingCharacterApis
     *
     * @param array<string, mixed> $payload
     */
    public function testAnotherPlayerCannotUseCharacterApis(string $suffix, array $payload): void
    {
        $this->client->loginUser($this->intruder);
        $this->request('POST', $this->apiUrl($suffix), $payload);

        $this->assertDenied();
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function mutatingCharacterApis(): iterable
    {
        yield 'skill/add' => ['/skill/add', ['skillId' => 1]];
        yield 'skill/delete' => ['/skill/delete', ['skillId' => 1]];
        yield 'skill/xp/add' => ['/skill/xp/add', ['skillId' => 1, 'xp' => 1]];
        yield 'skill/xp/remove' => ['/skill/xp/remove', ['skillId' => 1, 'xp' => 1]];
        yield 'gear/add' => ['/gear/add', ['gearId' => 1]];
        yield 'gear/delete' => ['/gear/delete', ['possessionId' => 1]];
        yield 'gear/xp/add' => ['/gear/xp/add', ['possessionId' => 1, 'xp' => 1]];
        yield 'gear/xp/remove' => ['/gear/xp/remove', ['possessionId' => 1, 'xp' => 1]];
    }

    public function testOwnerCanRenameItsCharacter(): void
    {
        $this->client->loginUser($this->owner);
        $this->request('POST', $this->apiUrl('/name/update'), ['name' => 'Nouveau nom']);

        self::assertResponseIsSuccessful();
        self::assertSame('Nouveau nom', $this->reload($this->character)->getName());
    }

    public function testOrgaCanRenameAnyCharacter(): void
    {
        $this->client->loginUser($this->createOrga());
        $this->request('POST', $this->apiUrl('/name/update'), ['name' => 'Renommé par un orga']);

        self::assertResponseIsSuccessful();
        self::assertSame('Renommé par un orga', $this->reload($this->character)->getName());
    }

    // --- Lecture : listes et PDF -----------------------------------------------------------------

    public function testCharacterListOnlyShowsOwnCharacters(): void
    {
        $this->createCharacter($this->intruder, 'Perso de l\'intrus', CharacterType::MAIN);

        $this->client->loginUser($this->intruder);
        $this->client->request('GET', '/characters/');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Perso de l&#039;intrus', $html);
        self::assertStringNotContainsString('Perso protégé', $html);
    }

    public function testPdfOfAnotherPlayersCharacterIsForbidden(): void
    {
        $this->character->setValidationType(ValidationType::VALIDE);
        $this->em->flush();

        $this->client->loginUser($this->intruder);
        $this->client->request('GET', '/pdf/'.$this->character->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testPdfOfAnUnvalidatedCharacterIsForbiddenEvenForItsOwner(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/pdf/'.$this->character->getId());

        self::assertResponseStatusCodeSame(403);
    }

    // ---------------------------------------------------------------------------------------------

    /** L'action est refusée : 403, ou 400/404 avec un message d'erreur JSON, jamais un succès. */
    private function assertDenied(): void
    {
        $response = $this->client->getResponse();

        self::assertContains($response->getStatusCode(), [400, 403, 404], 'Statut inattendu : '.$response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        if (is_array($payload)) {
            self::assertArrayNotHasKey('success', $payload, 'La réponse annonce un succès.');
        }
    }
}
