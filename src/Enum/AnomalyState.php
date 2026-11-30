<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wo eine Auffälligkeit in der Bearbeitung steht.
 *
 * Verworfen ist nicht erledigt. Erledigt heißt: Es wurde etwas getan. Verworfen heißt:
 * Der Hinweis war für diesen Fall keiner — und deshalb schweigt die Anwendung dazu eine
 * Weile, statt ihn am nächsten Tag erneut zu bringen.
 *
 * Zur Kenntnis genommen ist ein eigener Zustand. Wer einen Hinweis gesehen hat, aber noch
 * nichts tun konnte, soll ihn nicht wegwerfen müssen, um die Liste ruhig zu bekommen.
 */
enum AnomalyState: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return 'anomaly.state.'.$this->value;
    }

    /**
     * Ob dieser Zustand noch Aufmerksamkeit verlangt.
     */
    public function isOpen(): bool
    {
        return self::Open === $this || self::Acknowledged === $this;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Open => 'warn',
            self::Acknowledged => 'neutral',
            self::Resolved => 'ok',
            self::Dismissed => 'neutral',
        };
    }
}
