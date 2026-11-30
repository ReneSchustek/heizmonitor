<?php

declare(strict_types=1);

namespace App\Form\Transformer;

use App\ValueObject\Quantity;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Zwischen einer Verbrauchsmenge und dem, was jemand ins Feld tippt.
 *
 * Wie beim Betrag: Komma ja, Gleitkomma nein. Wer „412,5" eingibt, meint eine Menge; sie
 * auf dem Weg durch das Formular über `float` zu führen sammelte den Fehler ein, bevor
 * irgendwer summiert.
 *
 * Angezeigt wird ohne bedeutungslose Nullen. Ein Heizkostenverteiler zählt in ganzen
 * Einheiten; „412,000" im Feld behauptete eine Genauigkeit, die er nicht hat.
 *
 * @implements DataTransformerInterface<?Quantity, string>
 */
final readonly class QuantityTransformer implements DataTransformerInterface
{
    public function __construct(
        private ?string $unit = null,
    ) {
    }

    public function transform(mixed $value): string
    {
        return $value instanceof Quantity ? $value->trimmed() : '';
    }

    public function reverseTransform(mixed $value): ?Quantity
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }

        try {
            return Quantity::of((string) $value, $this->unit);
        } catch (\InvalidArgumentException $exception) {
            // Der Fehler gehört ans Feld und nicht in ein Protokoll.
            throw new TransformationFailedException($exception->getMessage(), previous: $exception);
        }
    }
}
