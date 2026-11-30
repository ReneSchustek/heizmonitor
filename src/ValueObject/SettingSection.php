<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Abschnitt der Übersicht — mehrere Gruppen unter einer Überschrift.
 *
 * Alle Kacheln in einer Reihe wären eine Wand. Nach denselben Bereichen geordnet wie die
 * Navigation findet man die Gruppe, ohne jede einzelne zu lesen. Der Abschnitt ist keine
 * Seite: Geändert wird weiter in der Gruppe, er ordnet nur den Weg dorthin.
 */
final readonly class SettingSection
{
    /**
     * @param list<SettingGroup> $groups die Gruppen dieses Abschnitts, in der Reihenfolge
     *                                   der Konfiguration
     */
    public function __construct(
        public string $name,
        public array $groups,
    ) {
    }

    public function labelKey(): string
    {
        return 'setting.section.'.$this->name;
    }
}
