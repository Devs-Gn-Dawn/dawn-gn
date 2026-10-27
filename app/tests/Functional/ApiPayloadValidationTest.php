<?php

namespace App\Tests\Functional;

/**
 * Validation des corps JSON des routes API : un corps vide, cassé, du mauvais type ou invalide doit
 * toujours donner une erreur 4xx JSON propre (jamais un 500 / TypeError ni une page HTML).
 */
class ApiPayloadValidationTest extends DatabaseWebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function payloadRoutes(): iterable
    {
        yield 'création utilisateur' => ['/api/user/create'];
        yield 'modification utilisateur' => ['/api/user/{u}/update'];
        yield 'filtre utilisateurs' => ['/api/user/filter'];
        yield 'envoi invitation' => ['/api/send-invite'];
        yield 'contact joueur' => ['/api/contact_player'];
        yield 'création personnage orga' => ['/api/create_character'];
        yield 'ajout asset' => ['/api/character/{c}/asset/add'];
        yield 'ajout compétence' => ['/characters/api/character/{c}/skill/add'];
        yield 'ajout équipement' => ['/characters/api/character/{c}/gear/add'];
        yield 'contact public' => ['/api/contact'];
    }

    /**
     * Le filtre d'utilisateurs n'a que des champs facultatifs : un corps sans champ reconnu y est un filtre vide.
     *
     * @return iterable<string, array{string}>
     */
    public static function routesWithRequiredFields(): iterable
    {
        foreach (self::payloadRoutes() as $name => $args) {
            if ('/api/user/filter' !== $args[0]) {
                yield $name => $args;
            }
        }
    }

    private function url(string $template, int $userId, int $characterId): string
    {
        return str_replace(['{u}', '{c}'], [(string) $userId, (string) $characterId], $template);
    }

    private function loginAsAdminWithTargets(): array
    {
        $admin = $this->createAdmin();
        $target = $this->createPlayer('cible@example.test');
        $character = $this->createCharacter($target);
        $this->client->loginUser($admin);

        return [$target->getId(), $character->getId()];
    }

    /**
     * @dataProvider payloadRoutes
     */
    public function testEmptyBodyGivesCleanJson400(string $route): void
    {
        [$userId, $characterId] = $this->loginAsAdminWithTargets();
        $this->requestRaw('POST', $this->url($route, $userId, $characterId), '');

        self::assertResponseStatusCodeSame(400);
        $data = $this->jsonResponse();
        self::assertFalse($data['success'] ?? false);
        self::assertNotEmpty($data['error']);
    }

    /**
     * @dataProvider payloadRoutes
     */
    public function testBrokenJsonGivesCleanJson400(string $route): void
    {
        [$userId, $characterId] = $this->loginAsAdminWithTargets();
        $this->requestRaw('POST', $this->url($route, $userId, $characterId), '{"name": ');

        self::assertResponseStatusCodeSame(400);
        self::assertNotEmpty($this->jsonResponse()['error']);
    }

    /**
     * @dataProvider routesWithRequiredFields
     */
    public function testNonObjectJsonGivesCleanJson400(string $route): void
    {
        [$userId, $characterId] = $this->loginAsAdminWithTargets();
        $this->requestRaw('POST', $this->url($route, $userId, $characterId), '"texte"');

        self::assertResponseStatusCodeSame(400);
        self::assertNotEmpty($this->jsonResponse()['error']);
    }

    /**
     * @dataProvider payloadRoutes
     */
    public function testWrongContentTypeIsRejectedWith415Json(string $route): void
    {
        [$userId, $characterId] = $this->loginAsAdminWithTargets();
        $this->requestRaw('POST', $this->url($route, $userId, $characterId), 'name=x', 'application/x-www-form-urlencoded');

        self::assertResponseStatusCodeSame(415);
        self::assertNotEmpty($this->jsonResponse()['error']);
    }

    /**
     * @dataProvider payloadRoutes
     */
    public function testEmptyObjectIsRejectedWithValidationErrors(string $route): void
    {
        [$userId, $characterId] = $this->loginAsAdminWithTargets();
        $this->request('POST', $this->url($route, $userId, $characterId), []);

        $status = $this->client->getResponse()->getStatusCode();
        // /api/user/filter accepte un filtre vide ; toutes les autres routes exigent des champs.
        if ('/api/user/filter' === $route) {
            self::assertSame(200, $status);

            return;
        }
        self::assertSame(400, $status, (string) $this->client->getResponse()->getContent());
        $data = $this->jsonResponse();
        self::assertFalse($data['success']);
        self::assertNotEmpty($data['error']);
    }

    public function testWrongFieldTypesAreRejectedNotFatal(): void
    {
        $this->loginAsAdminWithTargets();
        $this->request('POST', '/api/user/create', [
            'name' => ['tableau'], 'firstname' => 12, 'email' => true, 'roles' => 'ROLE_ADMIN', 'password' => ['x'],
        ]);

        self::assertResponseStatusCodeSame(400);
        self::assertNotEmpty($this->jsonResponse()['error']);
    }

    public function testErrorsAreKeyedByField(): void
    {
        $this->loginAsAdminWithTargets();
        $this->request('POST', '/api/user/create', ['name' => 'N', 'firstname' => 'P', 'email' => 'pas-un-email', 'roles' => ['ROLE_USER'], 'password' => 'Tr0ub4dor&3-longpass']);

        self::assertResponseStatusCodeSame(400);
        $errors = $this->jsonResponse()['errors'];
        self::assertArrayHasKey('email', $errors);
        self::assertArrayNotHasKey('password', $errors);
    }

    public function testControllerErrorsDoNotLeakInternalDetails(): void
    {
        $this->loginAsAdminWithTargets();
        $this->requestRaw('POST', '/api/user/create', '{"name": ');

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Symfony\\', $content);
        self::assertStringNotContainsString('.php', $content);
    }
}
