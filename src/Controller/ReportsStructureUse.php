<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Meldung, warum sich etwas nicht entfernen lässt.
 *
 * Sie nennt Art und Anzahl. „Geht nicht" allein lässt den Benutzer raten, was er zuerst
 * aufräumen müsste — und im Zweifel räumt er das Falsche auf.
 */
trait ReportsStructureUse
{
    /**
     * Was hängt, in Worten: „3 Einheiten, 12 Räume".
     *
     * Gebildet wird das hier und nicht in der Vorlage: Die Mehrzahl hängt an der Zahl, und
     * eine Vorlage kann einem Übersetzungsschlüssel keine Zahl mitgeben, ohne dass der
     * Prüfer der Gestaltungslinie den Platzhalter für einen Anzeigetext hält.
     *
     * @param array<string, int> $dependencies
     */
    private function describeDependencies(array $dependencies, TranslatorInterface $translator): string
    {
        $parts = [];

        foreach ($dependencies as $kind => $count) {
            $parts[] = $translator->trans('structure.dependency.'.$kind, ['%count%' => $count]);
        }

        return implode(', ', $parts);
    }

    /**
     * @param array<string, int> $dependencies
     */
    private function reportInUse(array $dependencies, TranslatorInterface $translator): void
    {
        $this->addFlash('error', $translator->trans('structure.in_use', [
            '%what%' => $this->describeDependencies($dependencies, $translator),
        ]));
    }
}
