<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was mit einem Datensatz geschehen ist.
 *
 * Drei Fälle genügen: Ein Lesezugriff steht nicht im Änderungsprotokoll — er ändert nichts,
 * und ein Protokoll, das jeden Seitenaufruf mitschreibt, ist nach einer Woche unlesbar.
 */
enum AuditAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
}
