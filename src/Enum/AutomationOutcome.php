<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie ein Lauf einer Automation ausgegangen ist.
 *
 * „Nicht ausgelöst" ist ein Ergebnis. Wer wissen will, warum seine Automation schweigt,
 * findet die Antwort nur, wenn auch das Schweigen einen Eintrag hat — allerdings nur dort,
 * wo es eine Aussage ist: Ein Eintrag je Minute ergäbe ein Protokoll, in dem nichts steht.
 */
enum AutomationOutcome: string
{
    /** Ausgelöst und ausgeführt. */
    case Executed = 'executed';

    /** Der Auslöser traf zu, eine Bedingung nicht. */
    case ConditionsFailed = 'conditions_failed';

    /** Ausgelöst, aber ein Urlaub oder eine Auszeit läuft. */
    case Deferred = 'deferred';

    /** Die Höchstzahl je Zeitraum ist erreicht; die Automation hat sich abgeschaltet. */
    case LimitReached = 'limit_reached';

    /** Die Steuerungskette hat abgelehnt — kein Gerät, keine Fähigkeit, kein Wert. */
    case Refused = 'refused';

    public function label(): string
    {
        return 'automation.outcome.'.$this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Executed => 'ok',
            self::ConditionsFailed, self::Deferred => 'neutral',
            self::LimitReached, self::Refused => 'warn',
        };
    }
}
