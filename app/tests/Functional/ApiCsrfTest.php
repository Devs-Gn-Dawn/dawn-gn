<?php

namespace App\Tests\Functional;

use App\Entity\Allergy;

/**
 * Protection CSRF commune : les requêtes qui modifient des données exigent un en-tête `X-CSRF-Token` valide.
 */
class ApiCsrfTest extends DatabaseWebTestCase
{
    public function testPostWithoutTokenIsForbidden(): void
    {
        $this->client->loginUser($this->createPlayer());
        $this->request('POST', '/api/allergy/add', ['name' => 'Arachides'], false);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em->getRepository(Allergy::class)->count([]));
    }

    public function testPostWithWrongTokenIsForbidden(): void
    {
        $this->client->loginUser($this->createPlayer());
        $this->request('POST', '/api/allergy/add', ['name' => 'Arachides'], 'jeton-invalide');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em->getRepository(Allergy::class)->count([]));
    }

    public function testPostWithTokenOfAnotherSessionIsForbidden(): void
    {
        $this->client->loginUser($this->createPlayer());
        $token = $this->fetchCsrfToken();

        // Un autre navigateur (autre session) ne peut pas réutiliser ce jeton.
        $this->client->getCookieJar()->clear();
        $this->client->loginUser($this->createPlayer('autre@example.test'));
        $this->request('POST', '/api/allergy/add', ['name' => 'x'], $token);

        self::assertResponseStatusCodeSame(403);
    }

    public function testPostWithValidTokenSucceeds(): void
    {
        $this->client->loginUser($this->createPlayer());
        $this->request('POST', '/api/allergy/add', ['name' => 'Arachides']);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->em->getRepository(Allergy::class)->count([]));
    }

    public function testCsrfErrorIsGenericJson(): void
    {
        $this->client->loginUser($this->createPlayer());
        $this->request('POST', '/api/allergy/add', ['name' => 'Arachides'], false);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($data['success']);
        self::assertStringContainsString('Jeton de sécurité', $data['error']);
    }

    /**
     * @dataProvider writeRoutes
     */
    public function testEveryWriteRouteRejectsRequestsWithoutToken(string $method, string $url): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->request($method, $url, [], false);

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function writeRoutes(): iterable
    {
        foreach ([
            ['POST', '/api/user/create'],
            ['POST', '/api/user/1/update'],
            ['DELETE', '/api/user/1/delete'],
            ['POST', '/api/send-invite'],
            ['POST', '/api/contact_player'],
            ['POST', '/api/create_character'],
            ['POST', '/api/mode-checkin'],
            ['POST', '/api/character/1/validate'],
            ['POST', '/characters/api/character/1/skill/add'],
            ['POST', '/characters/1/delete'],
            ['POST', '/account/profile/edit'],
            ['POST', '/account/login/edit'],
        ] as [$method, $url]) {
            yield "$method $url" => [$method, $url];
        }
    }

    public function testSafeMethodsDoNotNeedToken(): void
    {
        $this->client->loginUser($this->createPlayer());
        $this->client->request('GET', '/account');

        self::assertResponseIsSuccessful();
    }

    public function testPagesExposeTheTokenInAMetaTag(): void
    {
        $this->client->loginUser($this->createPlayer());
        $crawler = $this->client->request('GET', '/account');

        $meta = $crawler->filter('meta[name="csrf-token"]');
        self::assertCount(1, $meta);
        self::assertNotEmpty($meta->attr('content'));
        self::assertStringContainsString('X-CSRF-Token', (string) $this->client->getResponse()->getContent());
    }

    public function testFormFieldIsAcceptedForHtmlForms(): void
    {
        $token = $this->fetchCsrfToken();
        $this->client->request('POST', '/register', ['_csrf_token' => $token]);

        // Le jeton est accepté : on atteint le contrôleur (formulaire invalide, pas de 403).
        self::assertResponseIsSuccessful();
    }

    public function testRegisterFormWithoutTokenIsForbidden(): void
    {
        $this->client->request('POST', '/register', ['email' => 'a@example.test']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testPublicContactRouteRequiresToken(): void
    {
        $this->client->request('POST', '/api/contact', [], [], ['CONTENT_TYPE' => 'application/json'], '{"subject":"a","message":"b","email":"x@example.test"}');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLoginAndWebhookAreNotConcerned(): void
    {
        $this->client->request('POST', '/login', ['email' => 'inconnu@example.test', 'password' => 'x']);
        // Pas de 403 CSRF du subscriber : c'est le pare-feu qui traite (jeton `authenticate` manquant -> redirection).
        self::assertNotSame(403, $this->client->getResponse()->getStatusCode());

        $this->client->request('POST', '/webhook/helloasso', [], [], ['REMOTE_ADDR' => '203.0.113.10', 'CONTENT_TYPE' => 'application/json'], '{}');
        self::assertResponseStatusCodeSame(401);
    }
}
