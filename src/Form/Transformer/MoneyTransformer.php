<?php

declare(strict_types=1);

namespace App\Form\Transformer;

use App\ValueObject\Money;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Zwischen einem Betrag und dem, was jemand ins Feld tippt.
 *
 * Das Komma wird angenommen, nicht abgewiesen. Wer „21,50" eingibt, meint einen Betrag;
 * ihn wegen des Trennzeichens abzulehnen wäre eine Belehrung ohne Nutzen.
 *
 * Umgewandelt wird in eine Zeichenkette, nie in eine Gleitkommazahl. Ein Betrag, der auf
 * dem Weg durch das Formular über `float` liefe, hätte den Fehler schon eingesammelt, bevor
 * er in der Datenbank ankommt.
 *
 * @implements DataTransformerInterface<?Money, string>
 */
final readonly class MoneyTransformer implements DataTransformerInterface
{
    public function __construct(
        private string $currency,
    ) {
    }

    public function transform(mixed $value): string
    {
        return $value instanceof Money ? $value->amount : '';
    }

    public function reverseTransform(mixed $value): ?Money
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }

        try {
            return Money::of((string) $value, $this->currency);
        } catch (\InvalidArgumentException $exception) {
            // Der Fehler gehört ans Feld und nicht in ein Protokoll: Wer sich vertippt hat,
            // soll es dort lesen, wo er getippt hat.
            throw new TransformationFailedException($exception->getMessage(), previous: $exception);
        }
    }
}
