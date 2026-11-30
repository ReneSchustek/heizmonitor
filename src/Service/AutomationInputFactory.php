<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\Capability;
use App\Enum\MeasurementMetric;
use App\Enum\OverrideKind;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Repository\WeatherMeasurementRepository;
use App\ValueObject\AutomationInput;
use App\ValueObject\RoomTile;
use Symfony\Component\Clock\ClockInterface;

/**
 * Trägt die Eingaben eines Automationslaufs einmal zusammen.
 *
 * Alle Automationen eines Objekts, eine Abfragerunde. Jede mit eigenen Abfragen ergäbe
 * bei zehn Automationen zehn Runden zur Datenbank — im Minutentakt.
 *
 * Sonnenaufgang und Sonnenuntergang werden gerechnet, nicht abgerufen. Aus den
 * Koordinaten des Objekts; ein fremder Dienst dafür wäre eine Abhängigkeit für eine
 * Rechnung, die PHP selbst beherrscht. Ohne Ort gibt es keine — ein geschätzter
 * Sonnenaufgang läge im Dezember um anderthalb Stunden daneben.
 */
final readonly class AutomationInputFactory
{
    public function __construct(
        private RoomOverview $overview,
        private SmartHomeDeviceRepository $devices,
        private MeasurementRepository $measurements,
        private TemporaryOverrideRepository $overrides,
        private WeatherMeasurementRepository $weather,
        private ClockInterface $clock,
    ) {
    }

    public function for(Property $property, ?\DateTimeImmutable $moment = null): AutomationInput
    {
        // Uhrzeit und Wochentag meint der Mensch in der Zeitzone des Objekts. Der Server läuft in
        // UTC; ohne die Umrechnung schaltete ein Plan für 6 Uhr im Sommer um 8 Uhr.
        $at = ($moment ?? $this->clock->now())->setTimezone(new \DateTimeZone($property->getTimezone()));
        $devices = $this->devices->findForProperty($property);
        $running = $this->overrides->findDeviatingFor($property);

        [$sunrise, $sunset] = $this->sunTimes($property, $at);

        return new AutomationInput(
            $property,
            $at,
            $this->tilesOf($property),
            $this->byId($devices),
            $this->windowStates($property, $devices),
            $this->outsideOf($property, $at),
            $sunrise,
            $sunset,
            $this->hasKind($running, OverrideKind::Vacation),
            $this->hasKind($running, OverrideKind::Temporary),
        );
    }

    /**
     * @return array<int, RoomTile>
     */
    private function tilesOf(Property $property): array
    {
        $tiles = [];

        foreach ($this->overview->tilesFor($property) as $tile) {
            $tiles[(int) $tile->room->getId()] = $tile;
        }

        return $tiles;
    }

    /**
     * @param list<SmartHomeDevice> $devices
     *
     * @return array<int, SmartHomeDevice>
     */
    private function byId(array $devices): array
    {
        $found = [];

        foreach ($devices as $device) {
            $found[(int) $device->getId()] = $device;
        }

        return $found;
    }

    /**
     * Der Fensterzustand je Gerät — `null`, wo keiner gemeldet wird.
     *
     * @param list<SmartHomeDevice> $devices
     *
     * @return array<int, ?bool>
     */
    private function windowStates(Property $property, array $devices): array
    {
        $values = $this->measurements->latestPerDevice($property, MeasurementMetric::Window);
        $states = [];

        foreach ($devices as $device) {
            $id = (int) $device->getId();
            $states[$id] = $device->can(Capability::WindowRead) && isset($values[$id])
                ? $values[$id] > 0.0
                : null;
        }

        return $states;
    }

    /**
     * Die Außentemperatur des Tages — aus der Wetterreihe, sonst gar keine.
     */
    private function outsideOf(Property $property, \DateTimeImmutable $moment): ?float
    {
        $day = $moment->setTime(0, 0);
        $measurements = $this->weather->findBetween($property, $day, $day);

        return [] === $measurements ? null : $measurements[0]->getMean();
    }

    /**
     * Sonnenaufgang und Sonnenuntergang dieses Tages.
     *
     * Öffentlich, weil der Probelauf sie für jeden Tag der Vergangenheit braucht — ohne
     * dafür die ganze Abfragerunde zu wiederholen.
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable}
     */
    public function sunTimes(Property $property, \DateTimeImmutable $moment): array
    {
        return [$this->sun($property, $moment, true), $this->sun($property, $moment, false)];
    }

    /**
     * Sonnenaufgang oder Sonnenuntergang des Tages, aus den Koordinaten des Objekts.
     */
    private function sun(Property $property, \DateTimeImmutable $moment, bool $sunrise): ?\DateTimeImmutable
    {
        if (!$property->hasLocation()) {
            return null;
        }

        $stamp = date_sun_info(
            $moment->getTimestamp(),
            (float) $property->getLatitude(),
            (float) $property->getLongitude(),
        )[$sunrise ? 'sunrise' : 'sunset'];

        // In Polarnähe gibt es Tage ohne Aufgang. Dann gibt es auch keinen Auslöser — eine
        // erfundene Uhrzeit wäre schlimmer als keine.
        return \is_int($stamp) ? $moment->setTimestamp($stamp) : null;
    }

    /**
     * @param list<TemporaryOverride> $running
     */
    private function hasKind(array $running, OverrideKind $kind): bool
    {
        foreach ($running as $override) {
            if ($override->getKind() === $kind) {
                return true;
            }
        }

        return false;
    }
}
