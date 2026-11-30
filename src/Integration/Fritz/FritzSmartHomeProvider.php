<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Enum\Capability;
use App\Enum\OperatingMode;
use App\Port\Dto\ConnectionCheck;
use App\Port\Dto\ControlAction;
use App\Port\Dto\ControlOutcome;
use App\Port\Dto\Credentials;
use App\Port\Dto\DeviceCandidate;
use App\Port\Dto\DeviceReading;
use App\Port\Dto\VacationChange;
use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\IntegrationException;
use App\Port\Exception\MissingCapabilityException;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\TimeoutException;
use App\Port\SmartHomeProviderInterface;
use App\ValueObject\TemperatureRange;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Die Anbindung an eine FRITZ!Box über ihre Hausautomations-Schnittstelle.
 *
 * Sie ist die einzige Stelle der Anwendung, die diesen Hersteller kennt. Alles darüber
 * spricht ausschließlich über `SmartHomeProviderInterface` — geprüft wird das von einem
 * Test, der den übrigen Quelltext nach Herstellerbegriffen durchsucht.
 *
 * Zugangsdaten kommen von außen und werden nicht behalten. Die Verbindung, zu der sie
 * gehören, liegt in der Datenbank; dieser Anbieter bekommt sie für die Dauer eines Aufrufs.
 */
final class FritzSmartHomeProvider implements SmartHomeProviderInterface
{
    /** Die Art von Verbindung, für die sich dieser Anbieter zuständig erklärt. */
    public const string KIND = 'fritz';

    /** Halbe Grad: Die Box rechnet Solltemperaturen in halben Schritten. */
    private const float TARGET_STEP = 2.0;

    /** Kleinster Wert, den die Box für die Solltemperatur annimmt: 8 Grad in halben Graden. */
    private const int TARGET_MINIMUM = 16;

    /** Größter Wert, den die Box für die Solltemperatur annimmt: 28 Grad in halben Graden. */
    private const int TARGET_MAXIMUM = 56;

    /**
     * Zwei Werte der Box sind keine Temperaturen, sondern Zustände.
     *
     * Halbiert ergäben sie 126,5 und 127 Grad. Als Solltemperatur gespeichert, stünde ein
     * „Aus" als Temperatur verkleidet im Bestand. Eine solche Zahl sieht aus wie eine
     * Messung und wandert durch jede Auswertung: Sollwert, Abweichung, Zeit über Soll und
     * bei Geräten ohne Ventilmeldung die Ableitung der Heizintervalle.
     *
     * 253 steht für „Aus".
     */
    private const int TARGET_OFF = 253;

    /** „Dauerhaft an"; die Anwendung führt dafür keine Betriebsart, der Wert entfällt. */
    private const int TARGET_ON = 254;

    /** Zehntelgrad: So liefert die Box gemessene Temperaturen. */
    private const float TENTH = 10.0;

    /** Mehr Urlaubszeiträume führt die Box je Thermostat nicht. */
    private const int HOLIDAY_SLOTS = 4;

    /** Was bei zwei Urlaubstemperaturen noch als dieselbe gilt. */
    private const float HOLIDAY_TOLERANCE = 0.01;

    private ?Credentials $credentials = null;

    public function __construct(
        private readonly FritzAhaClient $client,
        private readonly FritzRestClient $rest,
        private readonly FritzCapabilities $capabilities,
        private readonly ClockInterface $clock,
        /** Im Betrieb kommt der Wert aus der Umgebung; die 10 sind der Rückfall, ein Richtwert. */
        #[Autowire('%app.connection.timeout%')]
        private readonly int $timeout = 10,
    ) {
    }

