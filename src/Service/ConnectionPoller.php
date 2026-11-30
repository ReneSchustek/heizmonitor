<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Port\Dto\DeviceReading;
use App\Port\Exception\IntegrationException;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\PollResult;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Fragt eine Verbindung ab und schreibt, was dabei herauskommt.
 *
 * Eine Sperre je Verbindung. Zwei Arbeiter, die dieselbe Anlage gleichzeitig befragen,
 * erzeugen doppelte Last und zwei Schreibversuche auf denselben Punkt. Die Sperre läuft
 * von selbst ab: Ein abgestürzter Prozess darf die Verbindung nicht dauerhaft blockieren.
 *
 * Der nächste Termin wird auch nach einem Fehlschlag gesetzt. Sonst bliebe eine
 * ausgefallene Anlage dauerhaft fällig, und der Zeitplan drehte sich um sie allein.
 */
#[WithMonologChannel('polling')]
final readonly class ConnectionPoller
{
    /**
     * So lange gilt die Sperre höchstens. Sie muss länger sein als ein Durchlauf und kurz
     * genug, dass ein abgestürzter Arbeiter die nächste Abfrage nicht lange aufhält.
     */
    private const int LOCK_SECONDS = 300;

    public function __construct(
        private ProviderRegistry $providers,
        private MeasurementWriter $writer,
        private SmartHomeDeviceRepository $devices,
        private SmartHomeConnectionRepository $connections,
        private SettingService $settings,
        private LockFactory $locks,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function poll(SmartHomeConnection $connection): PollResult
    {
        $lock = $this->locks->createLock(\sprintf('poll-connection-%d', (int) $connection->getId()), self::LOCK_SECONDS);

        if (!$lock->acquire()) {
            return PollResult::skipped($connection, 'poll.locked');
        }

        try {
            return $this->run($connection);
        } finally {
            $lock->release();
        }
    }

    private function run(SmartHomeConnection $connection): PollResult
    {
        $moment = $this->clock->now();
        $devices = $this->pollable($connection);

        try {
            $readings = $this->providers->for($connection)->readAll();
        } catch (IntegrationException $exception) {
            return $this->failed($connection, $moment, $exception);
        }

        $pairs = $this->pair($devices, $readings);
        $this->noteReports($pairs);
        $written = $this->writer->write($pairs);

        $connection->succeeded($moment);
        $this->schedule($connection, $moment);

        return PollResult::done($connection, \count($devices), $written);
    }

    /**
     * @param list<SmartHomeDevice> $devices
     * @param list<DeviceReading>   $readings
     *
     * @return list<array{device: SmartHomeDevice, reading: DeviceReading}>
     */
    private function pair(array $devices, array $readings): array
    {
        $byExternalId = [];

        foreach ($readings as $reading) {
            $byExternalId[$reading->externalId] = $reading;
        }

        $pairs = [];

        foreach ($devices as $device) {
            $reading = $byExternalId[$device->getExternalId()] ?? null;

            // Ein Gerät, das die Anlage gerade nicht nennt, liefert keine Werte — und
            // bekommt auch keine.
            if (null !== $reading) {
                $pairs[] = ['device' => $device, 'reading' => $reading];
            }
        }

        return $pairs;
    }

    /**
     * Hält an jedem Gerät fest, wann es zuletzt etwas gemeldet hat.
     *
     * Getrennt vom Zusammenstellen: Eine Methode, die „paart" heißt und dabei schreibt,
     * überrascht jeden, der sie zum ersten Mal liest.
     *
     * @param list<array{device: SmartHomeDevice, reading: DeviceReading}> $pairs
     */
    private function noteReports(array $pairs): void
    {
        $devices = [];

        foreach ($pairs as $pair) {
            $pair['device']->reportedAt($pair['reading']->measuredAt);
            $devices[] = $pair['device'];
        }

        $this->devices->saveAll($devices);
    }

    private function failed(SmartHomeConnection $connection, \DateTimeImmutable $moment, IntegrationException $exception): PollResult
    {
        $connection->failed('poll.failed', max(1, $this->settings->getInt('connection.failure_limit')));
        $this->schedule($connection, $moment);

        // Ohne Zugangsdaten und ohne Sitzungskennung: Zur Fehlersuche taugt, was schiefging
        // und wo — nicht, womit sich die Anwendung angemeldet hat.
        $this->logger->warning('Die Abfrage der Verbindung {connection} ist gescheitert: {reason}', [
            'connection' => $connection->getName(),
            'reason' => $exception::class,
            'retryable' => $exception->isRetryable(),
            'failures' => $connection->getConsecutiveFailures(),
        ]);

        return PollResult::failed($connection, $exception->isRetryable() ? 'poll.retryable' : 'poll.permanent');
    }

    private function schedule(SmartHomeConnection $connection, \DateTimeImmutable $moment): void
    {
        $connection->scheduleNextPoll($moment, $connection->intervalOr($this->settings->getDuration('polling.interval')));
        $this->connections->save($connection);
    }

    /**
     * @return list<SmartHomeDevice>
     */
    private function pollable(SmartHomeConnection $connection): array
    {
        return array_values(array_filter(
            $this->devices->findFor($connection),
            static fn (SmartHomeDevice $device): bool => $device->isActive(),
        ));
    }
}
