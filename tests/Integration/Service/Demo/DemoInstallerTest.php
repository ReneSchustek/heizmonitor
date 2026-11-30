<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Demo;

use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\ConnectionState;
use App\Message\InstallDemo;
use App\MessageHandler\InstallDemoHandler;
use App\Repository\BillingPeriodRepository;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\PropertyRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ConnectionPoller;
use App\Service\ControlPlanner;
use App\Service\Demo\DemoControlHistory;
use App\Service\Demo\DemoInstaller;
use App\Service\Demo\DemoRemoval;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\DemoRequest;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Der erzeugte Beispielbestand.
 *
 * Derselbe Startwert ergibt denselben Bestand. Das ist die Zusage, ohne die der Rest
 * wertlos wäre: Nur so lässt sich eine Auswertung gegen einen erwarteten Wert prüfen, und
 * nur so sieht man einem geänderten Ergebnis an, dass die Verdichtung sich geändert hat und
 * nicht die Zufallszahl.
 *
 * Die Uhr steht. Der Bestand hängt am Zeitpunkt seiner Entstehung; ohne angehaltene Uhr
 * wäre er im Januar ein anderer als im Juli, und feste Erwartungswerte gäbe es nicht.
 *
 * Geprüft wird ein kurzer Zeitraum, ein ganzes Jahr gehört nicht in eine Prüfstrecke. Was
 * ein Jahr davon unterscheidet, ist die Anzahl der Zeilen und nicht
 * das Verfahren.
 */
final class DemoInstallerTest extends KernelTestCase
{
    use CreatesStructure;

    /** Mitten im Winter: Ohne Heizbetrieb hätte die Gegenüberstellung nichts zu zeigen. */
    private const string FROZEN = '2026-01-20 09:00:00';

    /**
     * So lang ist der geprüfte Bestand.
     *
     * Kurz, aber nicht zu kurz: Sieben Tage ergeben drei Perioden zu je drei Tagen, und die
     * letzten beiden liegen in der Messreihe. Ein ganzes Jahr bräuchte je Prüfung ein Vielfaches.
     */
    private const int DAYS = 7;

    /** Der Raum, dessen Verbrauch springt, ohne dass mehr geheizt worden wäre. */
    private const string CONSPICUOUS = 'Arbeitszimmer';

    public function testTheStockCarriesEverythingOneNeedsToLookAround(): void
    {
        $property = $this->install();

        self::assertTrue($property->isDemo());
        self::assertCount(6, $this->service(RoomRepository::class)->findAll());
        self::assertCount(10, $this->service(SmartHomeDeviceRepository::class)->findForProperty($property));
        self::assertCount(3, $this->service(BillingPeriodRepository::class)->findForProperty($property));
        self::assertCount(2, $this->service(ControlCommandGroupRepository::class)->findLatest($property));
        // Ein Wettertag je Tag des Bestands, den angebrochenen mitgezählt.
        self::assertSame(self::DAYS + 1, $this->rowsIn('app_weather_measurement'));
    }

    public function testTheConnectionsLookPolled(): void
    {
        $property = $this->install();

        $end = DemoRequest::forDays(1, self::DAYS, new \DateTimeImmutable(self::FROZEN))->until;

        // Ohne einen letzten geglückten Zugriff stünde über zwei Jahren Messwerten die
        // Zeile „noch keine Abfrage geglückt" — der Zustand der Anlage widerspräche dem,
        // was unter ihm zu sehen ist.
        foreach ($this->service(SmartHomeConnectionRepository::class)->findFor($property) as $connection) {
            self::assertSame(ConnectionState::Ok, $connection->getState());
            self::assertEquals($end, $connection->getLastSuccessAt());
            // Der Takt der Verbindung ist der der Reihe. Steht dort die Vorgabe der
            // Anwendung, gilt jede Kachel schon beim Anlegen als veraltet.
            self::assertSame('PT'.DemoRequest::STEP_MINUTES.'M', $connection->getPollInterval());
        }
    }

