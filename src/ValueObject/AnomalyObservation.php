<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;

/**
 * Was eine Regel beobachtet hat.
 *
 * Beobachtung, nicht Ursache. „Bad wurde von 08:12 bis 12:40 durchgehend beheizt
 * (4 h 28 min, Schwelle 4 h)" ist eine Beobachtung. Warum, weiß die Anwendung nicht.
 *
 * Mit Zahlen. Ein Hinweis ohne Messwert und ohne Schwelle zwingt den Leser, selbst
 * nachzusehen — und dann sieht er beim nächsten Mal gar nicht mehr hin.
 *
 * Mit Datengrundlage. Eine Auffälligkeit aus lückenhaften Daten ist schwächer und muss
 * das sagen.
 *
 * Manche Regel hat zwei Formulierungen. Ein gemeldetes offenes Fenster und ein bloß
 * gemessener Temperaturabfall sind derselbe Vorgang aus zwei Blickwinkeln — aber nicht
 * derselbe Satz, und der zweite darf kein Fenster behaupten.
 */
final readonly class AnomalyObservation
{
    /**
     * @param array<string, string|float> $values   Messwert, Schwelle, Dauer — die Zahlen des Texts
     * @param float                 $coverage Anteil vorhandener Daten im Zeitraum, in Prozent
     * @param ?string               $variant  die Formulierung, wenn die Art mehr als eine hat
     */
    public function __construct(
        public AnomalyKind $kind,
        public \DateTimeImmutable $startedAt,
        public array $values,
        public ?Room $room = null,
        public ?SmartHomeDevice $device = null,
        public float $coverage = 100.0,
        public ?string $variant = null,
    ) {
    }
}
