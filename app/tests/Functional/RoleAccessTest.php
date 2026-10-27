<?php

namespace App\Tests\Functional;

use App\Entity\User;

/**
 * Contrôle d'accès par rôle : anonyme, joueur (ROLE_USER), orga (ROLE_ORGA), admin (ROLE_ADMIN).
 *
 * Les URL contenant `{c}` ou `{u}` sont remplacées par l'id d'un personnage / d'un utilisateur
 * réellement créé (les ParamConverters répondent 404 avant le contrôle d'accès pour un id inconnu).
 */
class RoleAccessTest extends DatabaseWebTestCase
{
    /** Routes réservées aux admins (ROLE_ADMIN). [méthode, url] */
    private const ADMIN_ROUTES = [
        ['GET', '/admin'],
        ['GET', '/admin/users'],
        ['GET', '/admin/send-invite'],
        ['GET', '/admin/add-participation'],
        ['GET', '/admin/add-participation/existing-events'],
        ['GET', '/admin/import-tickets'],
        ['GET', '/admin/place-pj-faction-sync'],
        ['POST', '/api/user/create'],
        ['POST', '/api/user/{u}/update'],
        ['POST', '/api/user/{u}/delete'],
        ['DELETE', '/api/user/{u}/delete'],
        ['POST', '/api/user/filter'],
        ['POST', '/api/send-invite'],
    ];

    /** Routes réservées aux orgas (ROLE_ORGA, dont les admins par hiérarchie). */
    private const ORGA_ROUTES = [
        ['GET', '/orga'],
        ['GET', '/orga/characters'],
        ['GET', '/orga/all_characters'],
        ['GET', '/orga/players'],
        ['GET', '/orga/player/{u}'],
        ['GET', '/orga/character/{c}/edit'],
        ['GET', '/orga/check-in/{c}'],
        ['POST', '/orga/character/{c}/reopen-validation'],
        ['POST', '/orga/character/{c}/faction-class/preview'],
        ['POST', '/orga/character/{c}/faction-class'],
        ['POST', '/orga/character/{c}/type'],
        ['POST', '/api/character/{c}/validate'],
        ['POST', '/api/character/{c}/reject'],
        ['POST', '/api/contact_player'],
        ['POST', '/api/create_character'],
        ['POST', '/api/character/asset/1/delete'],
        ['POST', '/api/character/{c}/asset/add'],
        ['POST', '/api/character/{c}/asset/edit'],
        ['POST', '/api/character/{c}/skill/edit'],
        ['POST', '/api/character/{c}/gear/edit'],
        ['GET', '/api/character/{c}/assets'],
        ['POST', '/api/mode-checkin'],
    ];

    /** Routes réservées aux utilisateurs connectés (hors anonymes). */
    private const AUTHENTICATED_ROUTES = [
        ['GET', '/characters/'],
        ['GET', '/characters/new'],
        ['GET', '/characters/main'],
        ['GET', '/characters/{c}/check'],
        ['GET', '/characters/{c}/edit'],
        ['GET', '/characters/api/classes/Nomads'],
        ['POST', '/characters/{c}/delete'],
        ['POST', '/characters/{c}/archive'],
        ['POST', '/characters/{c}/promote-main'],
        ['POST', '/characters/{c}/submit'],
        ['POST', '/characters/{c}/set-type/main'],
        ['GET', '/characters/api/character/{c}/background'],
        ['GET', '/characters/api/character/{c}/available-skills'],
        ['GET', '/characters/api/character/{c}/available-gear'],
        ['POST', '/characters/api/character/{c}/skill/add'],
        ['POST', '/characters/api/character/{c}/name/update'],
        ['GET', '/account'],
        ['POST', '/api/allergy/add'],
        ['POST', '/api/note/add'],
        ['POST', '/account/emergency-contact/add'],
        ['POST', '/account/registration/add'],
        ['GET', '/pdf/{c}'],
        ['GET', '/dashboard'],
    ];

