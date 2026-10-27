<?php

namespace App\Tests\Controller;

use App\Controller\JsonErrorResponseTrait;
use App\Exception\UserFacingException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class JsonErrorResponseTraitTest extends TestCase
{
    private function controller(?LoggerInterface $logger = null): object
    {
        $controller = new class {
            use JsonErrorResponseTrait {
                jsonError as public;
            }
        };
        if ($logger) {
            $controller->setJsonErrorLogger($logger);
        }

        return $controller;
    }

    public function testTechnicalExceptionMessageIsNeverReturnedToClient(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $response = $this->controller($logger)->jsonError(
            new \RuntimeException('SQLSTATE[42S02]: Base table or view not found: /var/www/secret/path'),
            500
        );

        self::assertSame(500, $response->getStatusCode());
        $body = $response->getContent();
        self::assertStringNotContainsString('SQLSTATE', $body);
        self::assertStringNotContainsString('/var/www', $body);
        self::assertArrayHasKey('error', json_decode($body, true));
    }

    public function testUserFacingExceptionMessageIsReturned(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $response = $this->controller($logger)->jsonError(new UserFacingException("Points d'XP insuffisants"), 400);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(["error" => "Points d'XP insuffisants"], json_decode($response->getContent(), true));
    }

    public function testExtraFieldsAndCustomGenericMessage(): void
    {
        $response = $this->controller()->jsonError(new \Exception('boom'), 500, ['success' => false], 'Message générique');

        self::assertSame(['success' => false, 'error' => 'Message générique'], json_decode($response->getContent(), true));
    }

    public function testControllersDoNotReturnRawExceptionMessages(): void
    {
        $offenders = [];
        foreach (glob(\dirname(__DIR__, 2) . '/src/Controller/*.php') as $file) {
            foreach (file($file) as $n => $line) {
                if (preg_match('/(json|JsonResponse)\(.*\$e->getMessage\(\)/', $line)) {
                    $offenders[] = basename($file) . ':' . ($n + 1);
                }
            }
        }

        self::assertSame([], $offenders, '$e->getMessage() renvoyé au client : utiliser jsonError()');
    }
}
