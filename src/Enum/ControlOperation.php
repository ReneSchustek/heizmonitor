<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was ein Steuerbefehl bewirken soll.
 *
 * Sie steht neben `Capability`: Eine Fähigkeit sagt, was ein Gerät kann; eine Aktion sagt,
 * was jemand vorhatte. „Solltemperatur um zwei Grad senken" und „Solltemperatur auf 19
 * setzen" enden beide bei derselben Fähigkeit und sind trotzdem verschiedene Absichten —
 * und nur die Absicht erklärt später den Eintrag im Protokoll.
 */
enum ControlOperation: string
{
    case SetTarget = 'set_target';
    case ChangeTarget = 'change_target';
    case SetComfort = 'set_comfort';
    case SetSaving = 'set_saving';
    case SetMode = 'set_mode';
    case ActivateVacation = 'activate_vacation';
    case DeactivateVacation = 'deactivate_vacation';
    case Restore = 'restore';

    public function label(): string
    {
        return 'control.operation.'.$this->value;
    }

    /**
     * Welche Fähigkeit das Gerät haben muss, damit diese Aktion überhaupt zulässig ist.
     *
     * Vor jedem Steuerbefehl wird gefragt. Ein Befehl an ein Gerät, das ihn nicht
     * kennt, ist kein Fehler des Benutzers, sondern einer der Anwendung.
     */
    public function requires(): Capability
    {
        return match ($this) {
            self::SetTarget, self::ChangeTarget, self::Restore => Capability::TemperatureWrite,
            self::SetComfort => Capability::ComfortWrite,
            self::SetSaving => Capability::SavingWrite,
            self::SetMode => Capability::ModeWrite,
            self::ActivateVacation, self::DeactivateVacation => Capability::VacationWrite,
        };
    }

    /**
     * Ob die Aktion eine Temperatur setzt — nur dann wird gegen den Regelbereich geprüft.
     */
    public function isTemperature(): bool
    {
        return \in_array($this, [self::SetTarget, self::ChangeTarget, self::SetComfort, self::SetSaving, self::Restore], true);
    }
}