    public function testEveryControllableDeviceKnowsItsRange(): void
    {
        $property = $this->install();
        $controllable = 0;

        foreach ($this->service(SmartHomeDeviceRepository::class)->findForProperty($property) as $device) {
            if (!$device->can(Capability::TemperatureWrite)) {
                continue;
            }

            ++$controllable;
            // Ohne Regelbereich weist die Vorschau jeden Regler ab, und der Bestand zeigt
            // von allem etwas — nur nicht das Steuern.
            self::assertNotNull($device->getTargetRange(), $device->getName());
        }

        self::assertGreaterThan(0, $controllable);
    }

    public function testTheStockCanBePolledAndControlled(): void
    {
        $property = $this->install();
        $written = 0;

        foreach ($this->service(SmartHomeConnectionRepository::class)->findFor($property) as $connection) {
            $written += $this->service(ConnectionPoller::class)->poll($connection)->written;
        }

        // Ohne die Zuordnung über die Adresse meldete die Abfrage „0 Werte von 6 Geräten":
        // Die Attrappe kannte `fake-1`, der Bestand `demo-bedroom`.
        self::assertGreaterThan(0, $written);
    }

    public function testThePreviewFindsSomethingToDoInTheStock(): void
    {
        $property = $this->install();
        $thermostats = array_values(array_filter(
            $this->service(SmartHomeDeviceRepository::class)->findForProperty($property),
            static fn (SmartHomeDevice $device): bool => $device->can(Capability::TemperatureWrite),
        ));

        $plan = $this->service(ControlPlanner::class)->absolute($property, $thermostats, 20.0);

        // Wer die Anwendung ohne Hardware ausprobiert, sieht hier das Kernstück der
        // Steuerung. Wies die Vorschau jedes Gerät ab, zeigte der Bestand von allem etwas —
        // nur nicht das Steuern.
        self::assertNotEmpty($plan->changes);
    }

    public function testTheWeatherCarriesItsDegreeDays(): void
    {
        $this->install();

        // Der geprüfte Zeitraum liegt mitten im Winter. Stünde hier eine Null, rechnete
        // alles Wetterbereinigte des Bestands gegen sie: Verbrauch je Heizgradtag, die
        // Hochrechnung und die Gegenüberstellung von Heizbedarf und Heizdauer.
        self::assertGreaterThan(
            0.0,
            (float) $this->database()->fetchOne('SELECT sum(degree_days) FROM app_weather_measurement'),
        );
        self::assertSame(
            0,
            (int) $this->database()->fetchOne('SELECT COUNT(*) FROM app_weather_measurement WHERE heating_limit = 0'),
        );
    }

    public function testTheAggregatesComeFromTheRealPaths(): void
    {
        $this->install();

        // Verdichtung und Heizintervalle sind nicht danebengeschrieben, sondern von den
        // Diensten gerechnet, die auch nachts laufen. Ein Bestand mit eigenen Aggregaten
        // verdeckte einen Fehler in der Verdichtung, statt ihn zu zeigen.
        self::assertGreaterThan(0, $this->rowsIn('app_measurement'));
        self::assertGreaterThan(0, $this->rowsIn('app_daily_statistic'));
        self::assertGreaterThan(0, $this->rowsIn('app_monthly_statistic'));
        self::assertGreaterThan(0, $this->rowsIn('app_heating_interval'));
    }

    public function testTheSameSeedYieldsTheSameStock(): void
    {
        $this->install(seed: 7);
        $first = $this->fingerprint();

        $this->service(DemoRemoval::class)->remove();
        $this->install(seed: 7);

        self::assertSame($first, $this->fingerprint());
    }

