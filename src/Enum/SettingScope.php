<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wofür eine Einstellung gilt.
 *
 * `Property` ist für Einstellungen je Objekt gedacht: Eine Ferienwohnung kann ein anderes
 * Abfrageintervall brauchen als das Haus. Jede Einstellung des Katalogs trägt derzeit
 * `Global`. Der Bereich steht trotzdem im Modell, weil er sich später nur mit einer
 * Wanderung durch alle vorhandenen Zeilen nachrüsten ließe.
 */
enum SettingScope: string
{
    case Global = 'global';
    case Property = 'property';
}
