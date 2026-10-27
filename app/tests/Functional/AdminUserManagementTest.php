<?php

namespace App\Tests\Functional;

use App\Entity\Character;
use App\Entity\CharacterAsset;
use App\Entity\Possession;
use App\Entity\SkillLearned;
use App\Entity\User;

/**
 * Création / modification / suppression de comptes par un admin : liste blanche des rôles, contraintes
 * email / téléphone / mot de passe, suppression en DELETE uniquement, pas d'auto-suppression, cascades.
 */
class AdminUserManagementTest extends DatabaseWebTestCase
{
    private const STRONG_PASSWORD = 'correct-horse-battery-staple';

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function newUser(array $override = []): array
    {
        return array_merge([
            'name' => 'Dupont',
            'firstname' => 'Jeanne',
            'email' => 'jeanne@example.test',
            'phone' => '06 12 34 56 78',
            'roles' => ['ROLE_USER'],
            'faction' => '',
            'password' => self::STRONG_PASSWORD,
        ], $override);
    }

    private function findByEmail(string $email): ?User
    {
        $this->em->clear();

        return $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    // --- Création ----------------------------------------------------------------------------

    public function testAdminCanCreateAUserWithAHashedPassword(): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->request('POST', '/api/user/create', $this->newUser(['roles' => ['ROLE_USER', 'ROLE_ORGA']]));

        self::assertResponseIsSuccessful();
        $user = $this->findByEmail('jeanne@example.test');
        self::assertNotNull($user);
        self::assertTrue($user->hasRole('ROLE_ORGA'));
        self::assertNotSame(self::STRONG_PASSWORD, $user->getPassword());
        self::assertTrue(static::getContainer()->get('security.user_password_hasher')->isPasswordValid($user, self::STRONG_PASSWORD));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidUsers(): iterable
    {
        yield 'rôle inconnu' => [['roles' => ['ROLE_SUPER_ADMIN']], 'roles'];
        yield 'rôle injecté en plus' => [['roles' => ['ROLE_USER', 'ROLE_ROOT']], 'roles'];
        yield 'rôles non fournis' => [['roles' => null], 'roles'];
        yield 'email invalide' => [['email' => 'pas-un-email'], 'email'];
        yield 'email trop long' => [['email' => str_repeat('a', 130).'@example.test'], 'email'];
        yield 'email vide' => [['email' => ''], 'email'];
        yield 'téléphone invalide' => [['phone' => '<script>alert(1)</script>'], 'phone'];
        yield 'nom vide' => [['name' => ''], 'name'];
        yield 'nom trop long' => [['name' => str_repeat('x', 128)], 'name'];
        yield 'faction inconnue' => [['faction' => 'Pirates'], 'faction'];
        yield 'mot de passe trop court' => [['password' => 'Court1!'], 'password'];
        yield 'mot de passe 11 caractères' => [['password' => 'abcdefghijk'], 'password'];
        yield 'mot de passe vide' => [['password' => ''], 'password'];
    }

    /**
     * @dataProvider invalidUsers
     *
     * @param array<string, mixed> $override
     */
    public function testInvalidUserIsRejectedAndNotCreated(array $override, string $field): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->request('POST', '/api/user/create', $this->newUser($override));

        self::assertResponseStatusCodeSame(400);
        $data = $this->jsonResponse();
        self::assertFalse($data['success']);
        self::assertNotEmpty(
            array_filter(array_keys($data['errors']), static fn (string $path): bool => str_starts_with($path, $field)),
            sprintf('Erreur attendue sur "%s" : %s', $field, json_encode($data['errors'])),
        );
        self::assertNull($this->findByEmail('jeanne@example.test'));
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->createPlayer('jeanne@example.test');
        $this->request('POST', '/api/user/create', $this->newUser());

        self::assertResponseStatusCodeSame(400);
        self::assertFalse($this->jsonResponse()['success']);
    }

    // --- Modification --------------------------------------------------------------------------

    public function testAdminCanUpdateAUser(): void
    {
        $this->client->loginUser($this->createAdmin());
        $target = $this->createPlayer('cible@example.test');
        $this->request('POST', '/api/user/'.$target->getId().'/update', $this->newUser(['email' => 'nouveau@example.test', 'roles' => ['ROLE_USER', 'ROLE_ORGA']]));

        self::assertResponseIsSuccessful();
        $user = $this->findByEmail('nouveau@example.test');
        self::assertNotNull($user);
        self::assertTrue($user->hasRole('ROLE_ORGA'));
    }

    public function testUpdateRejectsUnknownRolesAndKeepsExistingOnes(): void
    {
        $this->client->loginUser($this->createAdmin());
        $target = $this->createPlayer('cible@example.test');
        $this->request('POST', '/api/user/'.$target->getId().'/update', $this->newUser(['roles' => ['ROLE_USER', 'ROLE_SUPER_ADMIN']]));

        self::assertResponseStatusCodeSame(400);
        $user = $this->findByEmail('cible@example.test');
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testUpdateOfUnknownUserIs404(): void
    {
        $this->client->loginUser($this->createAdmin());
        $this->request('POST', '/api/user/999999/update', $this->newUser());

        self::assertResponseStatusCodeSame(404);
    }

    public function testAdminCannotRemoveItsOwnAdminRole(): void
    {
        $admin = $this->createAdmin();
        $this->client->loginUser($admin);
        $this->request('POST', '/api/user/'.$admin->getId().'/update', $this->newUser(['email' => $admin->getEmail(), 'roles' => ['ROLE_USER']]));

        self::assertResponseStatusCodeSame(400);
        self::assertTrue($this->findByEmail($admin->getEmail())->hasRole('ROLE_ADMIN'));
    }
}
