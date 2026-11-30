<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie eine Steueraktion insgesamt ausgegangen ist.
 *
 * `PartiallyFailed` ist ein eigener Zustand und kein Sonderfall von `Failed`. „Vier von
 * fünf Räumen umgestellt" ist eine andere Lage als „nichts umgestellt": Im einen Fall muss
 * jemand einen Raum nacharbeiten, im anderen die Anlage prüfen.
 */
enum ControlGroupState: string
{
    case Planned = 'planned';
    case Running = 'running';
    case Completed = 'completed';
    case PartiallyFailed = 'partially_failed';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';

    public function label(): string
    {
        return 'control.group_state.'.$this->value;
    }

    public function isFinished(): bool
    {
        return self::Planned !== $this && self::Running !== $this;
    }

    /**
     * Der Zustand, der zu einem Ergebnis gehört.
     */
    public static function of(int $successful, int $failed): self
    {
        return match (true) {
            $successful > 0 && $failed > 0 => self::PartiallyFailed,
            $failed > 0 => self::Failed,
            default => self::Completed,
        };
    }
}
