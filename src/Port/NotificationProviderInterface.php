<?php

declare(strict_types=1);

namespace App\Port;

use App\Port\Dto\Notification;
use App\Port\Exception\IntegrationException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Der Weg, auf dem eine Benachrichtigung hinausgeht.
 *
 * Die Anwendung kennt Kanäle als Zeichenkette und keine Anbieternamen: Ob hinter „mail"
 * ein eigener Server oder ein Dienst steht, geht sie nichts an.
 */
#[AutoconfigureTag('app.notification_provider')]
interface NotificationProviderInterface extends Provider
{
    public function supports(string $channel): bool;

    /**
     * @throws IntegrationException
     */
    public function send(Notification $notification): void;
}
