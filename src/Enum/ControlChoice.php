<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was die Steuerungsseite anbietet.
 *
 * Die Auswahl wird an vier Stellen gebraucht — in der Prüfung der Eingabe, in der
 * Vorschau, in der Zuordnung zur Aktion und in der Vorlage. Als Zeichenkette müsste ein
 * neuer Eintrag an allen vieren nachgezogen werden, und die vergessene Stelle wäre
 * diejenige, die still nichts tut.
 *
 * Die Betriebsart ist als Fall dabei, obwohl sie keine Temperatur setzt: Für die Auswahl
 * ist sie eine Möglichkeit unter fünf, und die Ausnahme steht an genau einer Stelle.
 */
enum ControlChoice: string
{
    /** Um einen Betrag verstellen, bezogen auf den jeweiligen aktuellen Wert. */
    case Relative = 'relative';

    /** Ein gemeinsamer Sollwert für alle. */
    case Absolute = 'absolute';

    case Comfort = 'comfort';
    case Saving = 'saving';
    case Mode = 'mode';

    public function label(): string
    {
        return 'control.action_'.$this->value;
    }

    /**
     * Ob die Auswahl eine Betriebsart setzt statt einer Temperatur.
     */
    public function isMode(): bool
    {
        return self::Mode === $this;
    }

    /**
     * Die Aktion, die daraus wird.
     */
    public function operation(): ControlOperation
    {
        return match ($this) {
            self::Absolute => ControlOperation::SetTarget,
            self::Comfort => ControlOperation::SetComfort,
            self::Saving => ControlOperation::SetSaving,
            self::Mode => ControlOperation::SetMode,
            self::Relative => ControlOperation::ChangeTarget,
        };
    }
}
