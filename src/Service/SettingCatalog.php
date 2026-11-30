<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\SettingScope;
use App\Enum\SettingType;
use App\ValueObject\SettingDefinition;
use App\ValueObject\SettingGroup;
use App\ValueObject\SettingSection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Das Verzeichnis der Einstellungen, die es überhaupt gibt.
 *
 * Es entsteht aus der Konfiguration und wird beim ersten Zugriff einmal geprüft. Eine
 * fehlerhafte Beschreibung fällt damit beim Start auf und nicht erst, wenn jemand die
 * betroffene Einstellung öffnet.
 */
final class SettingCatalog
{
    /** @var array<string, SettingDefinition>|null */
    private ?array $definitions = null;

    /** @var array<string, SettingGroup>|null */
    private ?array $groups = null;

    /** @var array<string, SettingSection>|null */
    private ?array $sections = null;

    /**
     * @param array<string, array<string, string>> $configured
     * @param array<string, string>                $groupIcons Gruppenname auf Zeichen, in
     *                                                         der Reihenfolge der Übersicht
     * @param array<string, list<string>>          $sectioning Abschnittsname auf die
     *                                                         Gruppen, die er trägt
     */
    public function __construct(
        #[Autowire('%app.settings%')]
        private readonly array $configured,
        #[Autowire('%app.setting_groups%')]
        private readonly array $groupIcons,
        #[Autowire('%app.setting_sections%')]
        private readonly array $sectioning = [],
    ) {
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function all(): array
    {
        return $this->definitions ??= $this->build();
    }

    public function get(string $key): SettingDefinition
    {
        return $this->all()[$key] ?? throw new \InvalidArgumentException(\sprintf('Die Einstellung "%s" ist nicht beschrieben.', $key));
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * Die Gruppen in der Reihenfolge, in der sie beschrieben sind — die Übersicht zeigt
     * damit dieselbe Gliederung, die auch in der Datei steht.
     *
     * @return array<string, SettingGroup>
     */
    public function groups(): array
    {
        return $this->groups ??= $this->buildGroups();
    }

    public function hasGroup(string $group): bool
    {
        return isset($this->groups()[$group]);
    }

    /**
     * Die Abschnitte der Übersicht, jeder mit seinen Gruppen.
     *
     * @return array<string, SettingSection>
     */
    public function sections(): array
    {
        return $this->sections ??= $this->buildSections();
    }

    public function group(string $group): SettingGroup
    {
        return $this->groups()[$group] ?? throw new \InvalidArgumentException(\sprintf('Die Gruppe "%s" ist nicht beschrieben.', $group));
    }

    /**
     * @return array<string, SettingDefinition>
     */
    private function build(): array
    {
        $definitions = [];

        foreach ($this->configured as $key => $description) {
            $definitions[$key] = new SettingDefinition(
                $key,
                SettingType::from($this->field($key, $description, 'type')),
                $this->field($key, $description, 'default'),
                $this->field($key, $description, 'group'),
                SettingScope::from($this->field($key, $description, 'scope')),
                self::choicesOf($description),
            );
        }

        return $definitions;
    }

    /**
     * Eine Gruppe ohne Beschreibung bekäme eine Seite ohne Titel und ohne Weg dorthin.
     * Deshalb bricht sie hier und nicht erst, wenn jemand die Übersicht öffnet.
     *
     * @return array<string, SettingGroup>
     */
    private function buildGroups(): array
    {
        $members = [];

        foreach ($this->all() as $definition) {
            if (!isset($this->groupIcons[$definition->group])) {
                throw new \InvalidArgumentException(\sprintf('Die Gruppe "%s" der Einstellung "%s" ist nicht beschrieben.', $definition->group, $definition->key));
            }

            $members[$definition->group][] = $definition;
        }

        $groups = [];

        foreach ($this->groupIcons as $name => $icon) {
            if (isset($members[$name])) {
                $groups[$name] = new SettingGroup($name, $icon, $members[$name]);
            }
        }

        return $groups;
    }

    /**
     * Eine Gruppe, die in keinem Abschnitt steht, wäre auf der Übersicht nicht zu sehen —
     * die Einstellungen darin gäbe es, aber niemand käme hin. Deshalb bricht es hier.
     *
     * @return array<string, SettingSection>
     */
    private function buildSections(): array
    {
        $groups = $this->groups();
        $sections = [];
        $placed = [];

        foreach ($this->sectioning as $name => $members) {
            $chosen = [];

            foreach ($members as $group) {
                if (!isset($groups[$group])) {
                    throw new \InvalidArgumentException(\sprintf('Der Abschnitt "%s" nennt die unbekannte Gruppe "%s".', $name, $group));
                }

                $chosen[] = $groups[$group];
                $placed[$group] = true;
            }

            $sections[$name] = new SettingSection($name, $chosen);
        }

        $missing = array_diff(array_keys($groups), array_keys($placed));

        if ([] !== $missing) {
            throw new \InvalidArgumentException(\sprintf('Diese Gruppen stehen in keinem Abschnitt: %s.', implode(', ', $missing)));
        }

        return $sections;
    }

    /**
     * Die erlaubten Werte, kommagetrennt in der Konfiguration. Ohne Angabe: freie Eingabe.
     *
     * @param array<string, string> $description
     *
     * @return list<string>
     */
    private static function choicesOf(array $description): array
    {
        $choices = trim($description['choices'] ?? '');

        return '' === $choices ? [] : array_map(trim(...), explode(',', $choices));
    }

    /**
     * @param array<string, string> $description
     */
    private function field(string $key, array $description, string $field): string
    {
        return $description[$field] ?? throw new \InvalidArgumentException(\sprintf('Der Beschreibung der Einstellung "%s" fehlt "%s".', $key, $field));
    }
}
