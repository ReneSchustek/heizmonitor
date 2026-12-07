<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Export;

use App\Entity\DailyStatistic;
use App\Entity\ExportJob;
use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\ExportFormat;
use App\Enum\ExportState;
use App\Enum\ExportSubject;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Message\RunExport;
use App\MessageHandler\RunExportHandler;
use App\Repository\ExportJobRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\Export\ExportRunner;
use App\Service\Export\ExportSource;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\ExportRequest;
use App\ValueObject\StatisticValues;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Ausgabe der eigenen Daten.
 *
 * Jede Zeile trägt ihre Herkunft als eigene Spalte. In einer Tabellenkalkulation gibt es
 * keine Fußzeile, auf die sich jemand berufen könnte, und ein hochgerechneter Wert ohne
 * Kennzeichnung wäre dort nicht als Prognose erkennbar.
 *
 * CSV kommt deutsch heraus: Semikolon als Trenner, Komma als Dezimaltrenner und eine
 * Byte-Order-Marke am Anfang. Sonst zerlegt eine Tabellenkalkulation jede Dezimalzahl in zwei
 * Spalten und macht aus „Küche" ein „KÃ¼che".
 */
final class ExportRunnerTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Room $room;

    private SmartHomeDevice $device;

    public function testACsvCarriesItsHeaderItsMarkerAndItsRows(): void
    {
        $this->prepare();
        $job = $this->execute(ExportSubject::Measurements, ExportFormat::Csv);
        $content = $this->contentOf($job);

        self::assertSame(ExportState::Ready, $job->getState());
        self::assertSame(2, $job->getRows());
        self::assertStringStartsWith("\u{FEFF}", $content);
        self::assertStringContainsString('"Gemessen am";Gerät;Raum', $content);
        // Die Herkunft steht als Spalte da, nicht als Fußnote.
        self::assertStringContainsString('Herkunft;Prognose', $content);
        self::assertStringContainsString('measured;nein', $content);
    }

    public function testACsvWritesGermanDecimalsAndKeepsIdentifiersWhole(): void
    {
        $this->prepare();
        $content = $this->contentOf($this->execute(ExportSubject::Measurements, ExportFormat::Csv));

        // 21,5 statt 21.5 — sonst zerlegt eine deutsche Tabellenkalkulation die Zahl.
        self::assertStringContainsString('21,5', $content);
        self::assertStringNotContainsString('21.5', $content);
        self::assertMatchesRegularExpression('/\n\d+;/', $content);
    }

    public function testAJsonExportIsAFieldOfObjectsWithEnglishKeys(): void
    {
        $this->prepare();
        $job = $this->execute(ExportSubject::Measurements, ExportFormat::Json);
        $rows = json_decode($this->contentOf($job), true, 8, \JSON_THROW_ON_ERROR);

        self::assertIsArray($rows);
        self::assertCount(2, $rows);
        self::assertArrayHasKey('measuredAt', $rows[0]);
        self::assertSame('measured', $rows[0]['origin']);
    }

    public function testAWorkbookIsWrittenAsAWorkbook(): void
    {
        $this->prepare();
        $job = $this->execute(ExportSubject::Measurements, ExportFormat::Xlsx);

        // Eine Arbeitsmappe ist ein Archiv; ihre ersten beiden Zeichen sagen es.
        self::assertStringStartsWith('PK', $this->contentOf($job));
        self::assertSame(2, $job->getRows());
        self::assertGreaterThan(0, (int) $job->getByteSize());
    }

    #[DataProvider('subjects')]
    public function testEverySubjectCanBeWritten(ExportSubject $subject): void
    {
        $this->prepare();
        $job = $this->execute($subject, ExportFormat::Csv);

        self::assertSame(ExportState::Ready, $job->getState(), (string) $job->getProblem());
        self::assertNotNull($this->runner()->pathOf($job));
    }

    /**
     * @return iterable<string, array{ExportSubject}>
     */
    public static function subjects(): iterable
    {
        foreach (ExportSubject::cases() as $subject) {
            yield $subject->value => [$subject];
        }
    }

    public function testAMovedDeviceKeepsItsEarlierValuesInTheOldRoom(): void
    {
        $this->prepare();
        $other = $this->createRoom($this->room->getUnit(), 'Abstellkammer');
        $this->service(DeviceRooms::class)->place($this->device, $other, $this->now()->modify('+1 minute'));

        $before = $this->execute(ExportSubject::Measurements, ExportFormat::Csv, ['room' => $this->room->getId()]);
        $after = $this->execute(ExportSubject::Measurements, ExportFormat::Csv, ['room' => $other->getId()]);

        self::assertSame(2, $before->getRows());
        self::assertSame(0, $after->getRows());
    }

    public function testAFilterNarrowsTheRows(): void
    {
        $this->prepare();
        $other = $this->createRoom($this->room->getUnit(), 'Abstellkammer');

        $job = $this->execute(ExportSubject::Measurements, ExportFormat::Csv, ['room' => $other->getId()]);

        self::assertSame(0, $job->getRows());
    }

    public function testARunOverAnUnknownFormatEndsAsAFailureAndNotAsACrash(): void
    {
        $this->prepare();

        // Ein Auftrag, dessen Filter unlesbar ist: Der Lauf bleibt sichtbar und sagt, was
        // war — statt eine Ausnahme in einen Arbeiter zu werfen, den niemand ansieht.
        $job = new ExportJob(
            $this->property,
            ExportSubject::Measurements,
            ExportFormat::Csv,
            ['subject' => 'gibtsnicht'],
            $this->now(),
        );
        $this->jobs()->save($job);
        $this->runner()->run($job);

        self::assertSame(ExportState::Failed, $job->getState());
        self::assertNotNull($job->getProblem());
    }

    public function testTheRowsAreCountedTheSameWayTwice(): void
    {
        $this->prepare();
        $request = new ExportRequest(ExportSubject::Measurements, ExportFormat::Csv, (int) $this->property->getId());

        self::assertSame(2, $this->service(ExportSource::class)->count($request));
        self::assertSame(2, $this->execute(ExportSubject::Measurements, ExportFormat::Csv)->getRows());
    }

    public function testADiscardedRunLosesItsFile(): void
    {
        $this->prepare();
        $job = $this->execute(ExportSubject::Measurements, ExportFormat::Csv);
        $path = $this->runner()->pathOf($job);

        self::assertNotNull($path);
        $this->runner()->discard($job);

        self::assertFileDoesNotExist($path);
        // Ein zweites Verwerfen ist kein Fehler.
        $this->runner()->discard($job);
    }

    public function testAPeriodNarrowsTheRowsToItsOwnDays(): void
    {
        $this->prepare();
        $tomorrow = $this->now()->modify('+1 day')->format(\DATE_ATOM);

        $inside = $this->execute(ExportSubject::Measurements, ExportFormat::Csv, [
            'from' => $this->now()->modify('-1 day')->format(\DATE_ATOM),
            'until' => $tomorrow,
        ]);
        $after = $this->execute(ExportSubject::Measurements, ExportFormat::Csv, ['from' => $tomorrow]);

        // Das Ende schließt aus: Was danach liegt, gehört nicht mehr dazu.
        self::assertSame(2, $inside->getRows());
        self::assertSame(0, $after->getRows());
    }

    public function testAPeriodAlsoNarrowsTheSubjectsThatCountInDays(): void
    {
        $this->prepare();
        $manager = $this->service(EntityManagerInterface::class);
        $today = $this->now()->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');
        $manager->persist(new DailyStatistic(new \DateTimeImmutable($today), new StatisticValues(2, '21.75'), Aggregation::VERSION, $this->now(), $this->device));
        $manager->flush();

        $job = $this->execute(ExportSubject::Statistics, ExportFormat::Csv, [
            'from' => $this->now()->modify('-1 day')->format(\DATE_ATOM),
            'until' => $this->now()->modify('+1 day')->format(\DATE_ATOM),
        ]);
        $after = $this->execute(ExportSubject::Statistics, ExportFormat::Csv, [
            'from' => $this->now()->modify('+1 day')->format(\DATE_ATOM),
        ]);

        // Tageswerte hängen an einem Datum, nicht an einem Zeitpunkt. Ob der Zeitraum sie
        // wirklich eingrenzt, zeigt erst der zweite Lauf dahinter: Er findet nichts.
        self::assertSame(ExportState::Ready, $job->getState(), (string) $job->getProblem());
        self::assertGreaterThan(0, $job->getRows());
        self::assertSame(0, $after->getRows());
    }

    public function testTheWorkerWritesTheFileOfAQueuedRun(): void
    {
        $this->prepare();
        $request = new ExportRequest(ExportSubject::Measurements, ExportFormat::Csv, (int) $this->property->getId());
        $job = new ExportJob($this->property, ExportSubject::Measurements, ExportFormat::Csv, $request->toArray(), $this->now());
        $this->jobs()->save($job);

        $this->service(RunExportHandler::class)(new RunExport((int) $job->getId()));

        self::assertSame(ExportState::Ready, $job->getState());
        self::assertNotNull($job->getFinishedAt());
        // Von der Konsole angestoßen: Es gibt niemanden, der danach gefragt hätte.
        self::assertNull($job->getRequestedBy());
    }

    public function testAVanishedRunIsNoFailureForTheWorker(): void
    {
        $this->prepare();

        // Zwischen Auftrag und Verarbeitung entfernt: Wer ihn entfernt hat, wollte das.
        $this->service(RunExportHandler::class)(new RunExport(999_999));

        self::assertSame([], $this->jobs()->findForProperty($this->property));
    }

    /**
     * @param array<string, mixed> $filter
     */
    private function execute(ExportSubject $subject, ExportFormat $format, array $filter = []): ExportJob
    {
        $request = new ExportRequest($subject, $format, (int) $this->property->getId());
        $job = new ExportJob($this->property, $subject, $format, [...$request->toArray(), ...$filter], $this->now());

        $this->jobs()->save($job);
        $this->runner()->run($job);

        return $job;
    }

    private function contentOf(ExportJob $job): string
    {
        $path = $this->runner()->pathOf($job);
        self::assertNotNull($path);

        return (string) file_get_contents($path);
    }

    private function prepare(): void
    {
        self::bootKernel();
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Küche');

        $connection = new SmartHomeConnection($this->property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $this->device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        // Vor den Messwerten eingehängt: Der Raum einer Zeile ist der, der damals galt.
        $this->service(DeviceRooms::class)->place($this->device, $this->room, $this->now()->modify('-1 day'));

        $manager = $this->service(EntityManagerInterface::class);
        $moment = $this->now();

        foreach ([21.5, 22.0] as $index => $value) {
            $manager->persist(new Measurement(
                $this->device,
                $moment->modify(\sprintf('-%d minutes', $index * 5)),
                MeasurementMetric::Temperature,
                $value,
            ));
        }

        $manager->flush();
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function runner(): ExportRunner
    {
        return $this->service(ExportRunner::class);
    }

    private function jobs(): ExportJobRepository
    {
        return $this->service(ExportJobRepository::class);
    }
}
