<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\HeatingInterval;
use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\Capability;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Laufende Heizung bei offenem Fenster — oder bei fallender Temperatur.
 *
 * Von einem Fenster ist nur dann die Rede, wenn ein Kontakt es meldet. Ohne
 * Fensterkontakt weiß die Anwendung nichts über Fenster; was sie dann sieht, ist ein
 * Temperaturabfall bei laufender Heizung, und so heißt dann auch der Befund. Eine
 * Diagnose ohne Beleg stellt die Regel nicht.
 *
 * Beide Fassungen haben dieselbe Schwelle in Minuten. Sie beschreiben denselben
 * Vorgang aus zwei Blickwinkeln; zwei Schwellen dafür wären zwei Schrauben für eine Frage.
 *
 * Ohne Temperaturabfall bleibt es still. Eine laufende Heizung allein ist keine
 * Auffälligkeit — dafür gibt es die Regel über dauerhaft aktive Heizungen.
 */
final readonly class WindowOpenWhileHeatingDetector implements AnomalyDetector
{
    /** Die Fassung ohne Fensterkontakt: gemessen ist ein Temperaturabfall, kein Fenster. */
    public const string FALLING = 'falling';

    /**
     * Um so viel Kelvin muss die Temperatur gefallen sein, damit es ein Abfall ist.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const float DROP = 0.5;

    public function kind(): AnomalyKind
    {
        return AnomalyKind::WindowOpenWhileHeating;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->devices as $device) {
            $observation = $this->check($input, $device);

            if ($observation instanceof AnomalyObservation) {
                $found[] = $observation;
            }
        }

        return $found;
    }

    private function check(AnomalyInput $input, SmartHomeDevice $device): ?AnomalyObservation
    {
        if (!$device->isActive() || !$input->policy->allows($this->kind(), $device->getRoom(), $device)) {
            return null;
        }

        $running = $this->runningInterval($input, $device);

        if (!$running instanceof HeatingInterval) {
            return null;
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $device->getRoom(), $device);
        $minutes = ($input->moment->getTimestamp() - $running->getStartedAt()->getTimestamp()) / 60;

        if ($minutes < $threshold) {
            return null;
        }

        $values = [
            '%device%' => $device->getName(),
            '%minutes%' => (string) (int) round($minutes),
            '%threshold%' => (string) (int) round($threshold),
        ];

        return $this->reportsAnOpenWindow($input, $device)
            ? new AnomalyObservation($this->kind(), $running->getStartedAt(), $values, $device->getRoom(), $device)
            : $this->falling($running, $values, $device);
    }

    /**
     * Ob für dieses Gerät ein offenes Fenster gemeldet ist — gemeldet, nicht geschlossen.
     *
     * Hängt im Raum ein Fensterkontakt, zählt er: Er sieht das Fenster selbst. Der Regler
     * meldet nur, dass er heruntergeregelt hat, und das kann auch ein Temperatursturz sein.
     */
    private function reportsAnOpenWindow(AnomalyInput $input, SmartHomeDevice $device): bool
    {
        $contacts = $this->contactsBeside($input, $device);
        $reporters = [] === $contacts ? [$device] : $contacts;

        foreach ($reporters as $reporter) {
            if ($reporter->can(Capability::WindowRead) && $input->knowsWindow($reporter) && $input->isWindowOpen($reporter)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Die Fensterkontakte im Raum des Geräts: Geräte, die ein Fenster melden und keine
     * Temperatur regeln.
     *
     * @return list<SmartHomeDevice>
     */
    private function contactsBeside(AnomalyInput $input, SmartHomeDevice $device): array
    {
        $room = $device->getRoom();

        if (null === $room) {
            return [];
        }

        return array_values(array_filter(
            $input->devices,
            static fn (SmartHomeDevice $other): bool => $other !== $device
                && $other->isActive()
                && $other->getRoom() === $room
                && $other->can(Capability::WindowRead)
                && !$other->can(Capability::TemperatureTarget),
        ));
    }

    /**
     * Die Fassung ohne Fensterkontakt: Sie nennt den gemessenen Abfall und kein Fenster.
     *
     * @param array<string, string> $values
     */
    private function falling(HeatingInterval $running, array $values, SmartHomeDevice $device): ?AnomalyObservation
    {
        $from = $running->getTemperatureStart();
        $to = $running->getTemperatureEnd();

        if (null === $from || null === $to || $from - $to < self::DROP) {
            return null;
        }

        $values['%from%'] = number_format($from, 1, ',', '.');
        $values['%to%'] = number_format($to, 1, ',', '.');
        $values['%drop%'] = number_format($from - $to, 1, ',', '.');

        return new AnomalyObservation(
            $this->kind(),
            $running->getStartedAt(),
            $values,
            $device->getRoom(),
            $device,
            variant: self::FALLING,
        );
    }

    private function runningInterval(AnomalyInput $input, SmartHomeDevice $device): ?HeatingInterval
    {
        foreach ($input->intervalsOf((int) $device->getRoom()?->getId()) as $interval) {
            if ($interval->isRunning() && $interval->getDevice()->getId() === $device->getId()) {
                return $interval;
            }
        }

        return null;
    }
}
