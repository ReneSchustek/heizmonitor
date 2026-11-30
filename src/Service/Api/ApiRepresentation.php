<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Entity\Anomaly;
use App\Entity\BillingPeriod;
use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\Cost;
use App\Entity\DailyStatistic;
use App\Entity\HeatingInterval;
use App\Entity\Measurement;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\ValueOrigin;
use App\ValueObject\Money;
use App\ValueObject\Quantity;

/**
 * Die Form, in der die Schnittstelle antwortet.
 *
 * Eine Stelle für alle Endpunkte. Benennt jeder Controller ein Feld für sich, entstehen
 * mehrere Schreibweisen desselben Werts, und ein Aufrufer braucht für jeden Endpunkt
 * eigenen Code.
 *
 * Zeitpunkte in UTC nach ISO 8601. Eine Ortszeit ohne Versatz ist zweimal im Jahr
 * mehrdeutig, und der Empfänger sitzt womöglich in einer anderen Zeitzone als das Haus.
 *
 * Beträge und Mengen als Zeichenkette. Sie werden mit Nachkommastellen gerechnet; als
 * Gleitkommazahl durch JSON gereicht kommt beim Empfänger 0,1 + 0,2 nicht als 0,3 an.
 * Temperaturen dagegen sind Messwerte und dürfen Zahlen sein.
 *
 * Jeder Wert trägt seine Herkunft, und was hochgerechnet ist, sagt es an sich selbst.
 * Eine Zahl, die ihre Herkunft unterwegs verliert, verliert sie endgültig.
 */
