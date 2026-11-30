<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Enum\Capability;

/**
 * Eine Momentaufnahme eines Geräts.
 *
 * Keine Messung. Sie wird abgerufen, angezeigt und wieder vergessen; gespeichert wird
 * an anderer Stelle und zu anderen Zeitpunkten.
 *
 * Was fehlt, fehlt. Ein Gerät ohne Ventilrückmeldung hat hier keinen Eintrag für das
 * Ventil — keine Null, keinen Strich. Eine Null wäre eine Aussage über ein geschlossenes
 * Ventil, und die hat niemand gemacht.
 *
 * Ein nicht erreichbares Gerät zeigt keinen alten Wert. Es zeigt, dass es nicht
 * erreichbar war; alles andere sähe aus wie ein gültiger Wert von jetzt.
 */
final readonly class LiveReading
{
    /**
     * @param array<string, float|int|bool|string> $values  was das Gerät gemeldet hat
     * @param string|null                          $problem Übersetzungsschlüssel, falls es
     *                                                      nichts gemeldet hat
     */
    public function __construct(
        public SmartHomeDevice $device,
        public \DateTimeImmutable $checkedAt,
        public array $values = [],
        public ?string $problem = null,
    ) {
    }

    public function isReachable(): bool
    {
        return null === $this->problem;
    }

    public function has(Capability $capability): bool
    {
        return \array_key_exists($capability->value, $this->values);
    }

    public function value(Capability $capability): float|int|bool|string|null
    {
        return $this->values[$capability->value] ?? null;
    }

    /**
     * Die gemeldeten Werte in fester Reihenfolge, jeder mit seiner Fähigkeit.
     *
     * Die Reihenfolge kommt aus der Aufzählung und nicht aus der Antwort der Anlage: Sonst
     * stünde die Temperatur einmal oben und beim nächsten Gerät in der Mitte.
     *
     * `number` steht dabei, damit die Vorlage nicht raten muss, ob sich der Wert
     * formatieren lässt: Eine Betriebsart kommt als Wort und wird nicht gerechnet.
     *
     * @return list<array{capability: Capability, value: float|int|bool|string, number: float|null}>
     */
    public function entries(): array
    {
        $entries = [];

        foreach (Capability::cases() as $capability) {
            if ($this->has($capability)) {
                $entries[] = [
                    'capability' => $capability,
                    'value' => $this->values[$capability->value],
                    'number' => $this->number($capability),
                ];
            }
        }

        return $entries;
    }

    /**
     * Ein Zahlenwert, sofern das Gerät ihn gemeldet hat.
     */
    public function number(Capability $capability): ?float
    {
        $value = $this->value($capability);

        return \is_float($value) || \is_int($value) ? (float) $value : null;
    }
}
