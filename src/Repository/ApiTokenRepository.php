<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ApiToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Die ausgegebenen Zugriffstoken.
 *
 * Gesucht wird über den Hash und nie über den Schlüssel. Ein Vergleich über alle Zeilen
 * hinweg wäre eine Abfrage je Aufruf; der Hash ist eindeutig und indiziert.
 *
 * @extends ServiceEntityRepository<ApiToken>
 */
class ApiTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiToken::class);
    }

    public function findByHash(string $hash): ?ApiToken
    {
        return $this->findOneBy(['tokenHash' => $hash]);
    }

    /**
     * Alle Token, die neuesten zuerst. Widerrufene bleiben in der Liste: Wer wissen will,
     * ob ein Zugang bestand, findet ihn sonst nirgends mehr.
     *
     * @return list<ApiToken>
     */
    public function findAllNewestFirst(): array
    {
        return $this->findBy([], ['createdAt' => 'DESC']);
    }

    public function save(ApiToken $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
    }

    public function remove(ApiToken $entity): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($entity);
        $manager->flush();
    }
}
