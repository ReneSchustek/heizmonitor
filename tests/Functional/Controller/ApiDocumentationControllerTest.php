<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\UserRole;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Das Verzeichnis der Endpunkte.
 *
 * Es steht auf einer eigenen Seite, weil Nachschlagen und Verwalten zwei Tätigkeiten sind
 * — und weil dreißig Zeilen Nachschlagewerk über einer Schaltfläche niemandem helfen.
 */
final class ApiDocumentationControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('endpunkt-betrachter@example.org'));

        $client->request('GET', '/schnittstelle/endpunkte');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheDirectoryNamesEveryEndpointOfTheDescription(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('endpunkt-verwalter@example.org', UserRole::Admin));

        $crawler = $client->request('GET', '/schnittstelle/endpunkte');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/api/v1/rooms', $crawler->text());
        // Der Weg zurück zur Verwaltung steht auf der Seite — eine Sackgasse wäre keine
        // Aufteilung, sondern eine verlorene Seite.
        self::assertCount(2, $crawler->filter('.subnav__link'));
    }
}
