<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ControlCommandGroup;
use App\Entity\Property;
use App\Entity\User;
use App\Enum\ControlGroupState;
use App\Enum\ControlOperation;
use PHPUnit\Framework\TestCase;

/**
 * Die Steueraktion und ihr Ausgang.
 *
 * „Vier von fünf" ist ein eigener Zustand. Wer einen Teilfehler als Fehlschlag ausgibt,
 * lässt vier erledigte Räume unter den Tisch fallen; wer ihn als Erfolg ausgibt,
 * verschweigt den fünften.
 */
final class ControlCommandGroupTest extends TestCase
{
    public function testANewActionIsPlannedAndCarriesItsReason(): void
    {
        $group = $this->group();

        self::assertNull($group->getId());
        self::assertSame(ControlGroupState::Planned, $group->getState());
        self::assertSame('Von Hand', $group->getReason());
        self::assertSame(ControlOperation::SetTarget, $group->getOperation());
        self::assertNull($group->getFinishedAt());
        self::assertFalse($group->getState()->isFinished());
    }

    public function testAnActionWithoutAnActorIsTheApplicationItself(): void
    {
        // Ein Zeitplan hat keinen Urheber — und das ist keine Lücke, sondern die Auskunft.
        self::assertNull($this->group()->getActor());
    }

    public function testAllGoodMeansCompleted(): void
    {
        $group = $this->group();
        $group->start();

        self::assertSame(ControlGroupState::Running, $group->getState());

        $group->finish(5, 0, $this->moment());

        self::assertSame(ControlGroupState::Completed, $group->getState());
        self::assertNotNull($group->getFinishedAt());
    }

    public function testSomeBadMeansPartiallyFailed(): void
    {
        $group = $this->group();
        $group->finish(4, 1, $this->moment());

        self::assertSame(ControlGroupState::PartiallyFailed, $group->getState());
        self::assertTrue($group->getState()->isFinished());
    }

    public function testAllBadMeansFailed(): void
    {
        $group = $this->group();
        $group->finish(0, 3, $this->moment());

        self::assertSame(ControlGroupState::Failed, $group->getState());
    }

    public function testARollbackIsItsOwnOutcome(): void
    {
        $group = $this->group();
        $group->rolledBack($this->moment());

        self::assertSame(ControlGroupState::RolledBack, $group->getState());
        self::assertNotNull($group->getFinishedAt());
    }

    public function testEveryStateNamesItsLabel(): void
    {
        $labels = array_map(static fn (ControlGroupState $state): string => $state->label(), ControlGroupState::cases());

        self::assertSame($labels, array_unique($labels));
    }

    private function group(?User $actor = null): ControlCommandGroup
    {
        return new ControlCommandGroup(
            new Property('Haus', 'Europe/Berlin', 'EUR', $this->moment()),
            ControlOperation::SetTarget,
            'Von Hand',
            $this->moment(),
            $actor,
        );
    }

    private function moment(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-03-10 08:00:00', new \DateTimeZone('Europe/Berlin'));
    }
}
