<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels du filtrage IP du webhook HelloAsso (sans base de données :
 * les requêtes refusées ou invalides n'atteignent jamais le traitement métier).
 */
class HelloAssoWebhookControllerTest extends WebTestCase
{
    private const HELLOASSO_IP = '51.138.206.200';

    public function testUnknownIpIsRejected(): void
    {
        $client = static::createClient(['environment' => 'test', 'debug' => false]);
        $client->request('POST', '/webhook/helloasso', [], [], ['REMOTE_ADDR' => '203.0.113.10', 'CONTENT_TYPE' => 'application/json'], '{"eventType":"Payment"}');

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * Sans trusted_proxies, un en-tête X-Forwarded-For forgé ne doit pas permettre
     * d'usurper l'IP d'HelloAsso.
     */
    public function testSpoofedForwardedForHeaderIsIgnored(): void
    {
        $client = static::createClient(['environment' => 'test', 'debug' => false]);
        $client->request('POST', '/webhook/helloasso', [], [], [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => self::HELLOASSO_IP,
            'CONTENT_TYPE' => 'application/json',
        ], '{"eventType":"Payment"}');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAllowedIpWithInvalidJsonReturnsBadRequest(): void
    {
        $client = static::createClient(['environment' => 'test', 'debug' => false]);
        $client->request('POST', '/webhook/helloasso', [], [], ['REMOTE_ADDR' => self::HELLOASSO_IP, 'CONTENT_TYPE' => 'application/json'], 'pas du json');

        self::assertResponseStatusCodeSame(400);
    }

    public function testAllowedIpWithNonObjectJsonReturnsBadRequest(): void
    {
        $client = static::createClient(['environment' => 'test', 'debug' => false]);
        $client->request('POST', '/webhook/helloasso', [], [], ['REMOTE_ADDR' => self::HELLOASSO_IP, 'CONTENT_TYPE' => 'application/json'], '"juste une chaine"');

        self::assertResponseStatusCodeSame(400);
    }
}
