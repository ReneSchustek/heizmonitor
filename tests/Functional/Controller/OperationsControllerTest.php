<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\UserRole;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Betriebsübersicht in der Oberfläche.
 *
 * Die Innenansicht ist geschützt. Der offene `/health`-Endpunkt bleibt wortkarg; was
 * hier steht — Platz, Antwortzeiten, Warteschlangen —, geht niemanden an, der nicht
 * angemeldet ist.
 */
final class OperationsControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('betrieb-betrachter@example.org'));

        $client->request('GET', '/betrieb');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheOverviewShowsEveryAreaWithItsNumber(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('betrieb-verwalter@example.org', UserRole::Admin));

        $crawler = $client->request('GET', '/betrieb');

        self::assertResponseIsSuccessful();
        // Je Bereich eine Kachel, dazu der Gesamtzustand und die Erläuterung darunter.
        self::assertCount(13, $crawler->filter('.card'));
        self::assertStringContainsString('Datenbank', $crawler->text());
        self::assertStringContainsString('Warteschlange', $crawler->text());
        self::assertStringContainsString('Platte', $crawler->text());
    }

    public function testTheMachineReadableViewListsEveryCheck(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('betrieb-json@example.org', UserRole::Admin));

        $client->request('GET', '/betrieb/zustand.json');

        self::assertResponseIsSuccessful();
        $found = json_decode((string) $client->getResponse()->getContent(), true, 8, \JSON_THROW_ON_ERROR);

        self::assertIsArray($found);
        self::assertIsArray($found['checks']);
        self::assertCount(11, $found['checks']);
    }

    public function testTheOpenEndpointStaysSilent(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        // Ohne Anmeldung erreichbar und deshalb wortkarg: ein Wort, keine Innenansicht.
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'ok'], json_decode((string) $client->getResponse()->getContent(), true, 8, \JSON_THROW_ON_ERROR));
    }

    public function testTheInnerViewNeedsALogin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/betrieb/zustand.json');

        self::assertResponseRedirects();
    }
}
