<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Anstoß, nach fälligen Verbindungen zu sehen.
 *
 * Er kommt vom Zeitplan im kürzesten wählbaren Takt. Welche Verbindung tatsächlich fällig
 * ist, entscheidet nicht der Zeitplan, sondern jede Verbindung für sich — sonst bräuchte
 * jede Änderung eines Intervalls einen neuen Zeitplan.
 */
final readonly class PollDueConnections
{
}
