<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Ereignisse, auf die ein fremdes Programm reagieren kann.
 *
 * Die Liste ist geschlossen und die Namen sind stabil. Ein Empfänger schreibt seinen Code
 * gegen diese Zeichenketten; sie umzubenennen bräche jede Anbindung, ohne dass es hier
 * auffiele.
 *
 * Messwerte gehen zusammengefasst hinaus, nicht einzeln. Bei einer Abfrage alle fünf
 * Minuten und einem Dutzend Geräten wären das über hunderttausend Aufrufe im Jahr — für eine
 * Auskunft, die sich in einem Aufruf je Runde sagen lässt.
 */
enum WebhookEvent: string
{
    case MeasurementCreated = 'measurement.created';
    case DeviceOnline = 'device.online';
    case DeviceOffline = 'device.offline';
    case AnomalyDetected = 'anomaly.detected';
    case BillingImported = 'billing.imported';
    case CommandCreated = 'command.created';
    case CommandCompleted = 'command.completed';
    case CommandFailed = 'command.failed';

    public function label(): string
    {
        return 'webhook.event.'.$this->value;
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }
}
