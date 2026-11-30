<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die erkannten Werte eines Abrechnungsdokuments.
 *
 * @extends ServiceEntityRepository<BillingDocumentValue>
 */
class BillingDocumentValueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingDocumentValue::class);
    }

    /**
     * Die nächste freie Position innerhalb eines Dokuments.
     *
     * Ein nachgetragener Wert reiht sich hinten ein, statt eine bestehende Position zu
     * belegen — sonst stünden zwei Angaben an derselben Stelle.
     */
    public function nextSequence(BillingDocument $document): int
    {
        $highest = $this->createQueryBuilder('v')
            ->select('MAX(v.sequence)')
            ->andWhere('v.document = :document')
            ->setParameter('document', $document)
            ->getQuery()
            ->getSingleScalarResult();

        return null === $highest ? 0 : (int) $highest + 1;
    }

    public function save(BillingDocumentValue $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }
}
