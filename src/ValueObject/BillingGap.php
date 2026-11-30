<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Zeitraum zwischen zwei Abrechnungsperioden, für den keine vorliegt.
 *
 * Lücken sind erlaubt und werden angezeigt. Wer eine Abrechnung nachträgt, soll sehen,
 * wo sie hingehört; wer keine hat, soll wissen, dass dort keine ist. Sie stillschweigend
 * zu überbrücken hieße, einen Zeitraum zu behaupten, den niemand abgerechnet hat.
 */
final readonly class BillingGap
{
    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
    }

    /**
     * Wie viele Tage die Lücke umfasst — beide Randtage mitgezählt.
     */
    public function days(): int
    {
        return (int) $this->from->diff($this->until)->days + 1;
    }
}
