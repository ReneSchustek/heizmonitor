<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Operations;

use App\Enum\FindingSeverity;
use App\Service\Operations\OperationCheck;
use App\Service\Operations\OperationsOverview;
use App\ValueObject\OperationReading;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Zusammenstellung der Betriebsübersicht.
 *
 * Der schlechteste Wert entscheidet. Acht grüne Zeilen und eine rote ergeben keine grüne
 * Anwendung — eine Übersicht, die mittelt, verschweigt genau den Fall, für den es sie gibt.
 *
 * Die Reihenfolge steht an den Prüfungen. Eine Liste in der Übersicht wäre die erste
 * Stelle, die jemand vergisst, wenn eine zehnte Prüfung dazukommt.
 */
#[CoversClass(OperationsOverview::class)]
#[CoversClass(OperationReading::class)]
final class OperationsOverviewTest extends TestCase
{
    public function testTheChecksComeInTheirOwnOrder(): void
    {
        $overview = new OperationsOverview([
            $this->check('later', FindingSeverity::Normal, 90),
            $this->check('earlier', FindingSeverity::Normal, 10),
        ]);

        self::assertSame(['earlier', 'later'], array_column(array_map(
            static fn (OperationReading $reading): array => $reading->toArray(),
            $overview->readings(),
        ), 'key'));
    }

    public function testTheWorstDecides(): void
    {
        $overview = new OperationsOverview([
            $this->check('a', FindingSeverity::Normal, 10),
            $this->check('b', FindingSeverity::Critical, 20),
            $this->check('c', FindingSeverity::Notice, 30),
        ]);

        self::assertSame(FindingSeverity::Critical, $overview->worst());
    }

    public function testWithoutAFindingEverythingIsNormal(): void
    {
        $overview = new OperationsOverview([
            $this->check('a', FindingSeverity::Normal, 10),
            // „Keine Auskunft" ist kein Befund: Eine frische Installation hat noch keine
            // Anlage, und das ist kein Störfall.
            $this->check('b', FindingSeverity::Info, 20),
        ]);

        self::assertSame(FindingSeverity::Normal, $overview->worst());
    }

    public function testOnlyTheTwoUpperGradesAskForAttention(): void
    {
        self::assertFalse($this->reading(FindingSeverity::Normal)->needsAttention());
        self::assertFalse($this->reading(FindingSeverity::Info)->needsAttention());
        self::assertFalse($this->reading(FindingSeverity::Notice)->needsAttention());
        self::assertTrue($this->reading(FindingSeverity::Remarkable)->needsAttention());
        self::assertTrue($this->reading(FindingSeverity::Critical)->needsAttention());
    }

    public function testTheOverallGradeNamesWhatCausesIt(): void
    {
        $overview = new OperationsOverview([]);
        $readings = [
            new OperationReading('queue', FindingSeverity::Normal, '0'),
            new OperationReading('backup', FindingSeverity::Remarkable, '—', [], 'operations.backup.none'),
            new OperationReading('disk', FindingSeverity::Notice, '1 GB'),
        ];

        // Nur die Bereiche, die den Gesamtzustand bestimmen.
        self::assertSame(['backup'], array_map(static fn (OperationReading $r): string => $r->key, $overview->causes($readings)));
        self::assertSame([], $overview->causes([$readings[0]]));
    }

    public function testTheReadingNamesItsOwnTexts(): void
    {
        $reading = new OperationReading('queue', FindingSeverity::Normal, '3', ['operations.queue.failed' => '0'], 'operations.queue.has_failed');

        self::assertSame('operations.queue.title', $reading->label());
        self::assertSame(
            [
                'key' => 'queue',
                'severity' => 'normal',
                'value' => '3',
                'details' => ['operations.queue.failed' => '0'],
                'note' => 'operations.queue.has_failed',
            ],
            $reading->toArray(),
        );
    }

    private function reading(FindingSeverity $severity): OperationReading
    {
        return new OperationReading('a', $severity, '1');
    }

    /**
     * Eine Prüfung, die nichts abfragt — hier geht es um die Zusammenstellung, nicht um das
     * Ergebnis einer einzelnen.
     */
    private function check(string $key, FindingSeverity $severity, int $position): OperationCheck
    {
        return new readonly class($key, $severity, $position) implements OperationCheck {
            public function __construct(
                private string $key,
                private FindingSeverity $severity,
                private int $position,
            ) {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function position(): int
            {
                return $this->position;
            }

            public function inspect(): OperationReading
            {
                return new OperationReading($this->key, $this->severity, '1');
            }
        };
    }
}
