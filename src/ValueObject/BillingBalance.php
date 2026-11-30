<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;

/**
 * Was eine Abrechnungsperiode gekostet hat und was dafür vorausgezahlt wurde.
 *
 * Der Saldo ist eine Differenz, keine Abrechnung. Er sagt, wie weit die gezahlten
 * Abschläge die bekannten Kosten decken — nicht, was am Ende nachzuzahlen ist. Solange
 * Positionen fehlen oder eine Lücke in der Abschlagsreihe steht, ist er eine Zwischenzahl,
 * und die Anzeige sagt das dazu.
 */
final readonly class BillingBalance
{
    public function __construct(
        public BillingPeriod $period,
        public Money $costs,
        public PaymentSum $payments,
    ) {
    }

    /**
     * Abschläge minus Kosten. Negativ heißt: Es wurde weniger gezahlt, als die bekannten
     * Kosten ausmachen.
     */
    public function balance(): Money
    {
        return $this->payments->total->minus($this->costs);
    }

    /**
     * Ob die Zahlen für sich stehen können — oder ob eine Lücke daruntersteht.
     */
    public function isComplete(): bool
    {
        return $this->payments->isComplete();
    }
}
