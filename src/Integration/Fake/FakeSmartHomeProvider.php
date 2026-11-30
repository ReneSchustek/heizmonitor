<?php

declare(strict_types=1);

namespace App\Integration\Fake;

use App\Enum\Capability;
use App\Port\Dto\ConnectionCheck;
use App\Port\Dto\ControlAction;
use App\Port\Dto\ControlOutcome;
use App\Port\Dto\Credentials;
use App\Port\Dto\DeviceCandidate;
use App\Port\Dto\DeviceReading;
use App\Port\Dto\VacationChange;
use App\Port\Exception\IntegrationException;
use App\Port\Exception\MissingCapabilityException;
use App\Port\SmartHomeProviderInterface;
use App\Service\Demo\DemoLandscape;
use App\ValueObject\TemperatureRange;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Eine Gerätelandschaft aus Software.
 *
 * Keine Testbeigabe, sondern die Voraussetzung für alles Weitere. Ohne sie ließe sich
 * keiner der folgenden Schritte entwickeln oder prüfen, ohne eine Box im Netz zu haben —
 * und niemand hätte eine, dessen Beitrag geprüft werden soll.
 *
 * Verläufe statt Zufallszahlen. Eine Temperatur folgt einem Tagesgang, und das Ventil
 * öffnet, bevor die Temperatur steigt. Zufallszahlen ohne Zusammenhang sähen auf einem
 * Diagramm aus wie Rauschen; an ihnen ließe sich weder eine Ableitung von Heizintervallen
 * noch eine Auswertung erproben.
 *
 * Sie kennt den Demo-Bestand, weil er ihre Gegenseite ist. Beide beschreiben dieselbe
 * Wohnung; eine zweite Geräteliste hier liefe nach der ersten Änderung auseinander, und
 * `app:poll` meldete dann etwa „0 Werte von 6 Geräten", weil keine Kennung zur anderen
 * passt. Die Zuordnung geht über die Adresse der Anlage, wie bei einer echten Anbindung.
 *
 * Angemeldet ist sie überall, auch im Betrieb: Der Demo-Bestand hängt an ihr, und ohne sie
 * fände die Anwendung für seine Verbindungen keinen Anbieter. Zur Auswahl steht sie
 * trotzdem nirgends — sie sagt selbst, dass sie erfindet. Siehe `config/services.yaml`.
 *
 * Mengen, Beträge und Zeiten hier sind Beispielwerte.
 */
final class FakeSmartHomeProvider implements SmartHomeProviderInterface
{
    /** Die Art von Verbindung, für die sich diese Attrappe zuständig erklärt. */
    public const string KIND = 'fake';

    /** Hersteller und Fassung der erfundenen Geräte — überall dieselben. */
    private const string MANUFACTURER = 'Attrappe';
    private const string FIRMWARE = '1.0';

    /**
     * Der Regelbereich der erfundenen Regler — derselbe, den die echte Anbindung für
     * Heizkörperregler meldet (`FritzSmartHomeProvider::targetRangeOf()`). Eine Attrappe mit
     * anderem Bereich prüfte weniger, als sie vorgibt.
     */
    private const float TARGET_MINIMUM = 8.0;
    /** Obergrenze des Regelbereichs in Grad. */
    private const float TARGET_MAXIMUM = 28.0;
    /** Schrittweite des Regelbereichs in Grad. */
    private const float TARGET_STEP = 0.5;

    /** Ein Tag hat 24 Stunden; daraus wird der Vollkreis des Tagesgangs. */
    private const float HOURS_PER_DAY = 24.0;

    /**
     * Um so viele Stunden läuft das Ventil der Temperatur voraus. Das ist der
     * Zusammenhang, den eine Ableitung von Heizintervallen finden soll.
     */
    private const float VALVE_LEAD_HOURS = 3.0;

    /** @var list<array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}> */
    private array $landscape;

    /** @var array<string, float> gesetzte Solltemperaturen, je Gerät */
    private array $targets = [];

    private ?IntegrationException $failure = null;

    /**
     * Ob die Attrappe Befehle annimmt, ohne sie auszuführen — der unangenehmste Fall einer
     * echten Anlage. Ohne diesen Schalter ließe er sich nur an einer Box prüfen, die sich
     * so verhält, und die stellt niemand absichtlich hin.
     */
    private bool $swallowWrites = false;

