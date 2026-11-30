<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wo ein Export auf seinem Weg steht.
 *
 * Gescheitert ist ein Zustand, kein Ende. Ein Lauf, der nicht durchkam, verschwindet
 * nicht: Er bleibt mit seinem Grund sichtbar und lässt sich erneut anstoßen. Sonst wartet
 * jemand auf eine Datei, die nie kommt.
 */
enum ExportState: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return 'export.state.'.$this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::Running => 'neutral',
            self::Ready => 'ok',
            self::Failed => 'error',
        };
    }

    public function isReady(): bool
    {
        return self::Ready === $this;
    }
}
