<?php

declare(strict_types=1);

namespace App\Port\Dto;

/**
 * Was ein Gerät zu einem Zeitpunkt gemeldet hat.
 *
 * Die Werte stehen unter dem Namen der Fähigkeit, zu der sie gehören. Feste Felder
 * — Temperatur, Ventil, Batterie — wären der Zuschnitt eines bestimmten Geräts; ein
 * Zählwerk oder ein Schalter passte dann nicht hinein, ohne dass die Klasse wächst.
 *
 * Fehlt ein Wert, fehlt er. Kein Ersatzwert, keine Null als Platzhalter: Angezeigt
 * wird nur, was das Gerät tatsächlich geliefert hat.
 */
final readonly class DeviceReading
{
    /**
     * @param array<string, float|int|bool|string>  $values    Fähigkeit als Schlüssel
     * @param array<string, \DateTimeImmutable> $changedAt wann ein Wert zuletzt wechselte, wo das Gerät es meldet
     */
    public function __construct(
        public string $externalId,
        public \DateTimeImmutable $measuredAt,
        public array $values,
        public array $changedAt = [],
    ) {
    }
}
