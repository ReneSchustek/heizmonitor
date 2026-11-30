<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wo eine Benachrichtigung auf ihrem Weg steht.
 *
 * Gescheitert ist ein Zustand, kein Ende. Eine Nachricht, die nicht ankam, verschwindet
 * nicht: Sie bleibt sichtbar und lässt sich erneut verschicken. Sonst merkt niemand, dass
 * seit drei Tagen nichts mehr hinausgeht.
 *
 * Zurückgestellt ist kein eigener Zustand. Eine Nachricht in der Ruhezeit wartet — sie
 * ist offen und trägt einen späteren frühesten Versandzeitpunkt. Ein eigener Zustand dafür
 * wäre eine zweite Stelle, an der dasselbe steht.
 */
enum NotificationState: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';

    public function label(): string
    {
        return 'notification.state.'.$this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::Sending => 'neutral',
            self::Sent => 'ok',
            self::Failed => 'error',
        };
    }

    /**
     * Ob diese Nachricht noch hinausgehen soll.
     */
    public function isOpen(): bool
    {
        return self::Pending === $this || self::Sending === $this;
    }
}