    /** @var array{c: int, u: int} */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->createPlayer('proprietaire@example.test');
        $character = $this->createCharacter($owner, 'Perso du proprietaire');
        $this->ids = ['c' => (int) $character->getId(), 'u' => (int) $owner->getId()];
    }

    private function url(string $template): string
    {
        return str_replace(['{c}', '{u}'], [(string) $this->ids['c'], (string) $this->ids['u']], $template);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function protectedRoutes(): iterable
    {
        foreach ([...self::ADMIN_ROUTES, ...self::ORGA_ROUTES, ...self::AUTHENTICATED_ROUTES] as [$method, $url]) {
            yield "$method $url" => [$method, $url];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function adminAndOrgaRoutes(): iterable
    {
        foreach ([...self::ADMIN_ROUTES, ...self::ORGA_ROUTES] as [$method, $url]) {
            yield "$method $url" => [$method, $url];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function adminRoutes(): iterable
    {
        foreach (self::ADMIN_ROUTES as [$method, $url]) {
            yield "$method $url" => [$method, $url];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function adminRoutesWithoutDeletion(): iterable
    {
        foreach (self::ADMIN_ROUTES as [$method, $url]) {
            if (!str_contains($url, '/delete')) {
                yield "$method $url" => [$method, $url];
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function orgaRoutes(): iterable
    {
        foreach (self::ORGA_ROUTES as [$method, $url]) {
            yield "$method $url" => [$method, $url];
        }
    }

    /**
     * @dataProvider protectedRoutes
     */
    public function testAnonymousIsRedirectedToLogin(string $method, string $url): void
    {
        $this->client->request($method, $this->url($url));

        $this->assertRedirectsToLogin();
    }

    /**
     * @dataProvider adminAndOrgaRoutes
     */
    public function testPlayerIsForbiddenOnAdminAndOrgaRoutes(string $method, string $url): void
    {
        $this->client->loginUser($this->createPlayer());
        $this->client->request($method, $this->url($url));

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @dataProvider adminRoutes
     */
    public function testOrgaIsForbiddenOnAdminRoutes(string $method, string $url): void
    {
        $this->client->loginUser($this->createOrga());
        $this->client->request($method, $this->url($url));

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @dataProvider orgaRoutes
     */
    public function testOrgaCanReachOrgaRoutes(string $method, string $url): void
    {
        $this->client->loginUser($this->createOrga());
        $this->client->request($method, $this->url($url));

        $this->assertAuthorized();
    }

    /**
     * @dataProvider orgaRoutes
     */
    public function testAdminCanReachOrgaRoutes(string $method, string $url): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->client->request($method, $this->url($url));

        $this->assertAuthorized();
    }

    /**
     * On ne vérifie ici que l'accès (ni 403, ni redirection vers /login) : les actions à effet de bord
     * sont appelées sans corps, le statut métier (400, 200…) n'est pas l'objet de ce test.
     * Les routes de suppression d'utilisateur sont exclues (testées plus bas).
     *
     * @dataProvider adminRoutesWithoutDeletion
     */
    public function testAdminCanReachAdminRoutes(string $method, string $url): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->client->request($method, $this->url($url));

        $this->assertAuthorized();
    }

    public function testAdminCanDeleteAnotherUser(): void
    {
        $this->client->loginUser($this->createAdmin());
        // Le contexte d'identité contient des collections non rafraîchies : on repart d'un état propre.
        $this->em->clear();
        $this->client->request('POST', '/api/user/'.$this->ids['u'].'/delete');

        self::assertResponseIsSuccessful();
        self::assertNull($this->em->find(User::class, $this->ids['u']));
    }

    public function testPlayerCanReachItsOwnPages(): void
    {
        $player = $this->createPlayer();
        $this->client->loginUser($player);

        foreach (['/characters/', '/characters/new', '/account', '/dashboard'] as $url) {
            $this->client->request('GET', $url);
            $this->assertAuthorized($url);
        }
    }

    public function testRoutesRejectUnknownIdsWithoutLeakingForbiddenContent(): void
    {
        // Un joueur ne doit pas pouvoir distinguer « inexistant » de « interdit » sur les routes orga/admin
        // au point de les atteindre : l'id inconnu renvoie 404 (ParamConverter), jamais 200.
        $this->client->loginUser($this->createPlayer());
        $this->client->request('GET', '/orga/player/999999');

        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404]);
    }

    /**
     * Accès autorisé : ni 401/403, ni redirection vers /login. Une page (GET) doit en plus se rendre
     * sans erreur serveur ; les actions POST appelées sans corps ne sont pas jugées sur leur statut métier.
     */
    private function assertAuthorized(string $context = ''): void
    {
        $request = $this->client->getRequest();
        $response = $this->client->getResponse();
        $status = $response->getStatusCode();
        $location = (string) $response->headers->get('Location');

        self::assertNotSame(403, $status, "Accès refusé à tort. $context");
        self::assertNotSame(401, $status, "Non authentifié à tort. $context");
        self::assertFalse(
            $response->isRedirect() && str_ends_with($location, '/login'),
            "Redirection vers /login à tort. $context"
        );
        if ('GET' === $request->getMethod()) {
            self::assertLessThan(500, $status, "La page répond par une erreur serveur. $context");
        }
    }
}