    /**
     * Der Anbieter heißt AVM. FRITZ! ist die Produktlinie, nicht das Unternehmen — und
     * in der Auswahl steht, wer die Anlage baut. Der Klammerzusatz bleibt, damit niemand
     * suchen muss, wer seine FRITZ!Box anbindet.
     */
    public function name(): string
    {
        return 'AVM (FRITZ!Box)';
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function kind(): string
    {
        return self::KIND;
    }

    public function useCredentials(Credentials $credentials): void
    {
        $this->credentials = $credentials;
    }

    public function testConnection(): ConnectionCheck
    {
        $moment = $this->clock->now();

        try {
            $list = $this->client->deviceList($this->credentials(), $this->timeout);

            return new ConnectionCheck(true, 'connection.test.ok', $moment, [
                (string) ($list['fwversion'] ?? ''),
                (string) \count($list->device ?? []),
            ]);
        } catch (IntegrationException $exception) {
            // Berichtet statt geworfen: In der Oberfläche soll stehen, was nicht ging.
            // Eine pauschale Meldung „Verbindung fehlgeschlagen" ließe den Benutzer raten,
            // ob er Adresse oder Kennwort korrigieren muss.
            return new ConnectionCheck(false, self::describe($exception), $moment, [], $exception->isRetryable());
        }
    }

    /**
     * @return list<DeviceCandidate>
     */
    public function discover(): array
    {
        $devices = $this->devices();
        $parents = $this->contactParents($devices);
        $candidates = [];

        foreach ($devices as $device) {
            if (isset($parents[(string) ($device['id'] ?? '')])) {
                continue;
            }

            $mask = (int) ($device['functionbitmask'] ?? 0);
            $unitType = self::unitTypeOf($device);
            // Die Einheit eines Kontakts meldet 0.0; die Fassung trägt das Gerät.
            $firmware = $parents[self::parentIdOf($device) ?? '']['fwversion'] ?? $device['fwversion'] ?? '';

            $candidates[] = new DeviceCandidate(
                (string) ($device['identifier'] ?? ''),
                trim((string) ($device->name ?? '')),
                (string) ($device['productname'] ?? ''),
                (string) ($device['manufacturer'] ?? ''),
                $this->capabilities->capabilitiesOf($mask, $unitType),
                $this->capabilities->unsupportedOf($mask, $unitType),
                (string) $firmware ?: null,
                null,
                $this->targetRangeOf($mask),
            );
        }

        return $candidates;
    }

    /**
     * Die Geräte, deren Einheit ein Fensterkontakt ist, nach ihrer internen Nummer.
     *
     * Die Box führt einen Kontakt zweimal: das Gerät mit der Batterie und die Einheit mit dem
     * Zustand. In der Anwendung ist es ein Gerät; geführt wird es unter der Kennung der Einheit.
     *
     * @param list<\SimpleXMLElement> $devices
     *
     * @return array<string, \SimpleXMLElement>
     */
    private function contactParents(array $devices): array
    {
        $byId = [];

        foreach ($devices as $device) {
            $byId[(string) ($device['id'] ?? '')] = $device;
        }

        $parents = [];

        foreach ($devices as $device) {
            $parentId = self::parentIdOf($device);

            if (null !== $parentId && isset($byId[$parentId])
                && $this->capabilities->isWindowContact((int) ($device['functionbitmask'] ?? 0), self::unitTypeOf($device))) {
                $parents[$parentId] = $byId[$parentId];
            }
        }

        return $parents;
    }

    private static function parentIdOf(\SimpleXMLElement $device): ?string
    {
        $id = trim((string) ($device->etsiunitinfo->etsideviceid ?? ''));

        return '' === $id ? null : $id;
    }

    private static function unitTypeOf(\SimpleXMLElement $device): ?int
    {
        $type = trim((string) ($device->etsiunitinfo->unittype ?? ''));

        return '' === $type ? null : (int) $type;
    }

    /**
     * Der Regelbereich eines Heizkörperreglers.
     *
     * Die Werte stehen in der Beschreibung der Schnittstelle und nicht am einzelnen Gerät:
     * Die Anlage nennt sie nicht je Gerät, sondern legt sie für alle Regler dieser Art
     * fest. Wer sie an einer echten Anlage anders vorfindet, ändert sie hier und in
     * `TARGET_MINIMUM`, `TARGET_MAXIMUM` und `TARGET_STEP`, die dieselben Grenzen in
     * halben Graden führen.
     */
    private function targetRangeOf(int $mask): ?TemperatureRange
    {
        return \in_array(Capability::TemperatureWrite, $this->capabilities->capabilitiesOf($mask), true)
            ? new TemperatureRange(8.0, 28.0, 0.5)
            : null;
    }

    /**
     * @return list<DeviceReading>
     */
    public function readAll(): array
    {
        $moment = $this->clock->now();
        $devices = $this->devices();
        $parents = $this->contactParents($devices);
        $readings = [];

        foreach ($devices as $device) {
            // Ein Gerät, das gerade nicht da ist, liefert keine Werte — und bekommt auch
            // keine erfundenen. Es fehlt in der Antwort.
            if (isset($parents[(string) ($device['id'] ?? '')]) || '1' !== (string) ($device->present ?? '0')) {
                continue;
            }

            $parent = $parents[self::parentIdOf($device) ?? ''] ?? null;

            $readings[] = null === $parent
                ? new DeviceReading((string) ($device['identifier'] ?? ''), $moment, $this->valuesOf($device))
                : $this->contactReading($device, $parent, $moment);
        }

        return $readings;
    }

    public function execute(ControlAction $action): ControlOutcome
    {
        $credentials = $this->credentials();

        if (Capability::VacationWrite === $action->capability) {
            return $this->changeHoliday($credentials, $action);
        }

        // Befehl und Werte gehören zusammen: getrennt ermittelt, wäre ein Befehl mit den
        // Werten des anderen nur eine Zeile Unachtsamkeit entfernt.
        [$command, $parameters] = match ($action->capability) {
            Capability::TemperatureWrite => [
                'sethkrtsoll',
                ['ain' => $action->externalId, 'param' => $this->targetValue($action->value)],
            ],
            Capability::SwitchWrite => [
                true === $action->value ? 'setswitchon' : 'setswitchoff',
                ['ain' => $action->externalId],
            ],
            default => throw MissingCapabilityException::for($action->externalId, $action->capability),
        };

        $this->client->command($credentials, $this->timeout, $command, $parameters);

        return new ControlOutcome($action->externalId, $action->capability, true, $this->clock->now());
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
    private function changeHoliday(Credentials $credentials, ControlAction $action): ControlOutcome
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

    /**
     * Der Zustand von der Einheit, die Batterie vom Gerät. Ein leerer Zustand heißt unbekannt
     * und ergibt keinen Wert.
     */
    private function contactReading(\SimpleXMLElement $unit, \SimpleXMLElement $parent, \DateTimeImmutable $moment): DeviceReading
    {
        $values = [];
        $changedAt = [];
        $state = trim((string) ($unit->alert->state ?? ''));

        if (isset($parent->battery)) {
            $values[Capability::BatteryRead->value] = (int) $parent->battery;
        }

        if ('' !== $state) {
            $values[Capability::WindowRead->value] = '1' === $state;
            $changed = (int) ($unit->alert->lastalertchgtimestamp ?? 0);

            if ($changed > 0) {
                $changedAt[Capability::WindowRead->value] = $moment->setTimestamp($changed);
            }
        }

        return new DeviceReading((string) ($unit['identifier'] ?? ''), $moment, $values, $changedAt);
    }

    /**
     * @return array<string, float|int|bool|string>
     */
    private function valuesOf(\SimpleXMLElement $device): array
    {
        $values = [];

        if (isset($device->temperature->celsius)) {
            $values[Capability::TemperatureRead->value] = ((float) $device->temperature->celsius) / self::TENTH;
        }

        if (isset($device->battery)) {
            $values[Capability::BatteryRead->value] = (int) $device->battery;
        }

        $regulator = $device->hkr ?? null;

        if (null === $regulator) {
            return $values;
        }

        if (isset($regulator->tsoll)) {
            $this->addTarget($values, (int) $regulator->tsoll);
        }

        if (isset($regulator->windowopenactiv)) {
            $values[Capability::WindowRead->value] = '1' === (string) $regulator->windowopenactiv;
        }

        if (isset($regulator->adaptiveHeatingRunning)) {
            $values[Capability::PreheatRead->value] = '1' === (string) $regulator->adaptiveHeatingRunning;
        }

        return $values;
    }

    /**
     * Trägt ein, was die Box über den Sollwert sagt — als Temperatur oder als Zustand.
     *
     * „Aus" ist keine Solltemperatur. Wo die Box einen Zustand meldet, entsteht kein
     * Messwert; die Betriebsart sagt stattdessen, was gilt. Für „dauerhaft an" führt die
     * Anwendung keine Betriebsart — dann entsteht eben keine. Geraten wird nichts.
     *
     * @param array<string, float|int|bool|string> $values
     */
    private function addTarget(array &$values, int $tsoll): void
    {
        if (self::TARGET_OFF === $tsoll) {
            $values[Capability::ModeRead->value] = OperatingMode::Off->value;

            return;
        }

        // Außerhalb des Bereichs der Box ist die Zahl ein Zustand, den die Anbindung nicht
        // kennt. Halbiert sähe er aus wie eine Temperatur, etwa 126,5 Grad.
        if (self::TARGET_ON === $tsoll || $tsoll < self::TARGET_MINIMUM || $tsoll > self::TARGET_MAXIMUM) {
            return;
        }

        $values[Capability::TemperatureTarget->value] = $tsoll / self::TARGET_STEP;
    }

    /**
     * Die Box nimmt halbe Grad als ganze Zahl und weist alles außerhalb ihres Bereichs ab.
     */
    private function targetValue(float|int|bool|string|VacationChange $value): int
    {
        if (!is_numeric($value)) {
            throw new \LogicException('Eine Solltemperatur ist eine Zahl.');
        }

        $steps = (int) round(((float) $value) * self::TARGET_STEP);

        return max(self::TARGET_MINIMUM, min(self::TARGET_MAXIMUM, $steps));
    }

    /**
     * @return list<\SimpleXMLElement>
     */
    private function devices(): array
    {
        $list = $this->client->deviceList($this->credentials(), $this->timeout);

        return iterator_to_array($list->device ?? [], false);
    }

    private function credentials(): Credentials
    {
        return $this->credentials ?? throw new \LogicException('Es wurden keine Zugangsdaten gesetzt. Vor jedem Aufruf gehört useCredentials().');
    }

    /**
     * Der Übersetzungsschlüssel zur Ausnahme. Die Oberfläche zeigt vier unterscheidbare
     * Fälle, damit der Benutzer weiß, was er korrigieren muss.
     */
    private static function describe(IntegrationException $exception): string
    {
        return match (true) {
            $exception instanceof AuthenticationFailedException => 'connection.test.rejected',
            $exception instanceof TimeoutException => 'connection.test.timeout',
            $exception instanceof NotReachableException => 'connection.test.unreachable',
            default => 'connection.test.unexpected',
        };
    }
}
