<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Enum\MeterKind;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\ValueObject\DeviceBlock;
use App\ValueObject\Quantity;
use App\ValueObject\ReadingAdoptionReport;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Aus den Geräteblöcken einer geprüften Abrechnung werden Erfassungsgeräte und Ablesungen.
 *
 * Kein Raum wird zugeordnet. Die Abrechnung nennt einen Raumnamen, und der landet als
 * Bezeichnung am Gerät — als Bezeichnung, nicht als Zuordnung. Welcher Raum der Anwendung
 * gemeint ist, entscheidet der Benutzer in der Zuordnungsmaske; ein Import, der „Bad" auf
 * „Badezimmer" abbildete, träfe die Entscheidung an seiner Stelle und unsichtbar.
 *
 * Ein bekanntes Gerät entsteht nicht zweimal. Die Gerätenummer ist innerhalb einer
 * Einheit eindeutig; eine zweite Abrechnung über dasselbe Gerät ergänzt es um eine Ablesung
 * und legt es nicht neu an. Seine Stammdaten bleiben dabei, wie sie sind — was jemand von
 * Hand berichtigt hat, wird vom nächsten Import nicht wieder überschrieben.
 *
 * Eine vorhandene Ablesung wird nicht ersetzt. Zwei Abrechnungen über denselben Zeitraum
 * und dasselbe Gerät sind ein Fall für die Prüfung. Die zweite wird gezählt und gemeldet.
 *
 * Ein Ein- oder Ausbaudatum entsteht hier nicht. Die Abrechnung nennt keines, und es aus
 * dem Periodenanfang zu erfinden ergäbe eine Gerätekette, die auf keinem Dokument steht.
 */
#[WithMonologChannel('app')]
final readonly class ReadingAdoption
{
    public function __construct(
        private DeviceBlocks $blocks,
        private MeterDeviceRepository $devices,
        private MeterReadingRepository $readings,
        private EntityManagerInterface $manager,
        private LoggerInterface $logger,
    ) {
    }

    public function adopt(BillingDocument $document, BillingPeriod $period): ReadingAdoptionReport
    {
        $devicesCreated = 0;
        $readingsCreated = 0;
        $skipped = 0;

        foreach ($this->blocks->of($document->getValues()) as $block) {
            $known = $this->devices->findByNumber($period->getUnit(), $block->number);
            $device = $known ?? $this->createDevice($block, $period);

            if (!$known instanceof MeterDevice) {
                ++$devicesCreated;
            }

            if (!$block->hasConsumption()) {
                continue;
            }

            if ($this->createReading($block, $device, $period) instanceof MeterReading) {
                ++$readingsCreated;

                continue;
            }

            ++$skipped;
        }

        $this->logger->info('Aus einer Abrechnung sind Ablesungen entstanden.', [
            'document' => $document->getId(),
            'devices' => $devicesCreated,
            'readings' => $readingsCreated,
            'skipped' => $skipped,
        ]);

        return new ReadingAdoptionReport($devicesCreated, $readingsCreated, $skipped);
    }

    /**
     * Legt ein neues Erfassungsgerät aus dem Block an.
     *
     * Die Art ist der Heizkostenverteiler: Was eine Abrechnung mit Gerätenummer,
     * Heizkörperleistung und Verbrauchseinheiten je Raum führt, ist einer. Ein Zähler wird
     * von Hand umgestellt — falsch geraten wäre er in der Summenbildung eine eigene Größe
     * und fiele sofort auf.
     *
     * Geschrieben wird hier nichts: Alles Erzeugte geht in derselben Runde zur Datenbank
     * wie die Kostenposten, damit ein Dokument nicht als übernommen dasteht, während die
     * Hälfte fehlt.
     */
    private function createDevice(DeviceBlock $block, BillingPeriod $period): MeterDevice
    {
        $device = new MeterDevice($period->getUnit(), $block->number, MeterKind::HeatCostAllocator);
        $device->setLabel($block->roomName);
        $device->setRadiatorOutput($block->radiatorOutput);
        $device->setSource($block->numberSource);
        $this->manager->persist($device);

        return $device;
    }

    /**
     * Legt die Ablesung aus dem Block an — oder nichts, wo keine entstehen darf.
     *
     * Nichts entsteht in zwei Fällen: Für dieses Gerät liegt in dieser Periode schon eine
     * Ablesung vor, oder die Zahl ist keine. Geprüft wurde bei der Eingabe; steht hier
     * trotzdem etwas Unlesbares, wäre eine Null ein erfundener Verbrauch.
     */
    private function createReading(DeviceBlock $block, MeterDevice $device, BillingPeriod $period): ?MeterReading
    {
        if (null === $block->consumption || null === $block->consumptionSource) {
            return null;
        }

        if ($this->readings->findForDeviceAndPeriod($device, $period) instanceof MeterReading) {
            return null;
        }

        try {
            $consumption = Quantity::of($block->consumption, $device->getKind()->unit());
        } catch (\InvalidArgumentException) {
            $this->logger->warning('Eine Verbrauchsangabe ließ sich nicht deuten.', [
                'device' => $block->number,
                'value' => $block->consumption,
            ]);

            return null;
        }

        $reading = new MeterReading($device, $period, $consumption);
        $reading->setEstimated($block->estimated);
        $reading->setTenantChange($block->tenantChange);
        $reading->setSource($block->consumptionSource);
        $this->manager->persist($reading);

        return $reading;
    }
}
