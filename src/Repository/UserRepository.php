<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Enum\UserRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => User::normalizeEmail($email)]);
    }

    /**
     * Ob überhaupt schon jemand angelegt ist.
     *
     * Wird beim Aufruf der Anmeldeseite gebraucht: Ohne Konto führt die Anwendung nicht in
     * einen offenen Einrichtungsassistenten, sondern nennt den Konsolenbefehl.
     */
    public function isEmpty(): bool
    {
        $count = $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return 0 === (int) $count;
    }

    public function remove(User $user): void
    {
        $this->getEntityManager()->remove($user);
        $this->getEntityManager()->flush();
    }

    public function hasOtherActiveAdministrator(User $user): bool
    {
        foreach ($this->findBy(['active' => true]) as $other) {
            if ($other !== $user && \in_array(UserRole::Admin->role(), $other->getRoles(), true)) {
                return true;
            }
        }

        return false;
    }

    public function save(User $user): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($user);
        $manager->flush();
    }

    /**
     * Hebt einen mit veraltetem Verfahren erzeugten Hash beim nächsten Anmelden an.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Kennwörter von "%s" lassen sich hier nicht anheben.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->save($user);
    }
}
