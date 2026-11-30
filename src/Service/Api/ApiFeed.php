<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Entity\Anomaly;
use App\Entity\BillingPeriod;
use App\Entity\ControlCommandGroup;
use App\Entity\Cost;
use App\Entity\DailyStatistic;
use App\Entity\HeatingInterval;
use App\Entity\Measurement;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\ValueObject\ApiCursor;
use App\ValueObject\ApiFilter;
use App\ValueObject\ApiPage;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Was die Schnittstelle lesend hergibt.
 *
 * Eine Stelle für alle elf Abfragen. Sie unterscheiden sich in ihrer Tabelle und ihren
 * Filtern; die Blätterung, die Obergrenze und der Zeiger sind überall dieselben. Elfmal
 * geschrieben liefen sie nach der ersten Änderung auseinander — und eine Blätterung, die an
 * einem Endpunkt anders zählt, fällt niemandem auf, bis Werte fehlen.
 *
 * Geblättert wird über Zeiger und nie über Versatz. `OFFSET 900000` lässt die Datenbank
 * neunhunderttausend Zeilen lesen und wegwerfen; bei einer Messreihe über Jahre ist das
 * unbrauchbar.
 *
 * Es wird eine Zeile mehr geholt als gefragt. Nur so lässt sich sagen, ob es weitergeht,
 * ohne die Gesamtzahl zu zählen — und ein `COUNT(*)` über Millionen Zeilen kostete bei jedem
 * Aufruf so viel wie die Seite selbst.
 */
