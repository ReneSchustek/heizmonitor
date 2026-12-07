<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Arten von Auffälligkeiten, die die Anwendung erkennt.
 *
 * Jede beschreibt eine Beobachtung, keine Ursache. „Bad seit vier Stunden durchgehend
 * beheizt" ist eine Beobachtung. „Fenster steht offen" wäre eine Diagnose, es sei denn, ein
 * Fensterkontakt meldet es tatsächlich.
 *
 * Die Vorgabeschwellen sind zurückhaltend. Ein Regelwerk, das täglich zwanzig Hinweise
 * erzeugt, wird nach einer Woche übersehen, und dann fällt auch der eine wichtige Hinweis
 * durch.
 */
enum AnomalyKind: string
{
    case TemperatureOutOfRange = 'temperature_out_of_range';
    case HeatingContinuouslyActive = 'heating_continuously_active';
    case UnusuallyLongIntervals = 'unusually_long_intervals';
    case DeviceUnreachable = 'device_unreachable';
    case BatteryLow = 'battery_low';
    case MissingMeasurements = 'missing_measurements';
    case ConsumptionJump = 'consumption_jump';
    case EstimatedReading = 'estimated_reading';
    case DeviceChangeInPeriod = 'device_change_in_period';
    case UnknownMeterDevice = 'unknown_meter_device';
    case NightHeating = 'night_heating';
    case WindowOpenWhileHeating = 'window_open_while_heating';
    case ActivityVersusConsumption = 'activity_versus_consumption';

    /** Die Erfassung steht: seit mehreren Takten kein Messwert. */
    case CollectionStalled = 'collection_stalled';

    /** Die Verdichtung kommt nicht nach. */
    case AggregationOverdue = 'aggregation_overdue';

    /** Die Warteschlange wächst — niemand arbeitet sie ab. */
    case QueueGrowing = 'queue_growing';

    public function label(): string
    {
        return 'anomaly.kind.'.$this->value;
    }

    /**
     * Der Übersetzungsschlüssel des Beobachtungstexts.
     */
    public function observation(): string
    {
        return 'anomaly.observation.'.$this->value;
    }

    /**
     * Der Übersetzungsschlüssel der möglichen Erklärungen.
     *
     * Möglichkeiten, keine Feststellung. Wer eine Ursache nennt, die er nicht gemessen
     * hat, nimmt dem Leser die Suche ab — an der falschen Stelle.
     */
    public function explanations(): string
    {
        return 'anomaly.explanation.'.$this->value;
    }

    /**
     * Der Schlüssel der Einstellung, die die Schwelle dieser Art trägt.
     *
     * Die Selbstprüfungen haben keine: Ihre Grenzen stehen bei den Betriebsprüfungen.
     */
    public function thresholdSetting(): ?string
    {
        return $this->watchesTheApplication() ? null : 'anomaly.'.$this->value;
    }

    /**
     * Die Einheit der Schwelle, als Text mit Platzhalter für den Wert.
     */
    public function thresholdUnit(): string
    {
        return 'anomaly.unit.'.match ($this) {
            self::TemperatureOutOfRange => 'kelvin',
            self::HeatingContinuouslyActive, self::DeviceUnreachable, self::MissingMeasurements,
            self::NightHeating, self::WindowOpenWhileHeating => 'minutes',
            self::UnusuallyLongIntervals, self::BatteryLow, self::ConsumptionJump => 'percent',
            self::ActivityVersusConsumption => 'points',
            self::EstimatedReading, self::DeviceChangeInPeriod, self::UnknownMeterDevice,
            self::CollectionStalled, self::AggregationOverdue, self::QueueGrowing => 'count',
        };
    }

    /**
     * Der Schweregrad, mit dem eine neue Auffälligkeit dieser Art entsteht.
     *
     * Zurückhaltend. Was sich von selbst erledigt — eine leere Batterie, ein Schätzwert —
     * ist ein Hinweis. Kritisch ist, was ohne Eingriff nicht besser wird.
     */
    public function defaultSeverity(): FindingSeverity
    {
        return match ($this) {
            self::DeviceUnreachable, self::MissingMeasurements, self::CollectionStalled => FindingSeverity::Critical,
            self::HeatingContinuouslyActive, self::ConsumptionJump, self::WindowOpenWhileHeating,
            self::ActivityVersusConsumption, self::UnknownMeterDevice,
            self::AggregationOverdue, self::QueueGrowing => FindingSeverity::Remarkable,
            self::TemperatureOutOfRange, self::UnusuallyLongIntervals, self::BatteryLow,
            self::NightHeating => FindingSeverity::Notice,
            self::EstimatedReading, self::DeviceChangeInPeriod => FindingSeverity::Info,
        };
    }

    /**
     * Woran diese Art hängt — daran hängt auch, was in der Übersicht daneben steht.
     */
    public function scope(): AnomalyScope
    {
        return match ($this) {
            self::DeviceUnreachable, self::BatteryLow, self::WindowOpenWhileHeating => AnomalyScope::Device,
            self::TemperatureOutOfRange, self::HeatingContinuouslyActive, self::UnusuallyLongIntervals,
            self::MissingMeasurements, self::NightHeating, self::ConsumptionJump,
            self::EstimatedReading, self::DeviceChangeInPeriod, self::ActivityVersusConsumption => AnomalyScope::Room,
            self::UnknownMeterDevice, self::CollectionStalled,
            self::AggregationOverdue, self::QueueGrowing => AnomalyScope::Property,
        };
    }

    /**
     * Ob diese Art die Anwendung selbst beobachtet statt das Haus.
     *
     * Der Unterschied ist nicht kosmetisch. Eine Regel über einen Raum bekommt ihre
     * Eingaben als Wertobjekt und ist ohne Datenbank prüfbar; eine Selbstprüfung fragt den
     * Betrieb ab. Sie wird deshalb dort geprüft, wo ihre Betriebsprüfung geprüft wird.
     */
    public function watchesTheApplication(): bool
    {
        return \in_array($this, [self::CollectionStalled, self::AggregationOverdue, self::QueueGrowing], true);
    }

    /**
     * Ob diese Art beim häufigen Lauf (alle fünf Minuten) geprüft wird.
     *
     * Ein nicht erreichbares Gerät merkt man in Minuten, eine Verbrauchsänderung im Jahr.
     * Beides gleich oft zu prüfen hieße, entweder zu spät zu melden oder die Datenbank ohne
     * Erkenntnis zu befragen.
     */
    public function isLive(): bool
    {
        return match ($this) {
            self::DeviceUnreachable, self::BatteryLow, self::WindowOpenWhileHeating,
            self::TemperatureOutOfRange, self::HeatingContinuouslyActive, self::CollectionStalled => true,
            default => false,
        };
    }
}
