<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PlanNotifications;
use App\Repository\PropertyRepository;
use App\Service\NotificationPlanner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Plant den Versand für jedes aktive Objekt.
 *
 * Der Lauf verschickt nichts. Er schreibt nur die Warteschlange; damit hängt die Planung
 * nicht an der Erreichbarkeit eines fremden Servers.
 */
#[AsMessageHandler]
final readonly class PlanNotificationsHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private NotificationPlanner $planner,
    ) {
    }

    public function __invoke(PlanNotifications $message): void
    {
        foreach ($this->properties->findActive() as $property) {
            $this->planner->plan($property);
        }
    }
}
