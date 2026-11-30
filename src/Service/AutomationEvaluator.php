<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Automation;
use App\Entity\AutomationAction;
use App\Enum\AutomationOutcome;
use App\Service\Automation\AutomationActionRunner;
use App\Service\Automation\AutomationTrigger;
use App\Service\Automation\Conditions;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;
use App\ValueObject\AutomationVerdict;
use App\ValueObject\TriggerMatch;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Entscheidet, ob eine Automation auslöst — und was sie täte.
 *
 * Sie tut nichts. Auslöser, Bedingungen und Aktionspläne entstehen hier; ob daraus eine
 * Befehlsgruppe wird, entscheidet der Lauf. Diese Trennung macht den Probelauf
 * möglich: Dieselbe Auswertung erzeugt einmal eine Vorschau und einmal eine Ausführung —
 * zwei getrennte Wege ergäben eine Vorschau, die etwas anderes zeigt, als danach geschieht.
 *
 * Ohne Datenbank prüfbar. Sie bekommt ihre Eingaben als Wertobjekt.
 */
final readonly class AutomationEvaluator
{
    /**
     * @param iterable<AutomationTrigger>      $triggers
     * @param iterable<AutomationActionRunner> $runners
     */
    public function __construct(
        #[AutowireIterator('app.automation_trigger')]
        private iterable $triggers,
        #[AutowireIterator('app.automation_action')]
        private iterable $runners,
        private Conditions $conditions,
    ) {
    }

    /**
     * Was jetzt geschähe.
     */
    public function evaluate(Automation $automation, AutomationInput $input): AutomationVerdict
    {
        $match = $this->triggerFor($automation, $input);

        if (!$match->matched) {
            return AutomationVerdict::notTriggered($match);
        }

        $unmet = $this->conditions->firstUnmet($automation, $input);

        if (null !== $unmet) {
            return AutomationVerdict::blocked($match, $unmet);
        }

        // Ein laufender Urlaub hat Vorrang, sofern die Automation nicht ausdrücklich dafür
        // angelegt ist: Wer verreist ist, hat eine Entscheidung getroffen.
        if ($this->stopsForAbsence($automation, $input)) {
            return AutomationVerdict::deferred($match);
        }

        return AutomationVerdict::triggered($match, $this->plansFor($automation, $input));
    }

    /**
     * Ob ein laufender Urlaub oder eine Auszeit diese Automation zurückhält.
     */
    private function stopsForAbsence(Automation $automation, AutomationInput $input): bool
    {
        if ($automation->overridesAbsence()) {
            return false;
        }

        // Aktionen, die nicht in die Wohnung greifen, halten nichts zurück — eine
        // Benachrichtigung während des Urlaubs ist erst recht erwünscht.
        foreach ($automation->orderedActions() as $action) {
            if ($action->getKind()->changesHeating()) {
                return $input->absent || $input->overridden;
            }
        }

        return false;
    }

    /**
     * Die Pläne aller Aktionen, in ihrer festen Reihenfolge.
     *
     * @return list<ActionPlan>
     */
    private function plansFor(Automation $automation, AutomationInput $input): array
    {
        return array_map(
            fn (AutomationAction $action): ActionPlan => $this->runnerFor($action)->plan($action, $input),
            $automation->orderedActions(),
        );
    }

    private function triggerFor(Automation $automation, AutomationInput $input): TriggerMatch
    {
        foreach ($this->triggers as $trigger) {
            if ($trigger->kind() === $automation->getTrigger()) {
                return $trigger->evaluate($automation, $input);
            }
        }

        return TriggerMatch::missed('automation.observed.unknown_trigger');
    }

    /**
     * @throws \LogicException wenn eine Aktionsart ohne Umsetzung in der Datenbank steht
     */
    private function runnerFor(AutomationAction $action): AutomationActionRunner
    {
        foreach ($this->runners as $runner) {
            if ($runner->kind() === $action->getKind()) {
                return $runner;
            }
        }

        throw new \LogicException(\sprintf('Für die Aktionsart "%s" gibt es keine Umsetzung.', $action->getKind()->value));
    }

    /**
     * Das Ergebnis eines Urteils, wie es ins Protokoll geht.
     */
    public static function outcomeOf(AutomationVerdict $verdict): AutomationOutcome
    {
        return match (true) {
            null !== $verdict->blockedBy => AutomationOutcome::ConditionsFailed,
            $verdict->deferred => AutomationOutcome::Deferred,
            default => AutomationOutcome::Executed,
        };
    }
}