final readonly class ApiFeed
{
    public function __construct(
        private EntityManagerInterface $manager,
        private ApiRepresentation $representation,
    ) {
    }

    public function properties(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()->select('p')->from(Property::class, 'p');

        return $this->page($builder, 'p', $filter);
    }

    public function rooms(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()->select('r')->from(Room::class, 'r');
        $this->restrictTo($builder, 'r.property', $filter->property);

        return $this->page($builder, 'r', $filter);
    }

    public function devices(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('d')
            ->from(SmartHomeDevice::class, 'd')
            ->join('d.connection', 'c');
        $this->restrictTo($builder, 'c.property', $filter->property);
        $this->restrictTo($builder, 'd.room', $filter->room);

        return $this->page($builder, 'd', $filter);
    }

    public function measurements(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('m')
            ->from(Measurement::class, 'm')
            ->join('m.device', 'd')
            ->join('d.connection', 'c');
        $this->restrictTo($builder, 'c.property', $filter->property);
        $this->restrictTo($builder, 'd.room', $filter->room);
        $this->restrictTo($builder, 'd.id', $filter->device);
        $this->between($builder, 'm.measuredAt', $filter);

        if (null !== $filter->metric) {
            $builder->andWhere('m.metric = :metric')->setParameter('metric', $filter->metric);
        }

        return $this->page($builder, 'm', $filter, 'measuredAt');
    }

    public function statistics(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('s')
            ->from(DailyStatistic::class, 's')
            ->leftJoin('s.room', 'r')
            ->leftJoin('s.device', 'd')
            ->leftJoin('d.connection', 'c');
        $this->restrictTo($builder, 's.room', $filter->room);
        $this->restrictTo($builder, 'd.id', $filter->device);
        $this->betweenDays($builder, 's.day', $filter);

        if (null !== $filter->property) {
            $builder->andWhere('r.property = :property OR c.property = :property')
                ->setParameter('property', $filter->property);
        }

        return $this->page($builder, 's', $filter, 'day');
    }

    public function heatingIntervals(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('i')
            ->from(HeatingInterval::class, 'i')
            ->join('i.device', 'd')
            ->join('d.connection', 'c');
        $this->restrictTo($builder, 'c.property', $filter->property);
        $this->restrictTo($builder, 'i.room', $filter->room);
        $this->restrictTo($builder, 'd.id', $filter->device);
        $this->between($builder, 'i.startedAt', $filter);

        return $this->page($builder, 'i', $filter, 'startedAt');
    }

    public function billingPeriods(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('b')
            ->from(BillingPeriod::class, 'b')
            ->join('b.unit', 'u');
        $this->restrictTo($builder, 'u.property', $filter->property);

        return $this->page($builder, 'b', $filter);
    }

    public function readings(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('m')
            ->from(MeterReading::class, 'm')
            ->join('m.period', 'b')
            ->join('b.unit', 'u');
        $this->restrictTo($builder, 'u.property', $filter->property);
        $this->restrictTo($builder, 'm.room', $filter->room);

        return $this->page($builder, 'm', $filter);
    }

    public function costs(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()
            ->select('k')
            ->from(Cost::class, 'k')
            ->join('k.period', 'b')
            ->join('b.unit', 'u');
        $this->restrictTo($builder, 'u.property', $filter->property);

        return $this->page($builder, 'k', $filter);
    }

    public function anomalies(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()->select('a')->from(Anomaly::class, 'a');
        $this->restrictTo($builder, 'a.property', $filter->property);
        $this->restrictTo($builder, 'a.room', $filter->room);
        $this->restrictTo($builder, 'a.device', $filter->device);
        $this->between($builder, 'a.startedAt', $filter);

        return $this->page($builder, 'a', $filter, 'startedAt');
    }

    public function commandGroups(ApiFilter $filter): ApiPage
    {
        $builder = $this->manager->createQueryBuilder()->select('g')->from(ControlCommandGroup::class, 'g');
        $this->restrictTo($builder, 'g.property', $filter->property);
        $this->between($builder, 'g.createdAt', $filter);

        return $this->page($builder, 'g', $filter);
    }

    /**
     * Eine Seite aus einer Abfrage — mit Zeiger, Obergrenze und der Antwort auf die Frage,
     * ob es weitergeht.
     *
     * @param ?string $momentField das Feld, nach dem zeitlich geordnet wird
     */
    private function page(QueryBuilder $builder, string $alias, ApiFilter $filter, ?string $momentField = null): ApiPage
    {
        $this->orderAndSeek($builder, $alias, $filter->cursor, $momentField);

        // Eine Zeile mehr als gefragt: Sie beantwortet, ob es weitergeht, und wird nicht
        // ausgeliefert.
        $found = $builder->setMaxResults($filter->limit + 1)->getQuery()->getResult();
        \assert(\is_array($found));

        $hasMore = \count($found) > $filter->limit;
        $entities = $hasMore ? \array_slice($found, 0, $filter->limit) : $found;
        $last = $entities[\count($entities) - 1] ?? null;

        return new ApiPage(
            array_values(array_map($this->representation->describe(...), $entities)),
            $hasMore && \is_object($last) ? $this->cursorOf($last, $momentField)->encode() : null,
        );
    }

    /**
     * Ordnung und Sprungmarke — die eine Stelle, an der die Blätterung entsteht.
     */
    private function orderAndSeek(QueryBuilder $builder, string $alias, ?ApiCursor $cursor, ?string $momentField): void
    {
        if (null === $momentField) {
            $builder->orderBy($alias.'.id', \SortDirection::Ascending);

            if ($cursor instanceof ApiCursor) {
                $builder->andWhere($alias.'.id > :cursorId')->setParameter('cursorId', $cursor->id);
            }

            return;
        }

        $builder->orderBy($alias.'.'.$momentField, \SortDirection::Ascending)->addOrderBy($alias.'.id', \SortDirection::Ascending);

        if (!$cursor instanceof ApiCursor || !$cursor->moment instanceof \DateTimeImmutable) {
            return;
        }

        // Der Zeitpunkt allein genügt nicht: Zwei Werte derselben Sekunde stünden sonst
        // beliebig zueinander, und einer von beiden fiele bei jedem Blättern durch.
        $builder
            ->andWhere(\sprintf('%1$s.%2$s > :cursorMoment OR (%1$s.%2$s = :cursorMoment AND %1$s.id > :cursorId)', $alias, $momentField))
            ->setParameter('cursorMoment', $cursor->moment, $this->typeOf($momentField))
            ->setParameter('cursorId', $cursor->id);
    }

    private function cursorOf(object $entity, ?string $momentField): ApiCursor
    {
        $id = method_exists($entity, 'getId') ? (int) $entity->getId() : 0;

        if (null === $momentField) {
            return ApiCursor::afterId($id);
        }

        $getter = 'get'.ucfirst($momentField);
        $moment = method_exists($entity, $getter) ? $entity->{$getter}() : null;

        return $moment instanceof \DateTimeImmutable ? ApiCursor::after($moment, $id) : ApiCursor::afterId($id);
    }

    /**
     * Ein Tagesfeld wird als Datum gebunden, ein Zeitpunkt mit seiner Zeitzone. Ohne den
     * ausdrücklichen Typ formt Doctrine ohne Versatz, und jeder Vergleich liegt um die
     * Zeitzone daneben.
     */
    private function typeOf(string $field): string
    {
        return 'day' === $field ? Types::DATE_IMMUTABLE : Types::DATETIMETZ_IMMUTABLE;
    }

    private function restrictTo(QueryBuilder $builder, string $field, ?int $identifier): void
    {
        if (null === $identifier) {
            return;
        }

        $parameter = 'f'.str_replace('.', '_', $field);
        $builder->andWhere($field.' = :'.$parameter)->setParameter($parameter, $identifier);
    }

    private function between(QueryBuilder $builder, string $field, ApiFilter $filter): void
    {
        if ($filter->from instanceof \DateTimeImmutable) {
            $builder->andWhere($field.' >= :from')->setParameter('from', $filter->from, Types::DATETIMETZ_IMMUTABLE);
        }

        if ($filter->until instanceof \DateTimeImmutable) {
            $builder->andWhere($field.' < :until')->setParameter('until', $filter->until, Types::DATETIMETZ_IMMUTABLE);
        }
    }

    private function betweenDays(QueryBuilder $builder, string $field, ApiFilter $filter): void
    {
        if ($filter->from instanceof \DateTimeImmutable) {
            $builder->andWhere($field.' >= :from')->setParameter('from', $filter->from, Types::DATE_IMMUTABLE);
        }

        if ($filter->until instanceof \DateTimeImmutable) {
            $builder->andWhere($field.' < :until')->setParameter('until', $filter->until, Types::DATE_IMMUTABLE);
        }
    }
}
