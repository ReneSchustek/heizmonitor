<?php

declare(strict_types=1);

namespace App\Attribute;

/**
 * Beschreibt einen Endpunkt der Schnittstelle für die maschinenlesbare Übersicht.
 *
 * Die Beschreibung steht an der Aktion und nicht in einer Datei daneben. Eine von Hand
 * gepflegte Beschreibung ist genau so aktuell wie die Aufmerksamkeit dessen, der zuletzt
 * einen Endpunkt geändert hat — und eine falsche Beschreibung ist schlimmer als keine, weil
 * ein Aufrufer ihr glaubt.
 *
 * Die Zusammenfassung ist ein Übersetzungsschlüssel: Die Übersicht ist Oberfläche.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class ApiEndpoint
{
    /**
     * @param string       $summary Übersetzungsschlüssel der Kurzbeschreibung
     * @param list<string> $filters die Abfrageparameter, die dieser Endpunkt auswertet
     * @param string       $scope   der Rechteumfang, den er verlangt
     */
    public function __construct(
        public string $summary,
        public array $filters = [],
        public string $scope = 'read',
    ) {
    }
}
