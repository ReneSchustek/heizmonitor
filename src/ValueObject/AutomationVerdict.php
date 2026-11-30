<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\NotificationChannel;

/**
 * Was eine Automation jetzt täte.
 *
 * Ein Urteil und keine Ausführung. Dasselbe Urteil trägt den Probelauf und den Ernstfall
 * — deshalb zeigt die Vorschau genau das, was danach geschieht.
 *
 * Auch das Nichtauslösen ist ein Urteil. Wer wissen will, warum seine Automation
 * schweigt, findet die Antwort nur, wenn das Schweigen einen Grund nennt.
 */
final readonly class AutomationVerdict
{
    /**
     * @param list<ActionPlan> $plans     was die Aktionen täten
     * @param ?string          $blockedBy die Bedingung, die im Weg stand
     * @param bool             $deferred  ob ein Urlaub oder eine Auszeit sie zurückhält
     */
    private function __construct(
        public TriggerMatch $match,
        public array $plans = [],
        public ?string $blockedBy = null,
        public bool $deferred = false,
    ) {
    }

    /**
     * @param list<ActionPlan> $plans
     */
    public static function triggered(TriggerMatch $match, array $plans): self
    {
        return new self($match, $plans);
    }

    public static function notTriggered(TriggerMatch $match): self
    {
        return new self($match);
    }

    public static function blocked(TriggerMatch $match, string $condition): self
    {
        return new self($match, [], $condition);
    }

    public static function deferred(TriggerMatch $match): self
    {
        return new self($match, [], null, true);
    }

    /**
     * Ob überhaupt etwas geschähe.
     */
    public function acts(): bool
    {
        return $this->match->matched && null === $this->blockedBy && !$this->deferred;
    }

    /**
     * Alle Zielwerte der Aktionen, jedes Gerät einmal.
     *
     * Die spätere Aktion gewinnt. Die Reihenfolge der Aktionen ist Absicht: „Erst das
     * Profil, dann das Bad zwei Grad wärmer" soll genau das ergeben.
     *
     * @return list<ConfirmedChange>
     */
    public function changes(): array
    {
        $byDevice = [];

        foreach ($this->plans as $plan) {
            foreach ($plan->changes as $change) {
                $byDevice[(int) $change->device->getId()] = $change;
            }
        }

        return array_values($byDevice);
    }

    /**
     * Die Wege, über die benachrichtigt würde.
     *
     * @return list<NotificationChannel>
     */
    public function channels(): array
    {
        $channels = [];

        foreach ($this->plans as $plan) {
            if (null !== $plan->channel) {
                $channels[(int) $plan->channel->getId()] = $plan->channel;
            }
        }

        return array_values($channels);
    }
}
