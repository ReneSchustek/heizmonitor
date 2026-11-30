<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Service\Operations\OperationCheck;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Stillstand der Anwendung selbst — aus einer Betriebsprüfung eine Auffälligkeit machen.
 *
 * Ein Wächter, der mit dem Überwachten stirbt, ist keiner. Diese Erkennung läuft im
 * Prüflauf der Auffälligkeiten und damit in einem anderen Prozess als die Erfassung: Steht
 * der Verbraucher, steht sie nicht mit.
 *
 * Sie beobachtet, sie diagnostiziert nicht. „Seit 47 Minuten kein Messwert" ist eine
 * Beobachtung; warum — abgestürzter Arbeiter, abgeschaltete Box, Netz weg — steht hier
 * nicht.
 *
 * Gemeldet wird am Objekt. Ein Stillstand betrifft die ganze Anwendung; ihn an einen
 * Raum zu hängen wäre eine Genauigkeit, die es nicht gibt.
 */
trait WatchesOperations
{
    /**
     * @return list<AnomalyObservation>
     */
    private function observationsFor(OperationCheck $check, AnomalyInput $input): array
    {
        $reading = $check->inspect();

        if (!$reading->needsAttention() || !$input->policy->allows($this->kind())) {
            return [];
        }

        return [new AnomalyObservation($this->kind(), $input->moment, ['%value%' => $reading->headline])];
    }
}
