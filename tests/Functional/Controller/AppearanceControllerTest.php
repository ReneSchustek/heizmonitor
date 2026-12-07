<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Das Umschalten des Erscheinungsbilds.
 *
 * Geprüft werden das Cookie samt Laufzeit und der Rückweg: Der Besucher landet wieder auf
 * dem Pfad, von dem er kam, und ein fremder `Referer` führt nie aus der Anwendung hinaus.
 */
final class AppearanceControllerTest extends WebTestCase
{
    public function testRemembersTheChosenAppearance(): void
    {
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/dark');

        self::assertSame(Response::HTTP_FOUND, $client->getResponse()->getStatusCode());

        $cookie = $client->getCookieJar()->get('theme');

        self::assertNotNull($cookie);
        self::assertSame('dark', $cookie->getValue());
    }

    public function testKeepsTheChoiceForAboutAYear(): void
    {
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/dark');

        $cookie = $client->getCookieJar()->get('theme');

        self::assertNotNull($cookie);

        // Eine Wahl, die nach wenigen Tagen verfällt, muss der Benutzer immer wieder neu
        // treffen. Geprüft wird die Größenordnung, nicht die Sekunde.
        $expires = $cookie->getExpiresTime();

        self::assertGreaterThan(time() + 300 * 86400, $expires);
        self::assertLessThan(time() + 400 * 86400, $expires);
    }

    public function testAppliesTheChoiceToTheNextPage(): void
    {
        // Geprüft auf der Anmeldeseite: Die Wahl hängt am Bildschirm, nicht am Konto, und
        // muss deshalb schon vor der Anmeldung wirken.
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/dark');
        $crawler = $client->request('GET', '/anmelden');

        self::assertSame('dark', $crawler->filter('html')->attr('data-theme'));
    }

    public function testRefusesAnUnknownAppearance(): void
    {
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/pink');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testReturnsToThePageTheVisitorCameFrom(): void
    {
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/light', server: ['HTTP_REFERER' => 'http://localhost/?a=1']);

        self::assertSame('/?a=1', $client->getResponse()->headers->get('Location'));
    }

    public function testDropsTheHostOfAForeignReferer(): void
    {
        // Ein `Referer` kommt aus fremder Hand. Übernommen wird deshalb nur der Pfad — der
        // Besucher landet auf dieser Anwendung, nie auf der fremden.
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/light', server: ['HTTP_REFERER' => 'https://fremde.example.org/falle']);

        $location = (string) $client->getResponse()->headers->get('Location');

        self::assertSame('/falle', $location);
        self::assertStringNotContainsString('fremde.example.org', $location);
    }

    public function testRefusesAProtocolRelativeTarget(): void
    {
        // Ein Ziel der Form `//gastgeber/pfad` wäre eine offene Weiterleitung: Der Browser
        // ergänzt das Protokoll und verlässt die Anwendung. So eines entsteht, wenn der
        // Pfad des `Referer` mit zwei Schrägstrichen beginnt.
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/light', server: ['HTTP_REFERER' => 'http://localhost//fremde.example.org/falle']);

        self::assertSame('/', $client->getResponse()->headers->get('Location'));
    }

    public function testRefusesABackslashThatABrowserReadsAsASlash(): void
    {
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/light', server: ['HTTP_REFERER' => 'http://localhost/\\fremde.example.org']);

        self::assertSame('/', $client->getResponse()->headers->get('Location'));
    }

    public function testRefusesARefererThatIsNoPathAtAll(): void
    {
        $client = self::createClient();
        $client->request('GET', '/erscheinungsbild/light', server: ['HTTP_REFERER' => 'javascript:alert(1)']);

        self::assertSame('/', $client->getResponse()->headers->get('Location'));
    }
}
