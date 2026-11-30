<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Enum\ChainDefectKind;

/**
 * Ein Widerspruch zwischen zwei aufeinanderfolgenden Erfassungsgeräten.
 *
 * Er wird gemeldet und nicht behoben. Ob der Ausbautag oder der Einbautag falsch
 * eingetragen ist, weiß die Anwendung nicht — nur der Mensch, der die Abrechnung vor sich
 * hat. Eine Anwendung, die sich für eine der beiden Zahlen entschiede, machte aus einem
 * sichtbaren Widerspruch eine unsichtbare Fehlbuchung.
 *
 * Vermutet ist nicht dasselbe wie dokumentiert. Eine Lücke zwischen zwei Geräten, die
 * niemand als Wechsel eingetragen hat, ist ein Hinweis: Vielleicht war es ein Wechsel,
 * vielleicht zwei voneinander unabhängige Heizkörper. Die Anzeige sagt, welches von beidem
 * die Anwendung annimmt.
 */
final readonly class ChainDefect
{
    public function __construct(
        public ChainDefectKind $kind,
        public ?Room $room,
        public MeterDevice $earlier,
        public MeterDevice $later,
        /** Der erste betroffene Tag — leer, wenn der Zeitraum nach hinten offen ist. */
        public ?\DateTimeImmutable $from,
        /** Der erste Tag danach — leer, wenn der Zeitraum nach vorn offen ist. */
        public ?\DateTimeImmutable $until,
        /** Ob ein Tauschprotokoll die beiden Geräte verbindet. */
        public bool $documented,
    ) {
    }

    /**
     * Wie viele Tage betroffen sind — oder nichts, wenn der Zeitraum offen ist.
     */
    public function days(): ?int
    {
        if (!$this->from instanceof \DateTimeImmutable || !$this->until instanceof \DateTimeImmutable) {
            return null;
        }

        return (int) $this->from->diff($this->until)->days;
    }
}
