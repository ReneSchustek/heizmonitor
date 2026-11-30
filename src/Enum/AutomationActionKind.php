<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was eine Automation tut, wenn sie auslöst.
 *
 * Jede Aktion geht denselben Weg wie ein Handgriff — über die Steuerungskette mit
 * Fähigkeitsprüfung, Befehlsgruppe und Historie. Der einzige Unterschied ist der Auslöser:
 * kein Mensch, sondern eine Bedingung. Das Protokoll ist hier unverzichtbar, weil die
 * Bestätigung entfällt.
 */
enum AutomationActionKind: string
{
    case SetTarget = 'set_target';
    case ChangeTarget = 'change_target';
    case ApplyProfile = 'apply_profile';
    case SwitchGroup = 'switch_group';
    case Notify = 'notify';

    public function label(): string
    {
        return 'automation.action.'.$this->value;
    }

    public function help(): string
    {
        return 'automation.action_help.'.$this->value;
    }

    /**
     * Ob diese Aktion eine Zahl braucht — Grad oder Gradabstand.
     */
    public function needsValue(): bool
    {
        return self::SetTarget === $this || self::ChangeTarget === $this;
    }

    /**
     * Ob diese Aktion einen Raum braucht.
     *
     * Ein Profil gilt ohne Raum für das ganze Objekt; eine Solltemperatur braucht dagegen
     * einen — „alle Räume auf 23 Grad" ist ein Profil und keine Einzelaktion.
     */
    public function needsRoom(): bool
    {
        return self::SetTarget === $this || self::ChangeTarget === $this;
    }

    /**
     * Ob diese Aktion ein Heizprofil braucht.
     */
    public function needsProfile(): bool
    {
        return self::ApplyProfile === $this;
    }

    /**
     * Ob diese Aktion eine Gerätegruppe braucht.
     */
    public function needsGroup(): bool
    {
        return self::SwitchGroup === $this;
    }

    /**
     * Ob diese Aktion in die Wohnung eingreift.
     *
     * Eine Benachrichtigung tut das nicht — sie darf deshalb auch während eines laufenden
     * Urlaubs hinausgehen.
     */
    public function changesHeating(): bool
    {
        return self::Notify !== $this;
    }
}
