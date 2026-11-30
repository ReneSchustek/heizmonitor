<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scheduler;

use App\Message\AggregateYesterday;
use App\Message\DeliverWebhooks;
use App\Message\DispatchNotifications;
use App\Message\FetchWeather;
use App\Message\PlanNotifications;
use App\Message\PollDueConnections;
use App\Message\PruneExpiredMeasurements;
use App\Message\RecordForecasts;
use App\Message\RunAutomations;
use App\Message\RunOverrides;
use App\Message\RunSchedules;
use App\Message\ScanAnomalies;
use App\Scheduler\MaintenanceSchedule;
use App\Scheduler\PollingSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

/**
 * Die Takte der Anwendung.
 *
 * Ein vergessener Takt fällt niemandem auf. Er meldet sich nicht; es passiert einfach
 * nichts mehr — und das merkt man erst, wenn Tage in der Auswertung fehlen. Geprüft wird
 * deshalb, dass jeder Auftrag im Zeitplan steht.
 *
 * Die Reihenfolge der nächtlichen Läufe ist keine Höflichkeit. Der Löschlauf weigert
 * sich ohne Verdichtung; liefe er zuerst, verweigerte er jede Nacht die Arbeit. Dass die
 * Verdichtung früher steht, sichert der Vergleich der beiden Uhrzeiten nicht ab — beide
 * sind Konstanten, und der Typprüfer rechnet sie aus. Gesichert wird die Reihenfolge im
 * Zeitplan selbst.
 */
#[CoversClass(PollingSchedule::class)]
#[CoversClass(MaintenanceSchedule::class)]
final class SchedulesTest extends TestCase
{
    public function testEveryMinuteTaskIsInTheSchedule(): void
    {
        $messages = $this->messagesOf(new PollingSchedule());

        self::assertCount(8, $messages);
        self::assertSame(
            [
                PollDueConnections::class,
                RunSchedules::class,
                RunOverrides::class,
                RunAutomations::class,
                ScanAnomalies::class,
                PlanNotifications::class,
                DispatchNotifications::class,
                DeliverWebhooks::class,
            ],
            $this->classesOf($messages),
        );
    }

    public function testTheNightlyRunsAggregateBeforeTheyPrune(): void
    {
        $messages = $this->messagesOf(new MaintenanceSchedule());

        // Die Reihenfolge trägt die Zusage: Erst wird verdichtet, dann gelöscht. Das
        // Prognosetagebuch steht zuletzt und hängt an keinem der beiden; der Wetterabruf
        // steht ganz vorn, weil die Hochrechnung seine Heizgradtage liest.
        self::assertSame(
            [
                FetchWeather::class,
                AggregateYesterday::class,
                PruneExpiredMeasurements::class,
                RecordForecasts::class,
                ScanAnomalies::class,
            ],
            $this->classesOf($messages),
        );
    }

    /**
     * Die Nachrichtenarten hinter den Takten.
     *
     * @param list<RecurringMessage> $messages
     *
     * @return list<string>
     */
    private function classesOf(array $messages): array
    {
        $classes = [];

        foreach ($messages as $message) {
            foreach ($message->getProvider()->getMessages(new MessageContext(
                'test',
                $message->getId(),
                $message->getTrigger(),
                new \DateTimeImmutable('2026-03-02 00:00:00'),
            )) as $payload) {
                $classes[] = $payload::class;
            }
        }

        return $classes;
    }

    /**
     * @return list<RecurringMessage>
     */
    private function messagesOf(PollingSchedule|MaintenanceSchedule $provider): array
    {
        return array_values($provider->getSchedule()->getRecurringMessages());
    }
}
