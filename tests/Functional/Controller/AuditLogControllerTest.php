<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\SettingService;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

/**
 * Das Änderungsprotokoll in der Oberfläche.
 *
 * Es gibt hier nur Lesen. Der letzte Test hält das fest: Weder eine Route zum Ändern noch
 * eine zum Löschen existiert — ein Protokoll, das sich bereinigen lässt, belegt nichts.
 */
final class AuditLogControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('nurlesen@example.org'));

        $client->request('GET', '/protokoll');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testShowsWhatHappened(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/protokoll');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        // Das Anlegen der Konten dieses Tests steht bereits darin.
        self::assertGreaterThan(0, $crawler->filter('tbody tr')->count());
    }

    public function testFiltersBySubjectType(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->service(SettingService::class)->set('billing.currency', 'CHF', null);

        $onlySettings = $client->request('GET', '/protokoll?art=setting');

        self::assertSame(1, $onlySettings->filter('tbody tr')->count());
    }

    public function testAFilterWithoutHitsExplainsItself(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/protokoll?art=gibtesnicht');

        self::assertCount(0, $crawler->filter('tbody tr'));
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testFiltersByPeriod(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        // Ein Zeitraum, der lange vorbei ist, findet nichts — und der Endtag zählt ganz,
        // nicht bis zu seiner Mitternacht.
        $crawler = $client->request('GET', '/protokoll?von=2000-01-01&bis=2000-01-31');

        self::assertCount(0, $crawler->filter('tbody tr'));
    }

    public function testTheChosenDaysStayInTheFields(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/protokoll?von=2000-01-01&bis=2000-01-31');

        // Östlich von Greenwich liegt die Mitternacht des Tages in UTC am Vortag.
        self::assertSame('2000-01-01', $crawler->filter('#audit-from')->attr('value'));
        self::assertSame('2000-01-31', $crawler->filter('#audit-until')->attr('value'));
    }

    public function testThereIsNoWayToChangeOrDeleteAnEntry(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($name, 'audit')) {
                continue;
            }

            self::assertSame(['GET'], $route->getMethods(), \sprintf('Route "%s" kann mehr als lesen.', $name));
        }
    }

    private function administrator(): User
    {
        return $this->createUser('verwalter-protokoll@example.org', UserRole::Admin);
    }
}
