<?php

namespace App\Tests\Functional;

use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Anti brute-force du formulaire de connexion (`login_throttling` : 5 tentatives par minute).
 */
class LoginThrottlingTest extends DatabaseWebTestCase
{
    private function attemptLogin(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $token = $crawler->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', ['email' => $email, 'password' => $password, '_csrf_token' => $token]);
    }

    private function createUserWithPassword(string $email, string $password): void
    {
        $user = $this->createPlayer($email);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->flush();
    }

    public function testLoginWorksWithTheRightPassword(): void
    {
        $this->createUserWithPassword('joueur@example.test', 'correct-horse-battery-staple');
        $this->attemptLogin('joueur@example.test', 'correct-horse-battery-staple');

        self::assertResponseRedirects();
        self::assertStringNotContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testTooManyFailedAttemptsBlockEvenTheRightPassword(): void
    {
        $this->createUserWithPassword('joueur@example.test', 'correct-horse-battery-staple');

        for ($i = 0; $i < 5; ++$i) {
            $this->attemptLogin('joueur@example.test', 'mauvais-mot-de-passe');
            self::assertResponseRedirects('/login');
        }

        // La 6e tentative est bloquée, même avec le bon mot de passe.
        $this->attemptLogin('joueur@example.test', 'correct-horse-battery-staple');
        self::assertResponseRedirects('/login');
        // Pas de session ouverte : une page protégée renvoie vers la connexion.
        $this->client->request('GET', '/dashboard');
        $this->assertRedirectsToLogin();
    }
}
