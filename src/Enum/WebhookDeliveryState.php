<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wo eine Zustellung auf ihrem Weg steht.
 *
 * Gescheitert ist ein Zustand, kein Ende. Eine Zustellung, die nicht ankam, bleibt
 * sichtbar — sonst merkt niemand, dass seit drei Tagen nichts mehr hinausgeht.
 */
enum WebhookDeliveryState: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';

    public function label(): string
    {
        return 'webhook.state.'.$this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'neutral',
            self::Delivered => 'ok',
            self::Failed => 'error',
        };
    }
}