    /** @var array<string, list<string>> eingetragene Urlaubszeiträume je Gerät, als „Beginn/Ende" */
    private array $vacations = [];

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly DemoLandscape $demo,
    ) {
        $this->landscape = self::defaultLandscape();
    }

    public function name(): string
    {
        return 'Attrappe';
    }

    public function timeout(): int
    {
        // Sekunden; die Attrappe wartet auf nichts, der Wert erfüllt nur die Schnittstelle.
        return 5;
    }

    /**
     * Die Attrappe braucht keine Zugangsdaten und nimmt sie trotzdem entgegen: Sie soll
     * sich verhalten wie eine echte Anbindung, sonst prüft ein Test mit ihr weniger als
     * er vorgibt.
     *
     * Die Adresse entscheidet, welche Geräte sie meldet. Genau so verhält sich eine
     * echte Anlage: An zwei Adressen hängen zwei Gerätelandschaften. Die Anlagen des
     * Demo-Bestands melden dessen Geräte — sonst kennte die Attrappe `fake-1` und der
     * Bestand `demo-bedroom`, und beide sähen einander nie.
     *
     * Eine fremde Adresse lässt die eingestellte Landschaft stehen. Wer sie eigens
     * gesetzt hat, behält sie.
     */
    public function useCredentials(Credentials $credentials): void
    {
        $demo = $this->demo->forAddress($credentials->address);

        if (null !== $demo) {
            $this->landscape = $demo;
        }
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function kind(): string
    {
        return self::KIND;
    }

    /**
     * Stellt die Gerätelandschaft ein. Gedacht für Tests und für den Demo-Modus, in dem
     * eine größere Wohnung überzeugender ist als drei Geräte.
     *
     * @param list<array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}> $landscape
     */
    public function useLandscape(array $landscape): void
    {
        $this->landscape = $landscape;
    }

    /**
     * Lässt den nächsten Aufruf scheitern. Ohne diesen Weg ließe sich das Verhalten bei
     * einer nicht erreichbaren Box nur an einer nicht erreichbaren Box prüfen.
     */
    public function failWith(?IntegrationException $failure): void
    {
        $this->failure = $failure;
    }

    /**
     * Lässt die Attrappe Steuerbefehle bestätigen, ohne etwas zu ändern.
     */
    public function acceptWithoutApplying(bool $swallow = true): void
    {
        $this->swallowWrites = $swallow;
    }

    public function testConnection(): ConnectionCheck
    {
        if (null !== $this->failure) {
            return new ConnectionCheck(
                false,
                $this->failure->getMessage(),
                $this->clock->now(),
                [],
                $this->failure->isRetryable(),
            );
        }

        return new ConnectionCheck(
            true,
            $this->translator->trans('connection.test.fake_ok'),
            $this->clock->now(),
            [$this->translator->trans('connection.test.fake_devices', ['%count%' => \count($this->landscape)])],
        );
    }

    /**
     * @return list<DeviceCandidate>
     */
    public function discover(): array
    {
        $this->failIfAsked();

        $candidates = [];

        foreach ($this->landscape as $device) {
            $candidates[] = new DeviceCandidate(
                $device['id'],
                $device['name'],
                $device['model'],
                self::MANUFACTURER,
                $device['capabilities'],
                $device['unknown'],
                self::FIRMWARE,
                null,
                \in_array(Capability::TemperatureWrite, $device['capabilities'], true)
                    ? self::targetRange()
                    : null,
            );
        }

        return $candidates;
    }

    /**
     * Der Regelbereich, den die Attrappe meldet.
     *
     * Öffentlich, weil der Demo-Bestand seine Geräte nicht über die Erkennung anlegt. Er
     * müsste den Bereich sonst ein zweites Mal nennen — und zwei Angaben für dieselben
     * Geräte laufen nach der ersten Änderung auseinander.
     */
    public static function targetRange(): TemperatureRange
    {
        return new TemperatureRange(self::TARGET_MINIMUM, self::TARGET_MAXIMUM, self::TARGET_STEP);
    }

    /**
     * @return list<DeviceReading>
     */
    public function readAll(): array
    {
        $this->failIfAsked();

        $moment = $this->clock->now();
        $readings = [];

        foreach ($this->landscape as $device) {
            $readings[] = new DeviceReading($device['id'], $moment, $this->valuesOf($device, $moment));
        }

        return $readings;
    }

    public function execute(ControlAction $action): ControlOutcome
    {
        $this->failIfAsked();

        $device = $this->find($action->externalId);

        if (null === $device || !\in_array($action->capability, $device['capabilities'], true)) {
            throw MissingCapabilityException::for($action->externalId, $action->capability);
        }

        if (Capability::TemperatureWrite === $action->capability && is_numeric($action->value) && !$this->swallowWrites) {
            $this->targets[$action->externalId] = (float) $action->value;
        }

        if ($action->value instanceof VacationChange && !$this->swallowWrites) {
            $this->changeVacation($action->externalId, $action->value);
        }

        return new ControlOutcome($action->externalId, $action->capability, true, $this->clock->now());
    }

    /**
     * Die eingetragenen Urlaubszeiträume eines Geräts, als „Beginn/Ende" in Ortszeit.
     *
     * @return list<string>
     */
    public function vacationsOf(string $externalId): array
    {
        return $this->vacations[$externalId] ?? [];
    }

    private function changeVacation(string $externalId, VacationChange $change): void
    {
        $period = \sprintf('%s/%s', $change->from->format(\DATE_ATOM), $change->until->format(\DATE_ATOM));
        $known = array_values(array_filter($this->vacationsOf($externalId), static fn (string $entry): bool => $entry !== $period));

        $this->vacations[$externalId] = $change->withdraw ? $known : [...$known, $period];
    }

    /**
     * @param array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>} $device
     *
     * @return array<string, float|int|bool|string>
     */
    private function valuesOf(array $device, \DateTimeImmutable $moment): array
    {
        $values = [];
        $hour = (float) $moment->format('G') + (float) $moment->format('i') / 60.0;

        foreach ($device['capabilities'] as $capability) {
            // Nur Temperatur, Sollwert und Ventil verändern sich; die übrigen Werte sind fest,
            // denn die Attrappe entlädt sich nicht und öffnet kein Fenster.
            $value = match ($capability) {
                Capability::TemperatureRead => $this->temperature($device['base'], $hour),
                Capability::TemperatureTarget => $this->targets[$device['id']] ?? $device['base'],
                Capability::ValveRead => $this->valve($hour),
                Capability::BatteryRead => 80,
                Capability::WindowRead => false,
                Capability::ModeRead => 'auto',
                Capability::PowerRead => 0.0,
                Capability::EnergyRead => 0.0,
                default => null,
            };

            // Was das Gerät nicht meldet, fehlt — statt als Null dazustehen.
            if (null !== $value) {
                $values[$capability->value] = $value;
            }
        }

        return $values;
    }

    /**
     * Der Tagesgang: am kältesten um fünf Uhr, am wärmsten um siebzehn Uhr, mit einem
     * Ausschlag von 1,5 Grad um die Basis. Die Verschiebung um elf Stunden legt das Minimum
     * der Sinuskurve auf fünf Uhr.
     */
    private function temperature(float $base, float $hour): float
    {
        return round($base + 1.5 * sin(2 * \M_PI * ($hour - 11.0) / self::HOURS_PER_DAY), 1);
    }

    /**
     * Die Ventilstellung läuft der Temperatur voraus — erst öffnet das Ventil, dann steigt
     * die Temperatur. Andersherum ergäbe eine Heizung, die auf ihre eigene Wirkung wartet.
     *
     * Der Ausschlag von höchstens 1,5 Grad wird mit dem Faktor 30 gestreckt und liegt damit
     * mit höchstens 45 Prozentpunkten um die Mitte bei 50, also innerhalb von 0 bis 100.
     */
    private function valve(float $hour): int
    {
        $lead = $this->temperature(50.0, $hour + self::VALVE_LEAD_HOURS) - 50.0;

        return (int) round(max(0.0, min(100.0, 50.0 + $lead * 30.0)));
    }

    /**
     * @return array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}|null
     */
    private function find(string $externalId): ?array
    {
        foreach ($this->landscape as $device) {
            if ($device['id'] === $externalId) {
                return $device;
            }
        }

        return null;
    }

    private function failIfAsked(): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
    }

    /**
     * @return list<array{id: string, name: string, model: string, base: float, capabilities: list<Capability>, unknown: list<string>}>
     */
    private static function defaultLandscape(): array
    {
        $thermostat = [
            Capability::TemperatureRead,
            Capability::TemperatureTarget,
            Capability::TemperatureWrite,
            Capability::ValveRead,
            Capability::BatteryRead,
            Capability::WindowRead,
            Capability::ModeRead,
            Capability::ModeWrite,
        ];

        return [
            ['id' => 'fake-1', 'name' => 'Wohnzimmer', 'model' => 'Attrappe Thermostat', 'base' => 21.0, 'capabilities' => $thermostat, 'unknown' => []],
            ['id' => 'fake-2', 'name' => 'Schlafzimmer', 'model' => 'Attrappe Thermostat', 'base' => 18.0, 'capabilities' => $thermostat, 'unknown' => []],
            // Ein Gerät, das etwas meldet, das die Anwendung nicht kennt. Es wird trotzdem
            // übernommen — ein neues Modell darf keinen Programmierschritt erzwingen.
            ['id' => 'fake-3', 'name' => 'Bad', 'model' => 'Attrappe Thermostat mit Zusatz', 'base' => 22.0, 'capabilities' => $thermostat, 'unknown' => ['humidity.read']],
            ['id' => 'fake-4', 'name' => 'Steckdose Flur', 'model' => 'Attrappe Schaltsteckdose', 'base' => 0.0, 'capabilities' => [Capability::PowerRead, Capability::EnergyRead, Capability::SwitchWrite], 'unknown' => []],
        ];
    }
}
