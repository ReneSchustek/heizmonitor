<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, einen Ausgabelauf zu erzeugen.
 *
 * Nur die Kennung, nicht der Lauf. Eine Nachricht mit der ganzen Entität darin trüge
 * einen Stand von damals; der Arbeiter liest den heutigen.
 */
final readonly class RunExport
{
    public function __construct(
        public int $job,
    ) {
    }
}
