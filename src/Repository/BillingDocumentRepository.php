<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingDocument;
use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die hochgeladenen Abrechnungsdokumente.
 *
 * @extends ServiceEntityRepository<BillingDocument>
 */
class BillingDocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingDocument::class);
    }

    /**
     * Alle Dokumente eines Objekts, das zuletzt hochgeladene zuerst.
     *
     * Die Einschränkung steht in der Abfrage und nicht in einer nachgelagerten Filterung:
     * Ein Repository liefert niemals Datensätze eines anderen Objekts zurück.
     *
     * @return list<BillingDocument>
     */
    public function findForProperty(Property $property): array
    {
        /** @var list<BillingDocument> $documents */
        $documents = $this->createQueryBuilder('d')
            ->join('d.unit', 'u')
            ->andWhere('u.property = :property')
            ->setParameter('property', $property)
            ->orderBy('d.uploadedAt', \SortDirection::Descending)
            ->addOrderBy('d.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $documents;
    }

    /**
     * Das zuletzt hochgeladene Dokument einer Abrechnungsperiode.
     *
     * Es trägt die Fundstellen, auf die sich die Prüfung beruft — ein Beleg, den man nicht
     * aufschlagen kann, ist keiner. Gibt es mehrere, gilt das jüngste: Ein zweites Dokument
     * zur selben Periode ist in aller Regel die berichtigte Fassung.
     */
    public function findForPeriod(BillingPeriod $period): ?BillingDocument
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.period = :period')
            ->setParameter('period', $period)
            ->orderBy('d.uploadedAt', \SortDirection::Descending)
            ->addOrderBy('d.id', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Das Dokument mit dieser Prüfsumme — falls dieselbe Datei schon einmal ankam.
     */
    public function findByChecksum(Unit $unit, string $checksum): ?BillingDocument
    {
        return $this->findOneBy(['unit' => $unit, 'checksum' => $checksum]);
    }

    /**
     * Entfernt ein Dokument samt seiner erkannten Werte.
     *
     * Ob es entfernt werden darf, entscheidet nicht das Repository: Ein übernommenes
     * Dokument ist der Beleg, auf den sich Posten berufen — die Regel steht in
     * `BillingDocumentReview`.
     */
    public function remove(BillingDocument $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }

    public function save(BillingDocument $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }
}
