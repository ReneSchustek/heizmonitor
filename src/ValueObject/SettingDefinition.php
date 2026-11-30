<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\SettingScope;
use App\Enum\SettingType;

/**
 * Was es über eine Einstellung zu wissen gibt, bevor jemand sie geändert hat.
 *
 * Die Beschreibung kommt aus der Konfiguration, nicht aus der Datenbank: Eine frische
 * Installation ist damit sofort lauffähig, und ein Wert, den niemand angefasst hat,
 * braucht keine Zeile in der Tabelle.
 */
final readonly class SettingDefinition
{
    /**
     * @param list<string> $choices die erlaubten Werte. Leer heißt: freie Eingabe. Eine
     *                              feste Auswahl gehört dorthin, wo die Folgen eines Werts
     *                              erklärungsbedürftig sind — dann steht die Erklärung an
     *                              der Auswahl statt in einer Fußnote
     */
    public function __construct(
        public string $key,
        public SettingType $type,
        public string $defaultValue,
        public string $group,
        public SettingScope $scope,
        public array $choices = [],
    ) {
        if (!$type->accepts($defaultValue)) {
            throw new \InvalidArgumentException(\sprintf('Der Vorgabewert "%s" der Einstellung "%s" passt nicht zur Art "%s".', $defaultValue, $key, $type->value));
        }
    }

    /**
     * Der Übersetzungsschlüssel der Erklärung, die in der Oberfläche unter der Einstellung
     * steht. Er wird aus dem Schlüssel abgeleitet, damit keine zweite Liste entsteht, die
     * mit der ersten auseinanderläuft.
     */
    public function descriptionKey(): string
    {
        return 'setting.'.$this->key.'.description';
    }

    /**
     * Ob der Wert aus einer festen Auswahl kommt.
     */
    public function hasChoices(): bool
    {
        return [] !== $this->choices;
    }

    /**
     * Der Übersetzungsschlüssel einer einzelnen Auswahl. Er trägt die Folgen mit: Wer den
     * Minutentakt wählt, soll dort lesen, welche Datenmenge er damit erzeugt.
     */
    public function choiceKey(string $value): string
    {
        return 'setting.'.$this->key.'.choice.'.strtolower($value);
    }

    public function labelKey(): string
    {
        return 'setting.'.$this->key.'.label';
    }
}
