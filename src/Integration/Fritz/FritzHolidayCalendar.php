<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Enum\Capability;
use App\Port\Dto\ControlAction;
use App\Port\Dto\ControlOutcome;
use App\Port\Dto\Credentials;
use App\Port\Dto\VacationChange;
use App\Port\Exception\MissingCapabilityException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Die Urlaubszeiträume eines Thermostats — der Teil der Anbindung, der nicht über die
 * Hausautomations-Befehle läuft, sondern über die Gerätekonfiguration.
 */
final readonly class FritzHolidayCalendar
{
    /** Mehr Urlaubszeiträume führt die Box je Thermostat nicht. */
    private const int HOLIDAY_SLOTS = 4;

    /** Was bei zwei Urlaubstemperaturen noch als dieselbe gilt. */
    private const float HOLIDAY_TOLERANCE = 0.01;

    public function __construct(
        private FritzRestClient $rest,
        private ClockInterface $clock,
        /** Im Betrieb kommt der Wert aus der Umgebung; die 10 sind der Rückfall, ein Richtwert. */
        #[Autowire('%app.connection.timeout%')]
        private int $timeout = 10,
    ) {
    }

    /**
     * Trägt einen Urlaubszeitraum ein oder aus — und lässt die Zeiträume der Box stehen.
     *
     * Die Box nimmt nur das ganze Feld. Gelesen wird deshalb vorher, geschrieben das
     * Ganze mit genau einer Änderung, nachgelesen danach.
     *
     * Eine Urlaubstemperatur je Thermostat. Steht dort schon ein fremder Zeitraum mit
     * einer anderen Temperatur, wird abgelehnt: Ihn umzustellen hieße, einen Urlaub zu
     * ändern, den hier niemand angelegt hat.
     */
    public function change(Credentials $credentials, ControlAction $action): ControlOutcome
    {
        $change = $action->value;

        if (!$change instanceof VacationChange) {
            throw new \LogicException('Ein Urlaubszeitraum braucht Beginn, Ende und Temperatur.');
        }

        $ours = FritzHolidayPeriod::between($change->from, $change->until);

        if (null === $ours) {
            return $this->outcome($action, false, 'control.problem.vacation_too_short');
        }

        [$temperature, $periods] = $this->holidaysOf($credentials, $action->externalId);
        $others = array_values(array_filter($periods, static fn (FritzHolidayPeriod $period): bool => !$period->equals($ours)));

        if ($change->withdraw) {
            if (\count($others) === \count($periods)) {
                // Schon ausgetragen, etwa beim zweiten Versuch: Nichts zu schreiben ist hier
                // der Erfolg.
                return $this->outcome($action, true);
            }

            $this->writeHolidays($credentials, $action->externalId, $others, $temperature);

            return $this->outcome($action, !$this->holds($credentials, $action->externalId, $ours));
        }

        if (\count($others) >= self::HOLIDAY_SLOTS) {
            return $this->outcome($action, false, 'control.problem.vacation_full');
        }

        if ([] !== $others && null !== $temperature && abs($temperature - $change->celsius) > self::HOLIDAY_TOLERANCE) {
            return $this->outcome($action, false, 'control.problem.vacation_temperature');
        }

        if (\count($others) === \count($periods)) {
            $this->writeHolidays($credentials, $action->externalId, [...$others, $ours], $change->celsius);
        } elseif (null === $temperature || abs($temperature - $change->celsius) > self::HOLIDAY_TOLERANCE) {
            // Der Zeitraum steht schon, nur die Temperatur nicht: Das Feld wird mit der
            // richtigen Temperatur neu geschrieben.
            $this->writeHolidays($credentials, $action->externalId, $periods, $change->celsius);
        }

        return $this->outcome($action, $this->holds($credentials, $action->externalId, $ours));
    }

    /**
     * Die Urlaubstemperatur und die Zeiträume eines Thermostats.
     *
     * @return array{0: ?float, 1: list<FritzHolidayPeriod>}
     */
    private function holidaysOf(Credentials $credentials, string $uid): array
    {
        $unit = $this->rest->unit($credentials, $this->timeout, $uid);
        $interfaces = \is_array($unit['interfaces'] ?? null) ? $unit['interfaces'] : [];
        $thermostat = $interfaces['thermostatInterface'] ?? null;

        if (!\is_array($thermostat)) {
            throw MissingCapabilityException::for($uid, Capability::VacationWrite);
        }

        $holidays = \is_array($thermostat['holidayPeriods'] ?? null) ? $thermostat['holidayPeriods'] : [];
        $celsius = \is_array($holidays['temperature'] ?? null) ? ($holidays['temperature']['celsius'] ?? null) : null;
        $periods = [];

        foreach (\is_array($holidays['periods'] ?? null) ? $holidays['periods'] : [] as $entry) {
            $period = \is_array($entry) ? FritzHolidayPeriod::fromBox($entry) : null;

            if (null !== $period) {
                $periods[] = $period;
            }
        }

        return [is_numeric($celsius) ? (float) $celsius : null, $periods];
    }

    /**
     * @param list<FritzHolidayPeriod> $periods
     */
    private function writeHolidays(Credentials $credentials, string $uid, array $periods, ?float $celsius): void
    {
        $holidays = ['periods' => array_map(static fn (FritzHolidayPeriod $period): array => $period->toBox(), $periods)];

        // Ohne Zeitraum keine Temperatur: Die Box verlangt sie nur, wo sie gilt.
        if ([] !== $periods && null !== $celsius) {
            $holidays['temperature'] = ['mode' => 'temperature', 'celsius' => $celsius];
        }

        $this->rest->updateUnit($credentials, $this->timeout, $uid, [
            'interfaces' => ['thermostatInterface' => ['holidayPeriods' => $holidays]],
        ]);
    }

    private function holds(Credentials $credentials, string $uid, FritzHolidayPeriod $ours): bool
    {
        foreach ($this->holidaysOf($credentials, $uid)[1] as $period) {
            if ($period->equals($ours)) {
                return true;
            }
        }

        return false;
    }

    private function outcome(ControlAction $action, bool $successful, ?string $message = null): ControlOutcome
    {
        return new ControlOutcome(
            $action->externalId,
            $action->capability,
            $successful,
            $this->clock->now(),
            $successful ? null : ($message ?? 'control.problem.not_applied'),
        );
    }
}
