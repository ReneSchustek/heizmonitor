<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, abgelaufene Rohdaten zu löschen.
 *
 * Er wird abgewiesen, wenn die Verdichtung für den Zeitraum fehlt — der Auftrag ist kein
 * Freibrief, sondern eine Anfrage.
 */
final readonly class PruneExpiredMeasurements
{
}