    public function testAnotherSeedYieldsAnotherStock(): void
    {
        $this->install(seed: 7);
        $first = $this->fingerprint();

        $this->service(DemoRemoval::class)->remove();
        $this->install(seed: 8);

        // Das Wetter ist ein anderes, und damit ist es der ganze Bestand.
        self::assertNotSame($first, $this->fingerprint());
    }

    public function testTheSeriesFollowsTheDayInsteadOfRattling(): void
    {
        $this->install();

        $night = $this->averageAt(3);
        $day = $this->averageAt(14);

        // Nachtabsenkung: Am frühen Morgen ist es kühler als am Nachmittag. Aus
        // Zufallszahlen käme dieser Unterschied nicht heraus.
        self::assertGreaterThan($night + 0.5, $day);
    }

    public function testOneRoomConsumesMoreWithoutHavingHeatedMore(): void
    {
        $property = $this->install();
        $periods = $this->service(BillingPeriodRepository::class)->findForProperty($property);
        $latest = $periods[0];
        $previous = $periods[1];

        $now = $this->consumptionOf($latest->getId(), self::CONSPICUOUS);
        $before = $this->consumptionOf($previous->getId(), self::CONSPICUOUS);
        $other = $this->consumptionOf($latest->getId(), 'Wohnzimmer') / $this->consumptionOf($previous->getId(), 'Wohnzimmer');

        // Der eine Raum springt um die Hälfte, die anderen bleiben, wo sie waren. Genau
        // diesen Abstand stellt die Gegenüberstellung der Heizaktivität gegenüber.
        self::assertGreaterThan(1.4, $now / $before);
        self::assertLessThan(1.2, $other);
    }

    public function testTheStockKnowsAnEstimatedReadingAndADeviceChange(): void
    {
        $this->install();
        $readings = $this->service(MeterReadingRepository::class)->findAll();

        $estimated = array_filter($readings, static fn ($reading): bool => $reading->isEstimated());
        self::assertCount(1, $estimated);
        // Der Gerätewechsel: zwei Ablesungen für einen Raum in einer Periode.
        self::assertSame(1, $this->rowsIn('app_device_history'));
    }

    public function testTheWorkerBuildsTheStockToo(): void
    {
        self::bootKernel();
        static::getContainer()->set(ClockInterface::class, new MockClock(self::FROZEN));

        $this->service(InstallDemoHandler::class)(new InstallDemo(3, 3));

        // Derselbe Weg wie an der Konsole, nur aus der Warteschlange heraus.
        self::assertTrue($this->service(DemoRemoval::class)->exists());
        self::assertGreaterThan(0, $this->rowsIn('app_measurement'));
    }

    public function testTheHistoryNamesTheValueThatWasSet(): void
    {
        $property = $this->install();
        $groups = $this->service(ControlCommandGroupRepository::class)->findLatest($property);

        foreach ($groups as $group) {
            foreach ($group->getCommands() as $command) {
                // Unter einem anderen Namen stünde im Verlauf „nichts gesetzt" neben einem
                // ausgeführten Befehl, und die Rücknahme fiele auf den Vorzustand zurück.
                self::assertArrayHasKey('celsius', $command->getParameters());
            }
        }

        self::assertNotEmpty($groups);
    }

    public function testWithoutThermostatsThereIsNoHistory(): void
    {
        $property = $this->install();
        $before = $this->rowsIn('app_control_group');

        // Eine Anlage ohne stellbares Gerät hat keine Steuerungshistorie — und das ist
        // kein Fehler, sondern der Zustand vor dem ersten Thermostat.
        $this->service(DemoControlHistory::class)->install(
            $property,
            [],
            DemoRequest::forDays(1, self::DAYS, new \DateTimeImmutable(self::FROZEN)),
        );

        self::assertSame($before, $this->rowsIn('app_control_group'));
    }

    public function testRealDataStandsInTheWay(): void
    {
        self::bootKernel();
        $installer = $this->service(DemoInstaller::class);

        self::assertFalse($installer->hasRealData());

        $this->createProperty('Echtes Haus');

        self::assertTrue($installer->hasRealData());
    }

