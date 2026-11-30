<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie weit ein einzelner Steuerbefehl ist.
 *
 * `Success` heißt: nachgelesen und bestätigt. Eine Anlage, die einen Befehl annimmt und
 * nicht ausführt, darf nicht als Erfolg gelten — sonst steht in der Anwendung eine
 * Temperatur, die im Zimmer niemand eingestellt hat.
 */
enum ControlCommandState: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Success = 'success';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return 'control.command_state.'.$this->value;
    }

    public function isFinished(): bool
    {
        return self::Success === $this || self::Failed === $this || self::Cancelled === $this;
    }
}
