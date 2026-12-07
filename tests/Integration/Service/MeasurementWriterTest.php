<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\MeasurementMetric;
use App\Enum\OperatingMode;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\DeviceReading;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\MeasurementWriter;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Das Schreiben der Messwerte.
 *
 * Zwei Zusagen tragen: Was fehlt, erzeugt keine Zeile — und derselbe Punkt zweimal bleibt
 * ein Punkt.
 */
final class MeasurementWriterTest extends KernelTestCase
{
    use CreatesStructure;

    private const string MOMENT = '2026-08-30 12:00:00';

    public function testItWritesWhatTheDeviceReported(): void
    {
        self::bootKernel();
        $device = $this->device();

        $written = $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [
                Capability::TemperatureRead->value => 20.5,
                Capability::TemperatureTarget->value => 21.0,
            ]),
        ]]);

        self::assertSame(2, $written);
        self::assertCount(2, $this->measurements()->findBy(['device' => $device]));
    }

    public function testAMissingValueCreatesNoRow(): void
    {
        self::bootKernel();
        $device = $this->device();

        // Eine unvollständige Antwort: Das Ventil fehlt. Es entsteht keine Zeile — kein
        // Nullwert, keine Wiederholung des letzten Werts.
        $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::TemperatureRead->value => 20.5]),
        ]]);

        $metrics = $this->measurements()->metricsAt($device, new \DateTimeImmutable(self::MOMENT));

        self::assertSame([MeasurementMetric::Temperature->value], $metrics);
    }

    public function testTheSameMessageTwiceWritesOneValue(): void
    {
        self::bootKernel();
        $device = $this->device();
        $batch = [[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::TemperatureRead->value => 20.5]),
        ]];

        self::assertSame(1, $this->writer()->write($batch));
        self::assertSame(0, $this->writer()->write($batch), 'Derselbe Punkt entsteht nicht zweimal.');
        self::assertCount(1, $this->measurements()->findBy(['device' => $device]));
    }

    public function testAnOpenWindowIsStoredAsANumberAndKeepsItsMeaning(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::WindowRead->value => true]),
        ]]);

        $measurement = $this->measurements()->findOneBy(['device' => $device, 'metric' => MeasurementMetric::Window]);

        self::assertNotNull($measurement);
        self::assertSame(1.0, $measurement->getValue());
        self::assertSame('', $measurement->getUnit());
    }

    public function testAHeatDemandIsStoredAsANumber(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::HeatingRead->value => true]),
        ]]);

        $measurement = $this->measurements()->findOneBy(['device' => $device, 'metric' => MeasurementMetric::Heating]);

        self::assertNotNull($measurement);
        self::assertSame(1.0, $measurement->getValue());
    }

    public function testPreheatingIsStoredAsANumber(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::PreheatRead->value => true]),
        ]]);

        $measurement = $this->measurements()->findOneBy(['device' => $device, 'metric' => MeasurementMetric::Preheat]);

        self::assertNotNull($measurement);
        self::assertSame(1.0, $measurement->getValue());
    }

    public function testTheOperatingModeIsStoredAsItsCode(): void
    {
        self::bootKernel();
        $device = $this->device();

        $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::ModeRead->value => 'auto']),
        ]]);

        $measurement = $this->measurements()->findOneBy(['device' => $device, 'metric' => MeasurementMetric::Mode]);

        self::assertNotNull($measurement);
        self::assertSame(OperatingMode::Automatic, OperatingMode::fromCode((int) $measurement->getValue()));
    }

    public function testAnUnknownModeIsNotRecordedAtAll(): void
    {
        self::bootKernel();
        $device = $this->device();

        // Lieber keine Zeile als eine auf eine bekannte Art gerundete: Was die Anwendung
        // nicht kennt, deutet sie nicht.
        $written = $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, [Capability::ModeRead->value => 'nachtabsenkung-spezial']),
        ]]);

        self::assertSame(0, $written);
    }

    public function testAValueWithoutAMetricIsSkipped(): void
    {
        self::bootKernel();
        $device = $this->device();

        $written = $this->writer()->write([[
            'device' => $device,
            'reading' => $this->reading($device, ['etwas.unbekanntes' => 42.0]),
        ]]);

        self::assertSame(0, $written);
    }

    public function testTheMomentOfAChangeIsStoredOnceAsItsOwnPoint(): void
    {
        self::bootKernel();
        $device = $this->device();
        $changed = new \DateTimeImmutable(self::MOMENT.' -3 minutes');
        $reading = new DeviceReading(
            $device->getExternalId(),
            new \DateTimeImmutable(self::MOMENT),
            [Capability::WindowRead->value => true],
            [Capability::WindowRead->value => $changed],
        );

        $this->writer()->write([['device' => $device, 'reading' => $reading]]);
        // Die nächste Abfrage meldet denselben Wechsel erneut.
        $this->writer()->write([['device' => $device, 'reading' => new DeviceReading(
            $device->getExternalId(),
            new \DateTimeImmutable(self::MOMENT.' +5 minutes'),
            [Capability::WindowRead->value => true],
            [Capability::WindowRead->value => $changed],
        )]]);

        $points = $this->measurements()->findBy(['device' => $device, 'metric' => MeasurementMetric::Window], ['measuredAt' => 'ASC']);

        self::assertCount(3, $points);
        self::assertSame($changed->getTimestamp(), $points[0]->getMeasuredAt()->getTimestamp());
    }

    public function testTheMomentIsTheOneOfTheReadingAndNotOfTheWrite(): void
    {
        self::bootKernel();
        $device = $this->device();
        $moment = new \DateTimeImmutable('2026-01-01 06:30:00');

        $this->writer()->write([[
            'device' => $device,
            'reading' => new DeviceReading($device->getExternalId(), $moment, [Capability::TemperatureRead->value => 19.0]),
        ]]);

        $measurement = $this->measurements()->findOneBy(['device' => $device]);

        self::assertNotNull($measurement);
        self::assertSame($moment->getTimestamp(), $measurement->getMeasuredAt()->getTimestamp());
    }

    /**
     * @param array<string, float|int|bool|string> $values
     */
    private function reading(SmartHomeDevice $device, array $values): DeviceReading
    {
        return new DeviceReading($device->getExternalId(), new \DateTimeImmutable(self::MOMENT), $values);
    }

    private function device(): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
    }

    private function writer(): MeasurementWriter
    {
        return $this->service(MeasurementWriter::class);
    }

    private function measurements(): MeasurementRepository
    {
        return $this->service(MeasurementRepository::class);
    }
}
