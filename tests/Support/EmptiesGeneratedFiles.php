<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Räumt die erzeugten Dateien zwischen zwei Prüfungen weg.
 *
 * Die Transaktion der Prüfstrecke räumt nur die Datenbank auf. Eine Sicherung und eine
 * Ausgabedatei liegen auf der Platte; ohne dieses Aufräumen sähe die zweite Prüfung noch die
 * Dateien der ersten — und eine Schaltfläche „Entfernen" träfe die falsche.
 */
trait EmptiesGeneratedFiles
{
    private function emptyGeneratedFiles(): void
    {
        foreach (['test-backups', 'test-exports'] as $directory) {
            foreach (glob(\dirname(__DIR__, 2).'/var/'.$directory.'/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
