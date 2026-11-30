<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Welche Art von Angabe hinter einem Feld einer Abrechnung steht.
 *
 * Sie entscheidet darüber, was bei einer Korrektur von Hand angenommen wird. Ohne diese
 * Unterscheidung ließe sich in ein Geldfeld ein Datum eintragen, und der Fehler fiele erst
 * bei der Übernahme auf — dann, wenn niemand mehr auf das Original schaut.
 */
enum BillingFieldKind: string
{
    case Money = 'money';
    case Date = 'date';
    case Number = 'number';
    case Text = 'text';
}