    public function testTheRemovalTakesTheDemoAndLeavesTheRest(): void
    {
        self::bootKernel();
        $real = $this->createProperty('Echtes Haus');
        $this->createRoom($this->createUnit($real, 'Wohnung'), 'Wohnzimmer');
        $before = $this->rowCounts();
        $log = $this->rowsIn('app_audit_log');

        $this->install();
        $this->service(DemoRemoval::class)->remove();

        // Jede Tabelle steht wieder so da wie vorher. Diese Zählung ist der Wächter über
        // die Löschliste: Kommt eine Tabelle dazu, in die der Bestand schreibt, und fehlt
        // sie in der Liste, schlägt genau hier etwas fehl.
        self::assertSame($before, $this->rowCounts());
        self::assertCount(1, $this->service(PropertyRepository::class)->findAll());
        // Das Änderungsprotokoll wird nicht mitgelöscht: Ein Protokoll, das die eigene
        // Löschung nicht überlebt, ist keines.
        self::assertGreaterThan($log, $this->rowsIn('app_audit_log'));
    }

    /**
     * Legt den Bestand an — mit angehaltener Uhr und kurzem Zeitraum.
     */
    private function install(int $seed = 1): Property
    {
        if (!static::$booted) {
            self::bootKernel();
            static::getContainer()->set(ClockInterface::class, new MockClock(self::FROZEN));
        }

        return $this->service(DemoInstaller::class)->install(
            DemoRequest::forDays($seed, self::DAYS, new \DateTimeImmutable(self::FROZEN)),
        );
    }

    /**
     * Ein Abdruck über die ganze Messreihe.
     *
     * Er vergleicht Zeile für Zeile, ohne sie einzeln herüberzuholen: Zwei Bestände mit
     * demselben Startwert haben denselben Abdruck, und ein einziger geänderter Wert
     * verändert ihn.
     */
    private function fingerprint(): string
    {
        return (string) $this->database()->fetchOne(
            "SELECT md5(string_agg(metric || ':' || value || ':' || measured_at, '|' ORDER BY device_id, metric, measured_at)) FROM app_measurement",
        );
    }

    /**
     * Die mittlere gemessene Temperatur zu einer Stunde des Tages, über alle Räume.
     */
    private function averageAt(int $hour): float
    {
        return (float) $this->database()->fetchOne(
            "SELECT avg(value) FROM app_measurement WHERE metric = 'temperature' AND EXTRACT(HOUR FROM measured_at AT TIME ZONE 'Europe/Berlin') = :hour",
            ['hour' => $hour],
        );
    }

    private function consumptionOf(?int $period, string $room): float
    {
        return (float) $this->database()->fetchOne(
            'SELECT COALESCE(sum(r.consumption), 0) FROM app_meter_reading r JOIN app_meter_device d ON d.id = r.device_id JOIN app_room o ON o.id = d.room_id WHERE r.period_id = :period AND o.name = :room',
            ['period' => $period, 'room' => $room],
        );
    }

    /**
     * Wie viele Zeilen in jeder Tabelle der Anwendung stehen.
     *
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];

        foreach ($this->database()->createSchemaManager()->listTableNames() as $table) {
            // Das Änderungsprotokoll bleibt außen vor: Es wird nie gelöscht, auch nicht
            // mit dem Bestand, über den es berichtet.
            if (str_starts_with($table, 'app_') && 'app_audit_log' !== $table) {
                $counts[$table] = $this->rowsIn($table);
            }
        }

        return $counts;
    }

    private function rowsIn(string $table): int
    {
        return (int) $this->database()->fetchOne('SELECT COUNT(*) FROM "'.$table.'"');
    }

    private function database(): Connection
    {
        return $this->service(EntityManagerInterface::class)->getConnection();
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
