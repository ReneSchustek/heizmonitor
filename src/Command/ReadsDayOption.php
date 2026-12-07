<?php

declare(strict_types=1);

namespace App\Command;

/**
 * Liest eine Tagesangabe der Konsole.
 *
 * Streng, weil `createFromFormat` den 31. Februar stillschweigend zum 3. März macht: Der Befehl
 * rechnete dann einen anderen Tag und meldete Erfolg.
 */
trait ReadsDayOption
{
    private function day(?string $value): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (false === $day || $day->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException(\sprintf('"%s" ist kein Tag im Format JJJJ-MM-TT.', $value));
        }

        return $day;
    }
}