final readonly class ApiRepresentation
{
    /**
     * @return array<string, mixed>
     */
    public function property(Property $entity): array
    {
        return [
            'id' => $entity->getId(),
            'name' => $entity->getName(),
            'timezone' => $entity->getTimezone(),
            'currency' => $entity->getCurrency(),
            'active' => $entity->isActive(),
            'createdAt' => $this->moment($entity->getCreatedAt()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function room(Room $entity): array
    {
        return [
            'id' => $entity->getId(),
            'name' => $entity->getName(),
            'propertyId' => $entity->getProperty()->getId(),
            'unitId' => $entity->getUnit()->getId(),
            'position' => $entity->getPosition(),
            'area' => $entity->getArea(),
            'active' => $entity->isActive(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function device(SmartHomeDevice $entity): array
    {
        return [
            'id' => $entity->getId(),
            'name' => $entity->getName(),
            'propertyId' => $entity->getProperty()->getId(),
            'roomId' => $entity->getRoom()?->getId(),
            'type' => $entity->getType()->value,
            'manufacturer' => $entity->getManufacturer(),
            'model' => $entity->getModel(),
            'firmware' => $entity->getFirmware(),
            'state' => $entity->getState()->value,
            'battery' => $entity->getBattery(),
            'lastContactAt' => $this->moment($entity->getLastContactAt()),
            'active' => $entity->isActive(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function measurement(Measurement $entity): array
    {
        return [
            'id' => $entity->getId(),
            'deviceId' => $entity->getDevice()->getId(),
            'roomId' => $entity->getDevice()->getRoom()?->getId(),
            'metric' => $entity->getMetric()->value,
            'value' => $entity->getValue(),
            'unit' => $entity->getUnit(),
            'measuredAt' => $this->moment($entity->getMeasuredAt()),
            ...$this->origin($entity->getOrigin()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statistic(DailyStatistic $entity): array
    {
        $values = $entity->getValues();

        return [
            'id' => $entity->getId(),
            'day' => $entity->getDay()->format('Y-m-d'),
            'roomId' => $entity->getRoom()?->getId(),
            'deviceId' => $entity->getDevice()?->getId(),
            'samples' => $values->samples,
            'temperatureAverage' => $values->temperature(),
            'temperatureMinimum' => $this->decimal($values->temperatureMinimum),
            'temperatureMaximum' => $this->decimal($values->temperatureMaximum),
            'temperatureMedian' => $values->median(),
            'targetAverage' => $values->target(),
            'valveAverage' => $values->valve(),
            'minutesAboveTarget' => $values->minutesAboveTarget,
            'minutesBelowTarget' => $values->minutesBelowTarget,
            'algorithm' => $entity->getAlgorithm(),
            ...$this->origin(ValueOrigin::Derived),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function heatingInterval(HeatingInterval $entity): array
    {
        return [
            'id' => $entity->getId(),
            'deviceId' => $entity->getDevice()->getId(),
            'roomId' => $entity->getRoom()?->getId(),
            'startedAt' => $this->moment($entity->getStartedAt()),
            'endedAt' => $this->moment($entity->getEndedAt()),
            'seconds' => $entity->getSeconds(),
            'running' => $entity->isRunning(),
            'interrupted' => $entity->isInterrupted(),
            'stage' => $entity->getStage()->value,
            'targetAverage' => $entity->getTargetAverage(),
            'valveAverage' => $entity->getValveAverage(),
            'algorithm' => $entity->getAlgorithm(),
            // Ein Intervall ist abgeleitet und nicht gemessen — und niemals ein Verbrauch.
            ...$this->origin(ValueOrigin::Derived),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function billingPeriod(BillingPeriod $entity): array
    {
        return [
            'id' => $entity->getId(),
            'name' => $entity->getName(),
            'unitId' => $entity->getUnit()->getId(),
            'propertyId' => $entity->getProperty()->getId(),
            'startsOn' => $entity->getStartsOn()->format('Y-m-d'),
            'endsOn' => $entity->getEndsOn()->format('Y-m-d'),
            'days' => $entity->days(),
            'state' => $entity->getState()->value,
            'closedAt' => $this->moment($entity->getClosedAt()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reading(MeterReading $entity): array
    {
        return [
            'id' => $entity->getId(),
            'periodId' => $entity->getPeriod()->getId(),
            'deviceId' => $entity->getDevice()->getId(),
            'roomId' => $entity->getRoom()?->getId(),
            'consumption' => $this->quantity($entity->getConsumption()),
            'startValue' => $this->quantity($entity->getStartValue()),
            'endValue' => $this->quantity($entity->getEndValue()),
            'recordedOn' => $entity->getRecordedOn()?->format('Y-m-d'),
            'interim' => $entity->isInterim(),
            'estimated' => $entity->isEstimated(),
            'tenantChange' => $entity->hasTenantChange(),
            ...$this->origin($entity->getOrigin()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cost(Cost $entity): array
    {
        return [
            'id' => $entity->getId(),
            'periodId' => $entity->getPeriod()->getId(),
            'categoryId' => $entity->getCategory()->getId(),
            'name' => $entity->getName(),
            'kind' => $entity->getKind()->value,
            'amount' => $this->money($entity->getAmount()),
            ...$this->origin($entity->getOrigin()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function anomaly(Anomaly $entity): array
    {
        return [
            'id' => $entity->getId(),
            'propertyId' => $entity->getProperty()->getId(),
            'kind' => $entity->getKind()->value,
            'severity' => $entity->getSeverity()->value,
            'state' => $entity->getState()->value,
            'roomId' => $entity->getRoom()?->getId(),
            'deviceId' => $entity->getDevice()?->getId(),
            'startedAt' => $this->moment($entity->getStartedAt()),
            'lastSeenAt' => $this->moment($entity->getLastSeenAt()),
            'endedAt' => $this->moment($entity->getEndedAt()),
            'observation' => $entity->getObservation(),
            'coverage' => $entity->getCoverage(),
            'thin' => $entity->isThin(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function commandGroup(ControlCommandGroup $entity): array
    {
        return [
            'id' => $entity->getId(),
            'propertyId' => $entity->getProperty()->getId(),
            'operation' => $entity->getOperation()->value,
            'reason' => $entity->getReason(),
            'state' => $entity->getState()->value,
            'rollback' => $entity->isRollback(),
            'createdAt' => $this->moment($entity->getCreatedAt()),
            'finishedAt' => $this->moment($entity->getFinishedAt()),
            'commands' => array_map($this->command(...), $entity->getCommands()->toArray()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function command(ControlCommand $entity): array
    {
        return [
            'id' => $entity->getId(),
            'deviceId' => $entity->getDevice()->getId(),
            'operation' => $entity->getOperation()->value,
            'parameters' => $entity->getParameters(),
            'state' => $entity->getState()->value,
            'problem' => $entity->getProblem(),
            'startedAt' => $this->moment($entity->getStartedAt()),
            'finishedAt' => $this->moment($entity->getFinishedAt()),
        ];
    }

    /**
     * Ein Datensatz in seiner Form — die Art der Entität wählt aus.
     *
     * Die Auswahl steht hier und nicht als Bauteil in jedem Aufruf. Der Lesedienst
     * blättert über elf Tabellen; jede mit ihrer eigenen Abbildungsfunktion zu versorgen
     * hieße, elfmal dieselbe Verdrahtung zu schreiben.
     *
     * @return array<string, mixed>
     */
    public function describe(object $entity): array
    {
        return match (true) {
            $entity instanceof Property => $this->property($entity),
            $entity instanceof Room => $this->room($entity),
            $entity instanceof SmartHomeDevice => $this->device($entity),
            $entity instanceof Measurement => $this->measurement($entity),
            $entity instanceof DailyStatistic => $this->statistic($entity),
            $entity instanceof HeatingInterval => $this->heatingInterval($entity),
            $entity instanceof BillingPeriod => $this->billingPeriod($entity),
            $entity instanceof MeterReading => $this->reading($entity),
            $entity instanceof Cost => $this->cost($entity),
            $entity instanceof Anomaly => $this->anomaly($entity),
            $entity instanceof ControlCommandGroup => $this->commandGroup($entity),
            // Ein neuer Endpunkt ohne Form ist ein Programmfehler und kein Betriebszustand:
            // Er meldet sich sofort und nicht mit einer leeren Antwort.
            default => throw new \LogicException(\sprintf('Für "%s" gibt es keine Form.', $entity::class)),
        };
    }

    /**
     * Die Herkunft eines Werts — und ob er hochgerechnet ist.
     *
     * @return array{origin: string, forecast: bool}
     */
    public function origin(ValueOrigin $origin): array
    {
        return ['origin' => $origin->value, 'forecast' => $origin->isForecast()];
    }

    /**
     * Ein Zeitpunkt in UTC nach ISO 8601.
     */
    public function moment(?\DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }

    /**
     * @return array{amount: string, unit: ?string}|null
     */
    private function quantity(?Quantity $quantity): ?array
    {
        return $quantity instanceof Quantity ? ['amount' => $quantity->amount, 'unit' => $quantity->unit] : null;
    }

    /**
     * @return array{amount: string, currency: string}
     */
    private function money(Money $money): array
    {
        return ['amount' => $money->amount, 'currency' => $money->currency];
    }

    private function decimal(?string $value): ?float
    {
        return null === $value ? null : (float) $value;
    }
}
