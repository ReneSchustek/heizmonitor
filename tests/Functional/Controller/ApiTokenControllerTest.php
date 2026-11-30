<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\ApiScope;
use App\Enum\UserRole;
use App\Repository\ApiTokenRepository;
use App\Service\ApiTokens;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Verwaltung der Zugriffstoken.
 *
 * Der Schlüssel wird genau einmal angezeigt. Das ist die Zusage, auf die es hier ankommt:
 * Nach dem nächsten Aufruf der Seite steht er nirgends mehr — abgelegt ist nur sein Hash.
 *
 * Widerrufen statt entfernen. Ein benutztes Token bleibt in der Liste; seine Spur im
 * Änderungsprotokoll verlöre sonst den Namen, auf den sie sich beruft.
 */
final class ApiTokenControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('token-betrachter@example.org'));

        $client->request('GET', '/schnittstelle/token');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testThePageCarriesTheWarningAndNotTheDirectory(): void
    {
        $client = $this->administratorClient();

        $crawler = $client->request('GET', '/schnittstelle/token');

        self::assertResponseIsSuccessful();
        // Die Warnung steht vor der Vergabe und nicht danach.
        self::assertStringContainsString('greift in die Wohnung ein', $crawler->text());
        // Das Nachschlagewerk steht nebenan: Wer ein Token ausgibt, tut etwas, wer
        // nachschlägt, liest. Beides untereinander wäre eine Seite zu lang.
        self::assertStringNotContainsString('/api/v1/rooms', $crawler->text());
        self::assertCount(1, $crawler->filter('.subnav__link--active'));
    }

    public function testANewTokenIsShownExactlyOnce(): void
    {
        $client = $this->administratorClient();
        $client->request('GET', '/schnittstelle/token');

        $crawler = $client->submitForm('Token ausgeben', [
            'api_token[name]' => 'Grafana',
            'api_token[umfang]' => [ApiScope::Read->value],
        ]);

        $shown = $crawler->filter('code')->text();
        self::assertStringStartsWith(ApiTokens::PREFIX, $shown);

        // Der zweite Aufruf zeigt ihn nicht mehr — abgelegt ist nur der Hash.
        $again = $client->request('GET', '/schnittstelle/token');
        self::assertStringNotContainsString($shown, $again->text());
    }

    public function testTheStoredTokenIsOnlyAHash(): void
    {
        $client = $this->administratorClient();
        $client->request('GET', '/schnittstelle/token');
        $crawler = $client->submitForm('Token ausgeben', [
            'api_token[name]' => 'Grafana',
            'api_token[umfang]' => [ApiScope::Read->value],
        ]);

        $shown = $crawler->filter('code')->text();
        $token = $this->service(ApiTokenRepository::class)->findAllNewestFirst()[0];

        self::assertNotSame($shown, $token->getTokenHash());
        self::assertSame(64, \strlen($token->getTokenHash()));
        self::assertSame($token->getPrefix(), substr($shown, 0, \strlen($token->getPrefix())));
    }

    public function testATokenCanBeRevoked(): void
    {
        $client = $this->administratorClient();
        $this->service(ApiTokens::class)->issue('Alt', [ApiScope::Read]);

        $client->request('GET', '/schnittstelle/token');
        $client->submitForm('Widerrufen');

        self::assertResponseRedirects('/schnittstelle/token');
        // Frisch gelesen: Der Verwalter setzt zwischen zwei Anfragen seine Dienste zurück,
        // und das gehaltene Objekt von vorhin wäre danach ein alter Stand.
        self::assertTrue($this->service(ApiTokenRepository::class)->findAllNewestFirst()[0]->isRevoked());
    }

    public function testAnUnusedTokenCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $this->service(ApiTokens::class)->issue('Versuch', [ApiScope::Read]);

        $client->request('GET', '/schnittstelle/token');
        $client->submitForm('Entfernen');

        self::assertResponseRedirects('/schnittstelle/token');
        self::assertSame([], $this->service(ApiTokenRepository::class)->findAllNewestFirst());
    }

    public function testAUsedTokenStaysAndSaysWhy(): void
    {
        $client = $this->administratorClient();
        $issued = $this->service(ApiTokens::class)->issue('Benutzt', [ApiScope::Read]);
        $this->service(ApiTokens::class)->touch($issued->token);

        $client->request('GET', '/schnittstelle/token');
        $client->submitForm('Entfernen');
        $client->followRedirect();

        self::assertCount(1, $this->service(ApiTokenRepository::class)->findAllNewestFirst());
        self::assertStringContainsString('bereits benutzt', (string) $client->getResponse()->getContent());
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->loginUser($this->createUser('token-verwalter@example.org', UserRole::Admin));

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
