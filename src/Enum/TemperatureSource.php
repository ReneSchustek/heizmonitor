<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie gut ein Gerät die Temperatur des Raums misst — und ob es dafür zählt.
 *
 * Ein Raum hat oft mehrere Geräte, die Temperatur melden: einen Fühler an der Wand, einen
 * Regler am Heizkörper, eine Steckdose am Boden. Gemittelt zöge die Steckdose den Raum
 * nach unten. Gezählt wird deshalb der beste Rang, der gerade misst; mehrere Geräte im
 * selben Rang werden gemittelt. Fällt der Fühler aus, springt der Raum auf den Regler.
 *
 * Die Zahl ist der Rang: kleiner ist besser. Sie steht so in der Datenbank, damit die
 * Abfragen den besten Rang mit `MIN` finden.
 */
enum TemperatureSource: int
{
    /** Ein Fühler im Raum, etwa ein Wandthermostat. Misst die Raumluft. */
    case RoomSensor = 1;

    /** Ein Regler am Heizkörper. Misst nah an der Wärmequelle. */
    case Regulator = 2;

    /** Alles andere, etwa eine Steckdose. Misst, was um sie herum ist. */
    case Other = 3;

    /** Zählt nie zur Raumtemperatur; die eigene Messreihe bleibt. */
    case Unused = 9;

    /**
     * Die Vorgabe, solange niemand für das Gerät gewählt hat.
     */
    public static function defaultFor(DeviceType $type): self
    {
        return match ($type) {
            DeviceType::Sensor => self::RoomSensor,
            DeviceType::Thermostat => self::Regulator,
            default => self::Other,
        };
    }

    /**
     * Der Rang eines Geräts als SQL-Ausdruck: die Wahl, sonst die Vorgabe der Geräteart.
     *
     * Aus der Aufzählung gebaut und nicht in jede Abfrage geschrieben: Die Zuordnung steht
     * sonst an zwei Stellen und läuft beim ersten Nachtrag auseinander.
     */
    public static function rankOf(string $device): string
    {
        return \sprintf(
            "COALESCE(%1\$s.temperature_source, CASE %1\$s.type WHEN '%2\$s' THEN %3\$d WHEN '%4\$s' THEN %5\$d ELSE %6\$d END)",
            $device,
            DeviceType::Sensor->value,
            self::RoomSensor->value,
            DeviceType::Thermostat->value,
            self::Regulator->value,
            self::Other->value,
        );
    }

    /**
     * Die Werte des besten Rangs, der etwas gemeldet hat.
     *
     * @param list<array{0: self, 1: float}> $measured Rang und Wert je Gerät
     *
     * @return list<float>
     */
    public static function bestOf(array $measured): array
    {
        $best = self::best(array_map(static fn (array $entry): self => $entry[0], $measured));

        if (null === $best) {
            return [];
        }

        return array_values(array_map(
            static fn (array $entry): float => $entry[1],
            array_filter($measured, static fn (array $entry): bool => $entry[0] === $best),
        ));
    }

    /**
     * Der beste zählende Rang unter den gegebenen.
     *
     * @param list<self> $sources
     */
    public static function best(array $sources): ?self
    {
        $counting = array_filter($sources, static fn (self $source): bool => $source->counts());

        if ([] === $counting) {
            return null;
        }

        return self::from(min(array_map(static fn (self $source): int => $source->value, $counting)));
    }

    public function counts(): bool
    {
        return self::Unused !== $this;
    }

    public function label(): string
    {
        return 'temperature_source.'.match ($this) {
            self::RoomSensor => 'room_sensor',
            self::Regulator => 'regulator',
            self::Other => 'other',
            self::Unused => 'unused',
        };
    }
}
