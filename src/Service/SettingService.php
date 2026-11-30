<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Setting;
use App\Entity\User;
use App\Enum\SettingType;
use App\Repository\SettingRepository;
use App\ValueObject\SettingDefinition;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Der Zugriff auf die Einstellungen.
 *
 * Jeder Zugriff nennt die erwartete Art und bekommt einen getippten Wert zurück. Ein
 * `get()` mit gemischtem Rückgabetyp verlagerte die Frage „was ist das eigentlich" an jede
 * Aufrufstelle — und damit auch die Möglichkeit, sie dort falsch zu beantworten.
 *
 * Wird eine Einstellung mit der falschen Art abgerufen, ist das kein Betriebszustand,
 * sondern ein Programmfehler: Er meldet sich sofort und nicht mit einem stillen Ersatzwert.
 *
 * Die gelesenen Werte gelten für eine Anfrage, nicht für die Laufzeit des Prozesses. Ein
 * Arbeiter der Warteschlange lebt Stunden; ohne das Zurücksetzen zwischen zwei Nachrichten
 * arbeitete er bis zum Neustart mit den Werten von damals — und eine geänderte
 * Aufbewahrungsfrist oder ein geänderter Takt bliebe wirkungslos, ohne dass es jemand sähe.
 */
final class SettingService implements ResetInterface
{
    /** @var array<string, Setting>|null */
    private ?array $stored = null;

    public function __construct(
        private readonly SettingCatalog $catalog,
        private readonly SettingRepository $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getInt(string $key): int
    {
        return (int) $this->rawOf($key, SettingType::Integer);
    }

    public function getBool(string $key): bool
    {
        return 'true' === $this->rawOf($key, SettingType::Boolean);
    }

    public function getDuration(string $key): \DateInterval
    {
        return new \DateInterval($this->rawOf($key, SettingType::Duration));
    }

    public function getDecimal(string $key): float
    {
        return (float) $this->rawOf($key, SettingType::Decimal);
    }

    public function getText(string $key): string
    {
        return $this->rawOf($key, SettingType::Text);
    }

    /**
     * Der abgelegte Wert als Text — für die Oberfläche, die alle Arten gleich anzeigt.
     */
    public function raw(string $key): string
    {
        $definition = $this->catalog->get($key);

        return ($this->stored()[$key] ?? null)?->getValue() ?? $definition->defaultValue;
    }

    /**
     * Ob hier noch der Vorgabewert gilt. Die Oberfläche sagt das dazu: Ein Wert, der
     * zufällig dem Vorgabewert entspricht, ist etwas anderes als einer, den niemand
     * angefasst hat.
     */
    public function isDefault(string $key): bool
    {
        $this->catalog->get($key);

        return !isset($this->stored()[$key]);
    }

    public function changedAt(string $key): ?\DateTimeImmutable
    {
        return ($this->stored()[$key] ?? null)?->getChangedAt();
    }

    public function changedBy(string $key): ?User
    {
        return ($this->stored()[$key] ?? null)?->getChangedBy();
    }

    /**
     * Setzt einen Wert. Ein Wert, der zur Art nicht passt, wird abgewiesen — er wäre beim
     * nächsten Lesen ein Fehler an einer Stelle, die mit der Eingabe nichts zu tun hat.
     */
    public function set(string $key, string $value, ?User $changedBy): void
    {
        $definition = $this->catalog->get($key);

        if (!$definition->type->accepts($value)) {
            throw new \InvalidArgumentException(\sprintf('Der Wert "%s" passt nicht zur Art "%s" der Einstellung "%s".', $value, $definition->type->value, $key));
        }

        $stored = $this->stored();
        $setting = $stored[$key] ?? new Setting($key, $value, $definition->scope, $this->clock->now());

        $setting->change($value, $changedBy, $this->clock->now());
        $this->settings->save($setting);

        $stored[$key] = $setting;
        $this->stored = $stored;
    }

    /**
     * Setzt eine Einstellung auf ihren Vorgabewert zurück, indem die abgelegte Zeile
     * verschwindet. Der Vorgabewert wird damit wieder wirksam — auch dann, wenn er sich
     * mit einer künftigen Fassung ändert.
     *
     * Sie heißt nicht `reset()`: Diesen Namen trägt das Vergessen des Zwischenspeichers,
     * das der Rahmen zwischen zwei Anfragen aufruft. Zwei so verschiedene Vorgänge unter
     * einem Namen wären genau die Verwechslung, die man erst im Betrieb bemerkt.
     */
    public function restoreDefault(string $key): void
    {
        $this->catalog->get($key);
        $stored = $this->stored();
        $setting = $stored[$key] ?? null;

        if (null === $setting) {
            return;
        }

        $this->settings->remove($setting);

        unset($stored[$key]);
        $this->stored = $stored;
    }

    /**
     * Vergisst die gelesenen Werte. Der Rahmen ruft das zwischen zwei Anfragen und zwischen
     * zwei Nachrichten auf.
     */
    public function reset(): void
    {
        $this->stored = null;
    }

    private function rawOf(string $key, SettingType $expected): string
    {
        $definition = $this->catalog->get($key);

        if ($definition->type !== $expected) {
            throw new \LogicException(\sprintf('Die Einstellung "%s" ist vom Typ "%s" und wurde als "%s" gelesen.', $key, $definition->type->value, $expected->value));
        }

        return $this->valueOf($definition);
    }

    private function valueOf(SettingDefinition $definition): string
    {
        return ($this->stored()[$definition->key] ?? null)?->getValue() ?? $definition->defaultValue;
    }

    /**
     * @return array<string, Setting>
     */
    private function stored(): array
    {
        return $this->stored ??= $this->settings->findAllByKey();
    }
}
