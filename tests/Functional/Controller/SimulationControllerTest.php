<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Tests\Support\BuildsSimulationSeries;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Simulation in der Oberfläche.
 *
 * Die Kennzeichnung ist hier der Prüfgegenstand, nicht die Zahl. Die Anwendung behauptet
 * keine exakte Kostenersparnis. Eine geschätzte Stundenzahl ohne das Wort „Schätzung"
 * daneben liest sich aber wie eine solche Behauptung und wandert weiter, sobald jemand
 * eine Zeile herauskopiert.
 *
 * Die Ablehnung gehört ebenso auf die Seite wie das Ergebnis. Wo die Datenlage nicht
 * reicht, steht der Grund und keine Faustformel.
 */
final class SimulationControllerTest extends WebTestCase
{
    use BuildsSimulationSeries;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('simulation-betrachter@example.org'));

        $client->request('GET', '/simulation');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/simulation');

        self::assertResponseIsSuccessful();
    }

    public function testTheFormAsksForRoomsATargetAndAPeriod(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();

        $crawler = $client->request('GET', '/simulation');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('input[name="simulation[zimmer][]"]')->count());
        self::assertGreaterThan(0, $crawler->filter('input[name="simulation[sollwert]"]')->count());
        self::assertGreaterThan(0, $crawler->filter('select[name="simulation[zeitraum]"]')->count());
        // Das Verfahren steht offen auf der Seite und nicht nur im Quelltext.
        self::assertStringContainsString('Ausgleichsgerade', $crawler->text());
    }

    public function testAnEstimateCarriesItsMarkerAtEveryNumber(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();

        $crawler = $this->ask($client, '20');
        $text = $crawler->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Schätzung', $text);
        // Die Unsicherheiten stehen in einem Satz dabei.
        self::assertStringContainsString('Nutzung', $text);
        self::assertStringContainsString('nicht gespeichert', $text);
        self::assertGreaterThan(0, $crawler->filter('.metric')->count());
    }

    public function testTheProcedureIsShownAsADrawing(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();

        $crawler = $this->ask($client, '20');

        // Dreißig Tage in der Reihe, dreißig Stützpunkte mit ihrer Geraden, dazu die Balken je Raum.
        self::assertSame(30, $crawler->filter('svg.chart circle.chart__point')->count());
        self::assertGreaterThan(0, $crawler->filter('svg.chart line.chart__line')->count());
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
    }

    public function testWithoutSpreadThePageExplainsInsteadOfGuessing(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries(spread: false);

        $crawler = $this->ask($client, '20');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('zu eng beieinander', $crawler->text());
        self::assertSame(0, $crawler->filter('.metric')->count());
    }

    public function testWithoutAClosedPeriodTheAmountIsExplainedAway(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();

        $crawler = $this->ask($client, '20');

        // Ohne abgeschlossene Periode gibt es keine Kostenangabe, sondern den Grund.
        self::assertStringContainsString('abgeschlossene Abrechnungsperiode', $crawler->text());
    }

    public function testAFreelyChosenPeriodIsAccepted(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();

        $crawler = $this->ask($client, '20', [
            'simulation[zeitraum]' => 'frei',
            'simulation[von]' => $this->today()->format('Y-m-d'),
            'simulation[bis]' => $this->today()->modify('+9 days')->format('Y-m-d'),
        ]);

        self::assertResponseIsSuccessful();
        // Zehn Tage zu je zehn Heizgradtagen — der Zeitraum kommt aus den beiden Feldern.
        self::assertStringContainsString('100', $crawler->text());
    }

    public function testThePeriodEndIsOfferedOnceThereIsARunningPeriod(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();
        $this->runningPeriod();

        $crawler = $this->ask($client, '20', ['simulation[zeitraum]' => 'periodenende']);

        self::assertResponseIsSuccessful();
        // Zwanzig Tage bis zum Periodenende zu je zehn Heizgradtagen.
        self::assertStringContainsString('200', $crawler->text());
    }

    public function testAFreeRangeWithoutDatesFallsBackToTheThirtyDays(): void
    {
        $client = $this->administratorClient();
        $this->buildSeries();

        $crawler = $this->ask($client, '20', ['simulation[zeitraum]' => 'frei']);

        // Ohne Datumsangaben bleibt der Vorgabezeitraum: 30 Tage, 300 Heizgradtage.
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('300', $crawler->text());
    }

    /**
     * Eine laufende Abrechnungsperiode, die in zwanzig Tagen endet.
     */
    private function runningPeriod(): void
    {
        $period = new BillingPeriod(
            $this->unit,
            'Abrechnung',
            $this->today()->modify('-100 days'),
            $this->today()->modify('+19 days'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);
    }

    /**
     * Stellt die Frage: dieser Raum, dieser Sollwert, diese Außentemperatur.
     *
     * @param array<string, string> $extra
     */
    private function ask(KernelBrowser $client, string $target, array $extra = []): \Symfony\Component\DomCrawler\Crawler
    {
        $client->request('GET', '/simulation');

        return $client->submitForm('Simulieren', [
            'simulation[zimmer]' => [(string) $this->room->getId()],
            'simulation[sollwert]' => $target,
            'simulation[temperatur]' => '10',
            ...$extra,
        ]);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('simulation-verwalter@example.org', UserRole::Admin));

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
