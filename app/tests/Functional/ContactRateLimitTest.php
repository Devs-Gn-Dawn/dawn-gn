<?php

namespace App\Tests\Functional;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;

/**
 * Limitation de débit des deux routes d'envoi de mails : /api/contact_player (orga → joueur, 20 / heure)
 * et /api/contact (formulaire de contact, 5 / 15 minutes), plus le contenu assaini des mails.
 */
class ContactRateLimitTest extends DatabaseWebTestCase
{
    private function contactPlayer(int $userId, array $override = []): void
    {
        $this->request('POST', '/api/contact_player', array_merge(['userId' => (string) $userId, 'title' => 'Bonjour', 'message' => 'Un message'], $override));
    }

    public function testOrgaCanContactAPlayerUntilTheLimit(): void
    {
        $player = $this->createPlayer();
        $this->client->loginUser($this->createOrga());

        for ($i = 1; $i <= 20; ++$i) {
            $this->contactPlayer($player->getId());
            self::assertResponseIsSuccessful(sprintf('Envoi %d', $i));
        }

        $this->contactPlayer($player->getId());
        self::assertResponseStatusCodeSame(429);
        self::assertNotEmpty($this->client->getResponse()->headers->get('Retry-After'));
        self::assertFalse($this->jsonResponse()['success']);
    }

    public function testPlayerCannotUseOrgaContact(): void
    {
        $player = $this->createPlayer();
        $this->client->loginUser($player);
        $this->contactPlayer($player->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testContactPlayerRejectsInvalidOrOversizedContent(): void
    {
        $player = $this->createPlayer();
        $this->client->loginUser($this->createOrga());

        $this->contactPlayer($player->getId(), ['message' => str_repeat('a', 5001)]);
        self::assertResponseStatusCodeSame(400);

        $this->contactPlayer($player->getId(), ['title' => str_repeat('a', 151)]);
        self::assertResponseStatusCodeSame(400);

        $this->contactPlayer($player->getId(), ['title' => '']);
        self::assertResponseStatusCodeSame(400);

        $this->contactPlayer(0);
        self::assertResponseStatusCodeSame(400);
    }

    public function testContactPlayerUnknownRecipientIsAnError(): void
    {
        $this->client->loginUser($this->createOrga());
        $this->contactPlayer(999999);

        self::assertResponseStatusCodeSame(500);
        self::assertFalse($this->jsonResponse()['success']);
    }

    public function testRateLimitIsPerOrga(): void
    {
        $player = $this->createPlayer();
        $this->client->loginUser($this->createOrga('orga1@example.test'));
        for ($i = 0; $i < 21; ++$i) {
            $this->contactPlayer($player->getId());
        }
        self::assertResponseStatusCodeSame(429);

        $this->client->loginUser($this->createOrga('orga2@example.test'));
        $this->contactPlayer($player->getId());
        self::assertResponseIsSuccessful();
    }

    public function testEmailContentIsPlainText(): void
    {
        $player = $this->createPlayer();
        $this->client->loginUser($this->createOrga());
        $this->contactPlayer($player->getId(), [
            'title' => "Titre <script>alert(1)</script>\r\nBcc: pirate@example.test",
            'message' => 'Salut <img src=x onerror=alert(1)> <b>toi</b>',
        ]);

        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
        /** @var TemplatedEmail $email */
        $email = self::getMailerMessage(0);
        self::assertStringNotContainsString('<script', (string) $email->getSubject());
        self::assertStringNotContainsString("\n", (string) $email->getSubject());
        self::assertStringNotContainsString('onerror', (string) $email->getHtmlBody());
        self::assertStringNotContainsString('<img', (string) $email->getHtmlBody());
        self::assertNull($email->getHeaders()->get('Bcc'));
    }

    public function testPublicContactIsLimitedPerIp(): void
    {
        $payload = ['subject' => 'Question', 'message' => 'Bonjour', 'email' => 'visiteur@example.test'];

        for ($i = 1; $i <= 5; ++$i) {
            $this->request('POST', '/api/contact', $payload);
            self::assertResponseIsSuccessful(sprintf('Envoi %d', $i));
        }

        $this->request('POST', '/api/contact', $payload);
        self::assertResponseStatusCodeSame(429);
        self::assertNotEmpty($this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testPublicContactValidatesInput(): void
    {
        $this->request('POST', '/api/contact', ['subject' => 'Question', 'message' => 'Bonjour', 'email' => 'pas-un-email']);
        self::assertResponseStatusCodeSame(400);

        $this->request('POST', '/api/contact', ['subject' => 'Question', 'message' => str_repeat('a', 5001), 'email' => 'visiteur@example.test']);
        self::assertResponseStatusCodeSame(400);

        $this->request('POST', '/api/contact', ['subject' => 'Question', 'message' => 'Bonjour']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('Email manquant', $this->jsonResponse()['error']);
    }
}
