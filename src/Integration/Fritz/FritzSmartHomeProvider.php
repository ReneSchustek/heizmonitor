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

    private ?Credentials $credentials = null;

    public function __construct(
        private readonly FritzAhaClient $client,
        private readonly FritzHolidayCalendar $holidays,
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
     * Die Anlage nennt ihn nicht je Gerät; die Beschreibung der Schnittstelle legt ihn für
     * alle Regler fest. Gerechnet wird aus denselben Grenzen, die auch beim Senden gelten.
     */
    private function targetRangeOf(int $mask): ?TemperatureRange
    {
        return \in_array(Capability::TemperatureWrite, $this->capabilities->capabilitiesOf($mask), true)
            ? new TemperatureRange(self::TARGET_MINIMUM / self::TARGET_STEP, self::TARGET_MAXIMUM / self::TARGET_STEP, 1 / self::TARGET_STEP)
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
            return $this->holidays->change($credentials, $action);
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
