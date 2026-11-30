<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BillingDocumentPage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die archivierten Dateien eines Belegs.
 *
 * Gelesen werden sie über den Beleg, an dem sie hängen; eine eigene Suche gibt es nicht —
 * eine Seite ohne ihren Beleg ist keine Auskunft.
 *
 * @extends ServiceEntityRepository<BillingDocumentPage>
 */
final class BillingDocumentPageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingDocumentPage::class);
    }
}
