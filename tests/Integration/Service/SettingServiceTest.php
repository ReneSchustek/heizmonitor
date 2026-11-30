<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Repository\SettingRepository;
use App\Service\SettingCatalog;
use App\Service\SettingService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Der Zugriff auf die Einstellungen.
 *
 * Die wichtigste Aussage steht im letzten Test: Wer eine Einstellung mit der falschen Art
 * liest, bekommt keinen Ersatzwert, sondern einen Fehler. Ein stiller Ersatzwert wäre eine
 * Zahl, die niemand mehr hinterfragt.
 */
final class SettingServiceTest extends KernelTestCase
{
    public function testAnUntouchedSettingCarriesItsDefault(): void
    {
        self::bootKernel();

        self::assertSame('EUR', $this->settings()->getText('billing.currency'));
        self::assertTrue($this->settings()->isDefault('billing.currency'));
    }

    public function testAnUntouchedSettingHasNoRowAtAll(): void
    {
        self::bootKernel();
        $this->settings()->getText('billing.currency');

        // Eine Installation, die beim Start alle Vorgaben einträgt, hätte zwei Wahrheiten.
        self::assertSame(0, (int) $this->service(Connection::class)->fetchOne('SELECT COUNT(*) FROM app_setting'));
    }

    public function testAChangedSettingWins(): void
    {
        self::bootKernel();

        $this->settings()->set('billing.currency', 'CHF', null);

        self::assertSame('CHF', $this->settings()->getText('billing.currency'));
        self::assertFalse($this->settings()->isDefault('billing.currency'));
    }

    public function testChangingTwiceLeavesOneRow(): void
    {
        self::bootKernel();

        $this->settings()->set('billing.currency', 'CHF', null);
        $this->settings()->set('billing.currency', 'USD', null);

        self::assertSame('USD', $this->settings()->getText('billing.currency'));
        self::assertSame(1, (int) $this->service(Connection::class)->fetchOne('SELECT COUNT(*) FROM app_setting'));
    }

    public function testResettingBringsTheDefaultBack(): void
    {
        self::bootKernel();
        $this->settings()->set('billing.currency', 'CHF', null);

        $this->settings()->restoreDefault('billing.currency');

        self::assertSame('EUR', $this->settings()->getText('billing.currency'));
        self::assertTrue($this->settings()->isDefault('billing.currency'));
    }

    public function testResettingSomethingUntouchedDoesNothing(): void
    {
        self::bootKernel();

        $this->settings()->restoreDefault('billing.currency');

        self::assertTrue($this->settings()->isDefault('billing.currency'));
    }

    public function testADurationComesBackAsADuration(): void
    {
        self::bootKernel();

        self::assertSame(5, $this->settings()->getDuration('polling.interval')->i);
    }

    public function testANumberComesBackAsANumber(): void
    {
        self::bootKernel();

        // Das Verzeichnis der Anwendung enthält keine Einstellung vom Typ boolean; ein
        // eigenes Verzeichnis deckt trotzdem alle Zugriffsarten ab.
        $service = $this->serviceWithCatalog([
            'test.count' => ['type' => 'integer', 'default' => '7', 'group' => 'general', 'scope' => 'global'],
            'test.threshold' => ['type' => 'decimal', 'default' => '21.5', 'group' => 'general', 'scope' => 'global'],
            'test.enabled' => ['type' => 'boolean', 'default' => 'true', 'group' => 'general', 'scope' => 'global'],
        ]);

        self::assertSame(7, $service->getInt('test.count'));
        self::assertSame(21.5, $service->getDecimal('test.threshold'));
        self::assertTrue($service->getBool('test.enabled'));
    }

    public function testADescriptionThatDoesNotFitItsOwnDefaultIsRefused(): void
    {
        self::bootKernel();

        $this->expectException(\InvalidArgumentException::class);

        // Ein Vorgabewert, der zur eigenen Art nicht passt, fällt beim Aufbau auf — nicht
        // erst, wenn jemand die betroffene Einstellung öffnet.
        $this->serviceWithCatalog(['test.count' => ['type' => 'integer', 'default' => 'sieben', 'group' => 'general', 'scope' => 'global']])
            ->getInt('test.count');
    }

    public function testADescriptionWithAMissingFieldIsRefused(): void
    {
        self::bootKernel();

        $this->expectException(\InvalidArgumentException::class);

        $this->serviceWithCatalog(['test.count' => ['type' => 'integer', 'group' => 'general', 'scope' => 'global']])
            ->getInt('test.count');
    }

    /**
     * @param array<string, array<string, string>> $definitions
     */
    private function serviceWithCatalog(array $definitions): SettingService
    {
        return new SettingService(
            new SettingCatalog($definitions, ['general' => 'sliders']),
            $this->service(SettingRepository::class),
            $this->service(ClockInterface::class),
        );
    }

    public function testAValueThatDoesNotFitIsRefused(): void
    {
        self::bootKernel();

        $this->expectException(\InvalidArgumentException::class);

        $this->settings()->set('polling.interval', 'fünf Minuten', null);
    }

    public function testAnUnknownSettingIsRefused(): void
    {
        self::bootKernel();

        $this->expectException(\InvalidArgumentException::class);

        $this->settings()->getText('gibt.es.nicht');
    }

    public function testReadingWithTheWrongTypeIsAMistake(): void
    {
        self::bootKernel();

        $this->expectException(\LogicException::class);

        $this->settings()->getInt('billing.currency');
    }

    private function settings(): SettingService
    {
        return $this->service(SettingService::class);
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
