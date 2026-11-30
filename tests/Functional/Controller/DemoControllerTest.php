<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Property;
use App\Enum\UserRole;
use App\Message\InstallDemo;
use App\Repository\PropertyRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Der Demo-Bestand in der Oberfläche.
 *
 * Das Band steht auf jeder Seite. Ein erfundener Messwert, den jemand für einen
 * gemessenen hält, ist genau der Fehler, den diese Anwendung nirgends zulässt — eine
 * Kennzeichnung nur auf der Startseite wäre keine.
 *
 * Angelegt wird im Hintergrund. Ein Jahr Messdaten sind Hunderttausende Zeilen; der
 * Aufruf stößt an und wartet nicht.
 */
final class DemoControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('demo-betrachter@example.org'));

        $client->request('POST', '/demo/anlegen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheSettingsOfferTheStock(): void
    {
        $client = $this->administratorClient();

        $crawler = $client->request('GET', '/einstellungen');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Demo-Bestand anlegen', $crawler->text());
    }

    public function testTheStockIsQueuedInsteadOfBuiltInTheRequest(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/einstellungen');
        $client->submitForm('Demo-Bestand anlegen');

        // Vor dem nächsten Aufruf abgefragt: Der Zwischenspeicher der Prüfstrecke wird
        // zwischen zwei Anfragen zurückgesetzt, und mit ihm die Warteschlange.
        self::assertInstanceOf(InstallDemo::class, $this->dispatched()[0] ?? null);
        self::assertResponseRedirects('/einstellungen');
        self::assertStringContainsString('wird im Hintergrund angelegt', $client->followRedirect()->text());
    }

    public function testNextToRealDataNothingIsInvented(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Echtes Haus');

        $crawler = $client->request('GET', '/einstellungen');

        self::assertStringNotContainsString('Demo-Bestand anlegen', $crawler->text());
        self::assertStringContainsString('echte Daten vorhanden', $crawler->text());
    }

    public function testTheEndpointRefusesNextToRealDataAsWell(): void
    {
        $client = $this->administratorClient();

        // Erst die Freigabe holen, dann die echten Daten anlegen: So steht die Anfrage da,
        // die jemand abschickt, während nebenan ein Objekt entsteht.
        $crawler = $client->request('GET', '/einstellungen');
        $token = (string) $crawler->filter('form[action$="anlegen"] input[name="_token"]')->attr('value');
        $this->createProperty('Echtes Haus');

        $client->request('POST', '/demo/anlegen', ['_token' => $token]);

        // Nicht nur die Schaltfläche fehlt — auch der Weg dahinter führt zu nichts.
        self::assertSame([], $this->dispatched());
        self::assertResponseRedirects('/einstellungen');
    }

    public function testTheBannerStandsOnEveryPage(): void
    {
        $client = $this->administratorClient();
        $this->demoProperty();

        $crawler = $client->request('GET', '/einstellungen');

        self::assertStringContainsString('Alle Messwerte', $crawler->text());
        self::assertGreaterThan(0, $crawler->filter('.notice--demo')->count());
    }

    public function testTheStockCanBeRemovedAgain(): void
    {
        $client = $this->administratorClient();
        $this->demoProperty();

        $client->request('GET', '/einstellungen');
        $client->submitForm('Demo-Bestand entfernen');

        self::assertResponseRedirects('/einstellungen');
        self::assertSame([], $this->service(PropertyRepository::class)->findAll());
    }

    /**
     * Ein Objekt, das als Demo gekennzeichnet ist — ohne die Messreihe dahinter.
     */
    private function demoProperty(): Property
    {
        $property = new Property('Demo-Wohnung', 'Europe/Berlin', 'EUR', $this->service(ClockInterface::class)->now());
        $property->markAsDemo();
        $this->service(PropertyRepository::class)->save($property);

        return $property;
    }

    /**
     * @return list<object>
     */
    private function dispatched(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values(array_map(
            static fn (Envelope $envelope): object => $envelope->getMessage(),
            $transport->getSent(),
        ));
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->loginUser($this->createUser('demo-verwalter@example.org', UserRole::Admin));

        return $client;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
