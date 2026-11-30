<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Measurement;
use App\Entity\SmartHomeConnection;
use App\Entity\Unit;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\BillingDocumentRepository;
use App\Repository\DailyStatisticRepository;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\SampleBilling;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Die Konsolenwerkzeuge, die ohne Oberfläche auskommen müssen.
 *
 * Ein Probelauf rechnet richtig und schreibt nichts. Ein zweiter Rechenweg für den
 * Probelauf sagte etwas anderes voraus, als der Lauf danach tut; deshalb läuft hier
 * dasselbe wie sonst, nur in einer Transaktion, die zurückgenommen wird.
 *
 * Erkunden ist nicht übernehmen. Wer sehen will, was eine Anlage meldet, soll das tun
 * können, ohne dass die Anwendung dabei Geräte anlegt.
 */
final class ConsoleToolsTest extends KernelTestCase
{
    use CreatesStructure;

    public function testTheDiscoveryShowsWhatTheInstallationOffersWithoutAdopting(): void
    {
        self::bootKernel();
        $connection = $this->connection();

        $tester = $this->console('app:devices:discover', ['connection' => (int) $connection->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('fake-1', $tester->getDisplay());
        // Übernommen wird nichts: Das entscheidet ein Mensch.
        self::assertStringContainsString('nein', $tester->getDisplay());
    }

    public function testAnUnknownConnectionIsSaidSo(): void
    {
        self::bootKernel();

        $tester = $this->console('app:devices:discover', ['connection' => 999_999]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('gibt es nicht', $tester->getDisplay());
    }

    public function testTheDryRunOfTheAggregationWritesNothing(): void
    {
        self::bootKernel();
        $this->measureYesterday();
        $yesterday = $this->now()->modify('-1 day')->format('Y-m-d');

        $tester = $this->console('app:aggregate', ['--from' => $yesterday, '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Probelauf', $tester->getDisplay());
        self::assertStringContainsString('verdichtet', $tester->getDisplay());
        self::assertSame([], $this->service(DailyStatisticRepository::class)->findAll());
    }

    public function testWithoutTheDryRunTheAggregationWrites(): void
    {
        self::bootKernel();
        $this->measureYesterday();
        $yesterday = $this->now()->modify('-1 day')->format('Y-m-d');

        $this->console('app:aggregate', ['--from' => $yesterday]);

        self::assertNotSame([], $this->service(DailyStatisticRepository::class)->findAll());
    }

    public function testTheBillingImportReadsAndSaysWhatItFound(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $file = SampleBilling::file(SampleBilling::firstYear());

        $tester = $this->console('app:billing:import', ['file' => $file, 'unit' => (int) $unit->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Erkannt', $tester->getDisplay());
        self::assertCount(1, $this->service(BillingDocumentRepository::class)->findAll());

        SampleBilling::purge(SampleBilling::directory());
    }

    public function testTheDryRunOfTheBillingImportLeavesNothingBehind(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $file = SampleBilling::file(SampleBilling::firstYear());

        $tester = $this->console('app:billing:import', ['file' => $file, 'unit' => (int) $unit->getId(), '--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Probelauf', $tester->getDisplay());
        self::assertSame([], $this->service(BillingDocumentRepository::class)->findAll());

        SampleBilling::purge(SampleBilling::directory());
    }

    public function testTheBillingImportAdoptsOnDemand(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $file = SampleBilling::file(SampleBilling::firstYear());

        $tester = $this->console('app:billing:import', ['file' => $file, 'unit' => (int) $unit->getId(), '--adopt' => true]);

        // Übernommen wird nur auf Verlangen — und dann sagt der Befehl, was daraus wurde.
        self::assertStringContainsString('Posten', $tester->getDisplay());

        SampleBilling::purge(SampleBilling::directory());
    }

    public function testAnInstallationWithoutDevicesSaysSo(): void
    {
        self::bootKernel();
        $connection = $this->connection();
        $this->service(FakeSmartHomeProvider::class)->useLandscape([]);

        $tester = $this->console('app:devices:discover', ['connection' => (int) $connection->getId()]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Gerät', $tester->getDisplay());
    }

    public function testTheBillingImportSaysWhenTheFileIsMissing(): void
    {
        self::bootKernel();
        $unit = $this->unit();

        $tester = $this->console('app:billing:import', ['file' => '/gibt/es/nicht.pdf', 'unit' => (int) $unit->getId()]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Datei gibt es nicht', $tester->getDisplay());
    }

    public function testTheBillingImportSaysWhenTheUnitIsMissing(): void
    {
        self::bootKernel();
        $file = SampleBilling::file(SampleBilling::firstYear());

        $tester = $this->console('app:billing:import', ['file' => $file, 'unit' => 999_999]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Einheit gibt es nicht', $tester->getDisplay());

        SampleBilling::purge(SampleBilling::directory());
    }

    /**
     * @param array<string, int|string|bool> $input
     */
    private function console(string $name, array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find($name));
        $tester->execute($input);

        return $tester;
    }

    private function connection(): SmartHomeConnection
    {
        $connection = new SmartHomeConnection($this->createProperty('Haus'), 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $connection;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function measureYesterday(): void
    {
        $device = $this->service(DeviceDiscovery::class)->adopt($this->connection(), ['fake-1' => null])[0];

        $this->service(MeasurementRepository::class)->saveAll([
            new Measurement($device, $this->now()->modify('-1 day')->setTime(12, 0), MeasurementMetric::Temperature, 21.0),
        ]);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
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
