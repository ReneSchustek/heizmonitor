<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine Gruppe von Einstellungen — und damit eine Seite.
 *
 * Sie ist beschrieben und nicht bloß benannt: Ohne Zeichen und ohne Reihenfolge wäre die
 * Übersicht eine Aufzählung, und eine neue Gruppe erschiene irgendwo dazwischen.
 */
final readonly class SettingGroup
{
    /**
     * @param string                 $icon        Name einer Zeichnung aus `assets/icons/`
     * @param list<SettingDefinition> $definitions die Einstellungen dieser Gruppe, in der
     *                                             Reihenfolge der Konfiguration
     */
    public function __construct(
        public string $name,
        public string $icon,
        public array $definitions,
    ) {
    }

    public function labelKey(): string
    {
        return 'setting.group.'.$this->name;
    }

    /**
     * Der Satz auf der Kachel. Er sagt, was in der Gruppe steht — sonst müsste man jede
     * Gruppe einmal öffnen, um zu erfahren, ob das Gesuchte darin liegt.
     */
    public function descriptionKey(): string
    {
        return 'setting.group_hint.'.$this->name;
    }

    public function count(): int
    {
        return \count($this->definitions);
    }
}
