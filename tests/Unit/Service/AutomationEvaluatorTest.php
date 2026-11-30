<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Enum\AutomationActionKind;
use App\Enum\AutomationTriggerKind;
use App\Service\Automation\AbsenceTrigger;
use App\Service\Automation\Conditions;
use App\Service\AutomationEvaluator;
use App\Tests\Support\BuildsAutomationInput;
use App\ValueObject\AutomationVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Auswertung entscheidet, sie handelt nicht.
 *
 * Eine Art ohne Umsetzung ist ein Programmfehler, kein Betriebszustand. Ein Auslöser,
 * den niemand auswertet, löste sonst stillschweigend nie aus; eine Aktion ohne Umsetzung
 * täte stillschweigend nichts. Beides muss auffallen.
 */
#[CoversClass(AutomationEvaluator::class)]
#[CoversClass(AutomationVerdict::class)]
final class AutomationEvaluatorTest extends TestCase
{
    use BuildsAutomationInput;

    public function testAnUnknownTriggerNeverFires(): void
    {
        $evaluator = new AutomationEvaluator([], [], new Conditions());

        $verdict = $evaluator->evaluate(
            $this->automation(AutomationTriggerKind::Absence),
            $this->automationInput(absent: true),
        );

        self::assertFalse($verdict->acts());
        self::assertSame('automation.observed.unknown_trigger', $verdict->match->key);
    }

    public function testAnActionKindWithoutAnImplementationIsAProgramError(): void
    {
        $automation = $this->automation(AutomationTriggerKind::Absence);
        $automation->setOverridesAbsence(true);
        $automation->addAction($this->automationAction(AutomationActionKind::SetTarget));

        $evaluator = new AutomationEvaluator([new AbsenceTrigger()], [], new Conditions());

        $this->expectException(\LogicException::class);

        $evaluator->evaluate($automation, $this->automationInput(absent: true));
    }

    public function testAnAutomationWithoutActionsIsHeldBackByNothing(): void
    {
        // Ohne Aktion gibt es nichts, was in die Wohnung greift — und damit auch nichts, was
        // ein laufender Urlaub zurückhalten müsste.
        $evaluator = new AutomationEvaluator([new AbsenceTrigger()], [], new Conditions());

        $verdict = $evaluator->evaluate(
            $this->automation(AutomationTriggerKind::Absence),
            $this->automationInput(absent: true, overridden: true),
        );

        self::assertTrue($verdict->acts());
        self::assertSame([], $verdict->plans);
        self::assertSame([], $verdict->changes());
        self::assertSame([], $verdict->channels());
    }
}
