<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\AnomalyRule;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;

/**
 * Was für diesen Gegenstand gilt: ob geprüft wird, ab wann und wie schwer.
 *
 * Der engste Geltungsbereich gewinnt. Eine Regel für ein Gerät schlägt die für seinen
 * Raum, und die schlägt die für das Objekt. Sonst müsste man für eine Ausnahme die
 * allgemeine Regel abschalten — und verlöre sie überall.
 *
 * Ohne Zeile gilt die Einstellung. Die Vorgabeschwellen sind bewusst zurückhaltend: Ein
 * Regelwerk, das täglich zwanzig Hinweise erzeugt, wird nach einer Woche übersehen.
 */
final readonly class AnomalyPolicy
{
    /**
     * @param list<AnomalyRule>       $rules      die Ausnahmen dieses Objekts
     * @param array<string, float>    $thresholds die Vorgabeschwellen je Art
     */
    public function __construct(
        public array $rules,
        public array $thresholds,
    ) {
    }

    public function allows(AnomalyKind $kind, ?Room $room = null, ?SmartHomeDevice $device = null): bool
    {
        return $this->ruleFor($kind, $room, $device)?->isActive() ?? true;
    }

    public function thresholdFor(AnomalyKind $kind, ?Room $room = null, ?SmartHomeDevice $device = null): float
    {
        return $this->ruleFor($kind, $room, $device)?->getThreshold() ?? $this->thresholds[$kind->value] ?? 0.0;
    }

    public function severityFor(AnomalyKind $kind, ?Room $room = null, ?SmartHomeDevice $device = null): FindingSeverity
    {
        return $this->ruleFor($kind, $room, $device)?->getSeverity() ?? $kind->defaultSeverity();
    }

    /**
     * Die speziellste Regel, die auf diesen Gegenstand passt.
     */
    private function ruleFor(AnomalyKind $kind, ?Room $room, ?SmartHomeDevice $device): ?AnomalyRule
    {
        $found = null;

        foreach ($this->rules as $rule) {
            if ($rule->getKind() !== $kind || !$this->matches($rule, $room, $device)) {
                continue;
            }

            if (null === $found || $rule->precision() > $found->precision()) {
                $found = $rule;
            }
        }

        return $found;
    }

    private function matches(AnomalyRule $rule, ?Room $room, ?SmartHomeDevice $device): bool
    {
        $ruleDevice = $rule->getDevice();
        $ruleRoom = $rule->getRoom();

        if ($ruleDevice instanceof SmartHomeDevice) {
            return $ruleDevice->getId() === $device?->getId();
        }

        if ($ruleRoom instanceof Room) {
            return $ruleRoom->getId() === ($room?->getId() ?? $device?->getRoom()?->getId());
        }

        return true;
    }
}
