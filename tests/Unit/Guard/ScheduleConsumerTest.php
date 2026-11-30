<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Jeder Zeitplan der Anwendung wird vom Arbeiter des Stapels auch verbraucht.
 *
 * Ein Zeitplan ohne Verbraucher meldet sich nicht. Er läuft einfach nicht: keine
 * Ausnahme, kein Eintrag im Protokoll, kein roter Zustand. Die Anwendung arbeitet weiter
 * und wird nur jeden Tag ein Stück unvollständiger — bis jemand bemerkt, dass Tageswerte
 * fehlen.
 *
 * So kann es gehen, wenn der Arbeiter nur `async` und `scheduler_polling` verbraucht: Der
 * Zeitplan `maintenance` hat seinen eigenen Verbraucher, und den nennt niemand. Dann fallen
 * Wetterabruf, Verdichtung, Löschlauf, Prognosetagebuch und die vollständige Prüfung auf
 * Auffälligkeiten aus. Die Prüfstrecke bliebe dabei grün, solange sie den Zeitplan prüft
 * und nicht die Startaufstellung des Stapels.
 *
 * Die Namen kommen aus dem Bestand, nicht aus einer Liste hier. Eine zweite Aufzählung
 * wäre die erste Stelle, die jemand vergisst — und dann prüfte dieser Wächter am nächsten
 * Zeitplan vorbei.
 */
final class ScheduleConsumerTest extends TestCase
{
    #[DataProvider('schedules')]
    public function testEverySchedulerHasItsConsumer(string $name): void
    {
        self::assertContains(
            'scheduler_'.$name,
            self::workerCommand(),
            \sprintf('Der Zeitplan "%s" hat im Stapel keinen Verbraucher.', $name),
        );
    }

    public function testTheGuardWouldNoticeAMissingOne(): void
    {
        // Ohne Gegenprobe wäre die Prüfung oben eine grüne Zeile ohne Aussage.
        self::assertNotContains('scheduler_gibtsnicht', self::workerCommand());
    }

    public function testTheWorkerAlsoConsumesTheAsynchronousWork(): void
    {
        // Ohne `async` bleibt jede abgeschickte Nachricht liegen — die Abfrage einer
        // Anlage, ein Steuerbefehl, ein Versand.
        self::assertContains('async', self::workerCommand());
    }

    /**
     * Die Namen aller Zeitpläne, wie sie im Bestand stehen.
     *
     * @return iterable<string, array{string}>
     */
    public static function schedules(): iterable
    {
        $found = [];

        foreach (glob(self::projectDir().'/src/Scheduler/*.php') ?: [] as $file) {
            $code = (string) file_get_contents($file);

            if (1 === preg_match("/#\[AsSchedule\('(?<name>[^']+)'\)\]/", $code, $match)) {
                $found[$match['name']] = [$match['name']];
            }
        }

        self::assertNotSame([], $found, 'Es wurde kein einziger Zeitplan gefunden.');

        return $found;
    }

    /**
     * Die Befehlszeile des Arbeiters aus der Stapelvorlage.
     *
     * @return list<string>
     */
    private static function workerCommand(): array
    {
        $compose = (string) file_get_contents(self::projectDir().'/compose.yaml');
        $worker = strstr($compose, "\n  worker:");

        self::assertIsString($worker, 'Die Stapelvorlage führt keinen Arbeiter.');

        $command = strstr($worker, "\n    command:");
        self::assertIsString($command, 'Der Arbeiter hat keine Befehlszeile.');

        preg_match_all('/^      - (?<argument>.+)$/m', $command, $matches);

        return array_map(trim(...), $matches['argument']);
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
