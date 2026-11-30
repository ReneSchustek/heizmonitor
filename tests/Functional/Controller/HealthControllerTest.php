<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Der Zustandsendpunkt, den ein Überwachungsdienst ohne Anmeldung abfragt.
 *
 * Er antwortet mit einem einzigen Wort; jede weitere Auskunft über Versionen, Pfade oder
 * Dienste wäre eine Innenansicht, die jeder abrufen könnte.
 */
final class HealthControllerTest extends WebTestCase
{
    public function testAnswersWithoutAuthenticationAndReportsAHealthyApplication(): void
    {
        $client = self::createClient();
        $client->request('GET', '/health');

        $response = $client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'));
        self::assertSame('{"status":"ok"}', (string) $response->getContent());
    }

    public function testRevealsNoInternalDetails(): void
    {
        $client = self::createClient();
        $client->request('GET', '/health');

        $content = (string) $client->getResponse()->getContent();

        // Ein Feld mit einem Wort; alles andere wäre eine Innenansicht.
        self::assertMatchesRegularExpression('/^\{"status":"[a-z]+"\}$/', $content);

        foreach (['php', 'symfony', 'postgres', 'version', 'doctrine', '/var/', '/workspace/'] as $forbidden) {
            self::assertStringNotContainsStringIgnoringCase($forbidden, $content);
        }
    }
}
