<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\NotificationChannel;
use App\Enum\AutomationActionKind;

/**
 * Was eine Aktion tun würde.
 *
 * Der Plan entsteht auch dann, wenn niemand ihn ausführt. Genau das ist der Probelauf:
 * Er zeigt die Aktionen und führt nachweislich nichts aus. Eine Automation, die man nur im
 * Ernstfall erprobt, wird beim ersten Auslösen zum Experiment — mit der Heizung einer
 * bewohnten Wohnung.
 *
 * Zielwerte sammeln sich, Benachrichtigungen stehen für sich. Alle Zielwerte eines Laufs
 * gehen in eine Befehlsgruppe; eine Benachrichtigung greift nicht in die Wohnung ein und
 * geht deshalb ihren eigenen Weg.
 */
final readonly class ActionPlan
{
    /**
     * @param list<ConfirmedChange> $changes  die Zielwerte, die diese Aktion setzen würde
     * @param array<string, string|float> $values   die Zahlen des Beschreibungstexts
     * @param ?string               $refusal  warum nichts geschieht — als Übersetzungsschlüssel
     */
    public function __construct(
        public AutomationActionKind $kind,
        public string $key,
        public array $values = [],
        public array $changes = [],
        public ?NotificationChannel $channel = null,
        public ?string $refusal = null,
    ) {
    }

    /**
     * Ob dieser Plan überhaupt etwas bewirkt.
     */
    public function isEmpty(): bool
    {
        return [] === $this->changes && null === $this->channel;
    }
}
