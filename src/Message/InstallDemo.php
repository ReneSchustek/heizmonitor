<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, einen Demo-Bestand zu erzeugen.
 *
 * Im Hintergrund und nicht im Aufruf. Ein Jahr Messdaten sind Hunderttausende Zeilen;
 * ein Browser, der darauf wartet, bricht vorher ab — und niemand wüsste, ob der Bestand
 * halb entstanden ist.
 *
 * Tage und nicht Jahre. Der Erzeuger rechnet in Tagen; wer in Jahren denkt, rechnet
 * einmal um, statt dass jede Stelle dahinter es täte.
 */
final readonly class InstallDemo
{
    public function __construct(
        public int $seed,
        public int $days,
    ) {
    }
}
