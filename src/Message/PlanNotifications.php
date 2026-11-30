<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, aus offenen Auffälligkeiten Nachrichten zu machen.
 *
 * Getrennt vom Versand: Ein hängender Server soll keinen Planungslauf aufhalten.
 */
final readonly class PlanNotifications
{
}
