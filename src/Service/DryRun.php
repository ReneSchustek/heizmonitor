<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * Ein Lauf, der zeigt, was geschähe — und danach nichts hinterlässt.
 *
 * Gerechnet wird richtig, geschrieben wird nicht. Ein Probelauf, der einen zweiten
 * Rechenweg nimmt, prüft den zweiten Weg und nicht den echten; er sagte dann etwas anderes
 * voraus, als der Lauf danach tut. Deshalb läuft hier dasselbe wie sonst, nur in einer
 * Transaktion, die am Ende zurückgenommen wird.
 *
 * Verschachtelte Transaktionen laufen über Speicherpunkte. Die Dienste dahinter öffnen
 * ihre eigenen; ohne Speicherpunkte schlösse die innere den ganzen Lauf ab, und
 * zurückzunehmen gäbe es nichts mehr. Die Datenbankschicht macht das von sich aus, eine
 * Umschaltung dafür gibt es nicht.
 *
 * Was außerhalb der Datenbank geschieht, nimmt niemand zurück. Eine verschickte
 * Nachricht oder ein gesetzter Sollwert an einer Anlage bleibt; ein Probelauf gehört
 * deshalb dorthin, wo die Arbeit in der Datenbank landet.
 */
final readonly class DryRun
{
    public function __construct(
        private Connection $database,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function of(callable $work): mixed
    {
        $this->database->beginTransaction();

        try {
            return $work();
        } finally {
            $this->database->rollBack();
        }
    }
}
