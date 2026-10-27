<?php

namespace App\Tests\Functional;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Politique de mot de passe (12 caractères minimum) à l'inscription, au changement depuis « Mon compte »
 * et à la réinitialisation. (La vérification « mot de passe compromis » est désactivée en test : pas d'appel réseau.)
 */
class PasswordPolicyTest extends DatabaseWebTestCase
{
    private const GOOD = 'correct-horse-battery-staple';

    private function register(string $password, string $email = 'nouveau@example.test'): void
    {
        $this->client->request('POST', '/register', [
            'email' => $email,
            'password' => $password,
            'name' => 'Dupont',
            'firstname' => 'Jeanne',
            '_csrf_token' => $this->fetchCsrfToken(),
        ]);
    }

    private function userByEmail(string $email): ?User
    {
        $this->em->clear();

        return $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    // --- Inscription -------------------------------------------------------------------------

    public function testRegistrationAcceptsAStrongPassword(): void
    {
        $this->register(self::GOOD);

        self::assertResponseRedirects('/login');
        self::assertNotNull($this->userByEmail('nouveau@example.test'));
    }

    public function testRegistrationRejectsAShortPassword(): void
    {
        $this->register('Court1!');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '12 caractères');
        self::assertNull($this->userByEmail('nouveau@example.test'));
    }

    public function testRegistrationRejectsAnArrayPasswordWithoutFailing(): void
    {
        $this->client->request('POST', '/register', [
            'email' => 'nouveau@example.test',
            'password' => ['a', 'b'],
            'name' => 'Dupont',
            'firstname' => 'Jeanne',
            '_csrf_token' => $this->fetchCsrfToken(),
        ]);

        self::assertResponseIsSuccessful();
        self::assertNull($this->userByEmail('nouveau@example.test'));
    }

    public function testRegistrationKeepsPasswordSpacesUntouched(): void
    {
        $password = '  espaces autour  ';
        $this->register($password);

        $user = $this->userByEmail('nouveau@example.test');
        self::assertNotNull($user);
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $password));
    }

    public function testRegistrationWithoutCsrfTokenIsRejected(): void
    {
        $this->client->request('POST', '/register', ['email' => 'nouveau@example.test', 'password' => self::GOOD, 'name' => 'D', 'firstname' => 'J']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->userByEmail('nouveau@example.test'));
    }

    // --- Changement de mot de passe depuis « Mon compte » -----------------------------------------

    public function testPasswordChangeRejectsAShortPasswordAndKeepsTheOldOne(): void
    {
        $user = $this->createPlayer();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);
        $this->request('POST', '/account/login/edit', ['email' => $user->getEmail(), 'password' => 'Court1!', 'password_confirm' => 'Court1!']);

        self::assertResponseStatusCodeSame(400);
        self::assertArrayHasKey('password', $this->jsonResponse()['errors']);
        self::assertSame($oldHash, $this->userByEmail($user->getEmail())->getPassword());
    }

    public function testPasswordChangeRejectsMismatchingConfirmation(): void
    {
        $user = $this->createPlayer();
        $this->client->loginUser($user);
        $this->request('POST', '/account/login/edit', ['email' => $user->getEmail(), 'password' => self::GOOD, 'password_confirm' => self::GOOD.'x']);

        self::assertResponseStatusCodeSame(400);
        self::assertArrayHasKey('password_confirm', $this->jsonResponse()['errors']);
    }

    public function testPasswordChangeAcceptsAStrongPassword(): void
    {
        $user = $this->createPlayer();
        $this->client->loginUser($user);
        $this->request('POST', '/account/login/edit', ['email' => $user->getEmail(), 'password' => self::GOOD, 'password_confirm' => self::GOOD]);

        self::assertResponseIsSuccessful();
        $user = $this->userByEmail($user->getEmail());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::GOOD));
    }

    public function testEmailChangeWithoutPasswordKeepsThePassword(): void
    {
        $user = $this->createPlayer();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);
        $this->request('POST', '/account/login/edit', ['email' => 'autre@example.test', 'password' => '', 'password_confirm' => '']);

        self::assertResponseIsSuccessful();
        self::assertSame($oldHash, $this->userByEmail('autre@example.test')->getPassword());
    }

    public function testEmailChangeToAnExistingEmailIsRejected(): void
    {
        $this->createPlayer('pris@example.test');
        $user = $this->createPlayer();
        $this->client->loginUser($user);
        $this->request('POST', '/account/login/edit', ['email' => 'pris@example.test']);

        self::assertResponseStatusCodeSame(400);
    }

    // --- Réinitialisation ---------------------------------------------------------------------------

    private function openResetPage(User $user): void
    {
        $token = static::getContainer()->get(ResetPasswordHelperInterface::class)->generateResetToken($user)->getToken();
        $this->client->request('GET', '/reset-password/reset/'.$token);
        self::assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    private function submitReset(string $password, string $confirm): void
    {
        $this->client->request('POST', '/reset-password/reset', [
            'plainPassword' => $password,
            'confirmPassword' => $confirm,
            '_csrf_token' => $this->fetchCsrfToken(),
        ]);
    }

    public function testResetRejectsAShortPassword(): void
    {
        $user = $this->createPlayer();
        $oldHash = $user->getPassword();
        $this->openResetPage($user);
        $this->submitReset('Court1!', 'Court1!');

        self::assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', '12 caractères');
        self::assertSame($oldHash, $this->userByEmail($user->getEmail())->getPassword());
    }

    public function testResetAcceptsAStrongPassword(): void
    {
        $user = $this->createPlayer();
        $this->openResetPage($user);
        $this->submitReset(self::GOOD, self::GOOD);

        self::assertResponseRedirects('/login');
        $user = $this->userByEmail($user->getEmail());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::GOOD));
    }
}
