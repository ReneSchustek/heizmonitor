<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Anomaly;
use App\Entity\AnomalyRule;
use App\Enum\AnomalyKind;
use App\Enum\AnomalyScope;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;
use App\Tests\Support\BuildsAnomalyInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Eine Auffälligkeit und die Regel, die über sie entscheidet.
 *
 * Eine fortdauernde ist ein Datensatz, der fortgeschrieben wird. Der Beginn bleibt, wo
 * er war; nur der letzte Blick wandert mit.
 *
 * Was einmal auffiel, bleibt nachlesbar. Ein beendeter Eintrag verschwindet nicht, und
 * ein einmal gesetztes Ende wird nicht später überschrieben — sonst wäre die Dauer eine
 * Frage des Zeitpunkts, an dem jemand hinsieht.
 */
#[CoversClass(Anomaly::class)]
#[CoversClass(AnomalyRule::class)]
#[CoversClass(AnomalyState::class)]
#[CoversClass(AnomalyScope::class)]
final class AnomalyRecordTest extends TestCase
{
    use BuildsAnomalyInput;

    public function testAContinuedAnomalyKeepsItsBeginning(): void
    {
        $anomaly = $this->anomaly();
        $started = $anomaly->getStartedAt();

        $anomaly->continue($this->anomalyMoment('+1 hour'), ['%minutes%' => '180'], 80.0);

        self::assertEquals($started, $anomaly->getStartedAt());
        self::assertEquals($this->anomalyMoment('+1 hour'), $anomaly->getLastSeenAt());
        self::assertSame(['%minutes%' => '180'], $anomaly->getObservation());
        self::assertSame(80.0, $anomaly->getCoverage());
        self::assertTrue($anomaly->isThin());
    }

    public function testAFullCoverageIsNotThin(): void
    {
        self::assertFalse($this->anomaly()->isThin());
        self::assertSame(100.0, $this->anomaly()->getCoverage());
    }

    public function testAnEndOnceSetIsNotMovedAgain(): void
    {
        $anomaly = $this->anomaly();
        $anomaly->end($this->anomalyMoment('+1 hour'));
        $anomaly->end($this->anomalyMoment('+5 hours'));

        self::assertEquals($this->anomalyMoment('+1 hour'), $anomaly->getEndedAt());
        self::assertFalse($anomaly->stillRuns());
    }

    public function testAContinuationRevivesAnEndedAnomaly(): void
    {
        // Wer wieder auffällt, fällt wieder auf: Ein zweiter Datensatz derselben Sache
        // ergäbe zwei Zeilen für einen Vorgang.
        $anomaly = $this->anomaly();
        $anomaly->end($this->anomalyMoment('+1 hour'));
        $anomaly->continue($this->anomalyMoment('+2 hours'), [], 100.0);

        self::assertTrue($anomaly->stillRuns());
    }

    public function testAnEmptyNoteIsNoNote(): void
    {
        $anomaly = $this->anomaly();
        $anomaly->resolve($this->anomalyMoment(), null, '   ');

        self::assertNull($anomaly->getNote());
        self::assertSame(AnomalyState::Resolved, $anomaly->getState());
        self::assertFalse($anomaly->isOpen());
    }

    public function testAcknowledgedStillAsksForAttention(): void
    {
        $anomaly = $this->anomaly();
        $anomaly->acknowledge($this->anomalyMoment(), null, 'Ersatzteil bestellt.');

        self::assertTrue($anomaly->isOpen());
        self::assertSame('Ersatzteil bestellt.', $anomaly->getNote());
        self::assertEquals($this->anomalyMoment(), $anomaly->getHandledAt());
    }

    public function testDismissedIsNotResolved(): void
    {
        $anomaly = $this->anomaly();
        $anomaly->dismiss($this->anomalyMoment(), null, null);

        self::assertSame(AnomalyState::Dismissed, $anomaly->getState());
        self::assertFalse($anomaly->isOpen());
        self::assertSame('neutral', $anomaly->getState()->tone());
    }

    public function testEveryStateNamesItsOwnLabelAndTone(): void
    {
        foreach (AnomalyState::cases() as $state) {
            self::assertSame('anomaly.state.'.$state->value, $state->label());
            self::assertNotSame('', $state->tone());
        }

        self::assertSame('warn', AnomalyState::Open->tone());
        self::assertSame('ok', AnomalyState::Resolved->tone());
    }

    public function testEveryScopeNamesItsLabel(): void
    {
        foreach (AnomalyScope::cases() as $scope) {
            self::assertSame('anomaly.scope.'.$scope->value, $scope->label());
        }
    }

    public function testARuleGetsMoreSpecificWithRoomAndDevice(): void
    {
        $room = $this->anomalyRoom();
        $device = $this->anomalyDevice($room);

        self::assertSame(0, $this->anomalyRule(AnomalyKind::BatteryLow)->precision());
        self::assertSame(1, $this->anomalyRule(AnomalyKind::BatteryLow, $room)->precision());
        self::assertSame(2, $this->anomalyRule(AnomalyKind::BatteryLow, $room, $device)->precision());
    }

    public function testARuleCarriesItsOwnThresholdSeverityAndNote(): void
    {
        $rule = $this->anomalyRule(AnomalyKind::NightHeating);
        $rule->setThreshold(90.0);
        $rule->setSeverity(FindingSeverity::Critical);
        $rule->setNote('Das Bad heizt bewusst nachts.');

        self::assertSame(90.0, $rule->getThreshold());
        self::assertSame(FindingSeverity::Critical, $rule->getSeverity());
        self::assertSame('Das Bad heizt bewusst nachts.', $rule->getNote());
        self::assertTrue($rule->isActive());
        self::assertNull($rule->getId());
    }

    private function anomaly(): Anomaly
    {
        return new Anomaly(
            $this->anomalyProperty(),
            AnomalyKind::DeviceUnreachable,
            FindingSeverity::Critical,
            $this->anomalyMoment('-2 hours'),
            ['%minutes%' => '120'],
        );
    }
}
