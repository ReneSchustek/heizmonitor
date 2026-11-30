<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ChainDefectKind;
use App\Enum\MeterKind;
use App\Service\DeviceChain;
use PHPUnit\Framework\TestCase;

/**
 * Die Abfolge der Erfassungsgeräte eines Raums.
 *
 * Zwei Fälle, die nicht verwechselt werden dürfen: ein Gerätewechsel und zwei
 * Heizkörper. Aus den Zeiträumen allein sind sie nicht zu unterscheiden — deshalb prüft die
 * Klasse dokumentierte Wechsel scharf und vermutete Nachfolgen nur auf Lücken.
 */
final class DeviceChainTest extends TestCase
{
    public function testTheHandoverOnTheSameDayIsNoDefect(): void
    {
        // Das eine Gerät läuft vom 01.12.2024 bis 13.05.2025, das nächste ab 13.05.2025. Der
        // Wechseltag steht an beiden Geräten und wird trotzdem nur einmal gezählt.
        $earlier = $this->device('11654649', '2024-12-01', '2025-05-13');
        $later = $this->device('21956341', '2025-05-13', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $later], [$this->change($earlier, $later, '2025-05-13')]);

        self::assertSame([], $defects);
    }

    public function testADocumentedChangeWithDaysInBetweenIsAGap(): void
    {
        $earlier = $this->device('11654649', '2024-12-01', '2025-05-13');
        $later = $this->device('21956341', '2025-05-20', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $later], [$this->change($earlier, $later, '2025-05-13')]);

        self::assertCount(1, $defects);
        self::assertSame(ChainDefectKind::Gap, $defects[0]->kind);
        self::assertSame(7, $defects[0]->days());
        self::assertTrue($defects[0]->documented);
    }

    public function testADocumentedChangeThatStartsTooEarlyIsAnOverlap(): void
    {
        $earlier = $this->device('11654649', '2024-12-01', '2025-05-13');
        $later = $this->device('21956341', '2025-05-01', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $later], [$this->change($earlier, $later, '2025-05-13')]);

        self::assertCount(1, $defects);
        self::assertSame(ChainDefectKind::Overlap, $defects[0]->kind);
        self::assertSame(12, $defects[0]->days());
    }

    public function testADocumentedChangeWithAnOpenEndIsAnOverlap(): void
    {
        // Ein Gerät ohne Ausbautag gilt als weiterhin in Betrieb und zählt neben seinem
        // Nachfolger weiter.
        $earlier = $this->device('11654649', '2024-12-01', null);
        $later = $this->device('21956341', '2025-05-13', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $later], [$this->change($earlier, $later, '2025-05-13')]);

        self::assertCount(1, $defects);
        self::assertSame(ChainDefectKind::Overlap, $defects[0]->kind);
        self::assertNull($defects[0]->days());
    }

    public function testAnUndocumentedGapIsReportedAsAssumed(): void
    {
        $earlier = $this->device('11654649', '2024-12-01', '2025-05-13');
        $later = $this->device('21956341', '2025-05-20', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $later], []);

        self::assertCount(1, $defects);
        self::assertSame(ChainDefectKind::Gap, $defects[0]->kind);
        self::assertSame(7, $defects[0]->days());
        self::assertFalse($defects[0]->documented);
        self::assertSame($earlier, $defects[0]->earlier);
        self::assertSame($later, $defects[0]->later);
    }

    public function testTwoRadiatorsAreNoDefect(): void
    {
        // Zwei gleichzeitig eingebaute Geräte sind ein Raum mit zwei Heizkörpern. Sie als
        // Überlappung zu melden hieße, jedem solchen Raum einen Fehler zu bescheinigen.
        $defects = (new DeviceChain())->defectsIn([
            $this->device('1', '2024-12-01', null),
            $this->device('2', '2024-12-01', null),
        ], []);

        self::assertSame([], $defects);
    }

    public function testARemovedRadiatorWithoutASuccessorIsNoDefect(): void
    {
        // Ein Heizkörper darf ersatzlos verschwinden. Eine Lücke gibt es erst, wenn danach
        // wieder eines eingebaut wurde.
        $defects = (new DeviceChain())->defectsIn([
            $this->device('1', '2024-12-01', null),
            $this->device('2', '2024-12-01', '2025-05-13'),
        ], []);

        self::assertSame([], $defects);
    }

    public function testADeviceOfAnotherKindIsNoSuccessor(): void
    {
        // Ein Wasserzähler ersetzt keinen Heizkostenverteiler.
        $defects = (new DeviceChain())->defectsIn([
            $this->device('1', '2024-12-01', '2025-05-13'),
            $this->device('W-1', '2025-08-01', null, MeterKind::HotWaterMeter),
        ], []);

        self::assertSame([], $defects);
    }

    public function testTheNearestLaterDeviceIsTakenAsTheSuccessor(): void
    {
        $earlier = $this->device('1', '2024-12-01', '2025-05-13');
        $nearest = $this->device('2', '2025-05-20', null);
        $distant = $this->device('3', '2025-09-01', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $distant, $nearest], []);

        self::assertCount(1, $defects);
        self::assertSame($nearest, $defects[0]->later);
    }

    public function testADocumentedPairIsNotCheckedTwice(): void
    {
        // Sonst stünde derselbe Widerspruch zweimal da — einmal belegt, einmal vermutet.
        $earlier = $this->device('1', '2024-12-01', '2025-05-13');
        $later = $this->device('2', '2025-05-20', null);

        $defects = (new DeviceChain())->defectsIn([$earlier, $later], [$this->change($earlier, $later, '2025-05-13')]);

        self::assertCount(1, $defects);
        self::assertTrue($defects[0]->documented);
    }

    public function testTheChainIsOrderedByInstallationDay(): void
    {
        $later = $this->device('2', '2025-05-13', null);
        $earlier = $this->device('1', '2024-12-01', '2025-05-13');
        $everSince = $this->device('0', null, null);

        $ordered = (new DeviceChain())->ordered([$later, $earlier, $everSince]);

        // Ohne Einbautag heißt „seit jeher" — und steht deshalb vorn.
        self::assertSame(['0', '1', '2'], array_map(static fn (MeterDevice $d): string => $d->getNumber(), $ordered));
    }

    private function change(MeterDevice $removed, MeterDevice $installed, string $day): DeviceHistory
    {
        return new DeviceHistory($removed, $installed, new \DateTimeImmutable($day));
    }

    private function device(string $number, ?string $installedOn, ?string $removedOn, MeterKind $kind = MeterKind::HeatCostAllocator): MeterDevice
    {
        $device = new MeterDevice($this->unit(), $number, $kind);
        $device->setRoom($this->room());
        $device->setInstalledOn(null === $installedOn ? null : new \DateTimeImmutable($installedOn));
        $device->setRemovedOn(null === $removedOn ? null : new \DateTimeImmutable($removedOn));

        return $device;
    }

    private function room(): Room
    {
        static $room = null;

        return $room ??= new Room($this->unit(), 'Bad');
    }

    private function unit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
