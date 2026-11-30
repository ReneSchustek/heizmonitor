<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingDocumentValue;

/**
 * Eine Seite des Originals mit den Angaben, die auf ihr gefunden wurden.
 *
 * Die Prüfmaske stellt links die Seite und rechts ihre Angaben — deshalb ist die Seite und
 * nicht das Feld die Ordnung. Wer eine Zahl prüfen will, schaut auf die Stelle, an der sie
 * steht.
 *
 * Eine Seite ohne Nummer trägt die Angaben, die jemand von Hand nachgetragen hat. Sie
 * stehen in keinem Original, und das soll man ihnen ansehen.
 */
final readonly class ReviewPage
{
    /**
     * @param list<BillingDocumentValue> $values
     */
    public function __construct(
        public ?int $page,
        public array $values,
    ) {
    }

    public function isAdded(): bool
    {
        return null === $this->page;
    }
}
