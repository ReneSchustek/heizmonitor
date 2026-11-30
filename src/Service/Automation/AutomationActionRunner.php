<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\AutomationAction;
use App\Enum\AutomationActionKind;
use App\ValueObject\ActionPlan;
use App\ValueObject\AutomationInput;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Eine Aktion einer Automation.
 *
 * Sie plant, sie führt nicht aus. Das macht den Probelauf möglich: Derselbe Weg
 * erzeugt einmal eine Vorschau und einmal eine Befehlsgruppe. Zwei getrennte Wege ergäben
 * eine Vorschau, die etwas anderes zeigt, als danach geschieht.
 *
 * Zielwerte sammeln sich, Benachrichtigungen stehen für sich. Alle Zielwerte eines Laufs
 * gehen in eine Befehlsgruppe — der Lauf ist damit eine Aktion in der Historie und nicht
 * fünf.
 */
#[AutoconfigureTag('app.automation_action')]
interface AutomationActionRunner
{
    public function kind(): AutomationActionKind;

    public function plan(AutomationAction $action, AutomationInput $input): ActionPlan;
}
