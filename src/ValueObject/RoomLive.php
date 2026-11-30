<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\Capability;
use App\Enum\TemperatureSource;

/**
 * Die Momentaufnahme eines Raums mit allen seinen Geräten.
 *
 * Über Istwerte wird gemittelt, über Sollwerte nicht. Zwei Thermostate mit 18 und 22
 * Grad Soll ergeben nicht „20 Grad Soll" — sie ergeben einen Widerspruch, und der muss
 * sichtbar bleiben. Gemittelte Sollwerte verstecken genau den Fehler, den jemand beheben
 * soll.
 */
final readonly class RoomLive
{
    /**
     * @param list<LiveReading> $readings
     */
    public function __construct(
        public Room $room,
        public array $readings,
        public \DateTimeImmutable $checkedAt,
    ) {
    }

    /**
     * Das Mittel der gemessenen Temperaturen des besten Rangs. `null`, wenn kein zählendes
     * Gerät eine gemeldet hat — ein Raum ohne Messung hat keine Temperatur, auch keine von null Grad.
     */
    public function averageTemperature(): ?float
    {
        $measured = TemperatureSource::bestOf($this->temperatures());

        return [] === $measured ? null : array_sum($measured) / \count($measured);
    }

    /**
     * Woher die Raumtemperatur gerade kommt. Fällt der Fühler aus, steht hier der Regler.
     */
    public function temperatureSource(): ?TemperatureSource
    {
        return TemperatureSource::best(array_map(static fn (array $entry): TemperatureSource => $entry[0], $this->temperatures()));
    }

    /**
     * @return list<array{0: TemperatureSource, 1: float}>
     */
    private function temperatures(): array
    {
        $measured = [];

        foreach ($this->readings as $reading) {
            $value = $reading->number(Capability::TemperatureRead);

            if (null !== $value) {
                $measured[] = [$reading->device->getTemperatureSource(), $value];
            }
        }

        return $measured;
    }

    /**
     * Die Sollwerte, jeder für sich und keiner verrechnet.
     *
     * @return list<array{reading: LiveReading, value: float}>
     */
    public function targets(): array
    {
        $targets = [];

        foreach ($this->readings as $reading) {
            $value = $reading->number(Capability::TemperatureTarget);

            if (null !== $value) {
                $targets[] = ['reading' => $reading, 'value' => $value];
            }
        }

        return $targets;
    }

    /**
     * Ob die Geräte des Raums verschiedene Sollwerte haben. Dann steht in der Ansicht ein
     * Hinweis: Ein Raum mit zwei Vorgaben heizt gegen sich selbst.
     */
    public function targetsDisagree(): bool
    {
        $values = array_map(static fn (array $target): float => $target['value'], $this->targets());

        return \count(array_unique($values, \SORT_NUMERIC)) > 1;
    }
}
