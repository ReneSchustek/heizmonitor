<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\AuditLogRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Löscht ein Konto samt seinem Namen.
 *
 * Passkeys und Einstellungen der Startseite gehen mit. Was das Konto angelegt oder geändert
 * hat, bleibt ohne Urheber bestehen; das Änderungsprotokoll behält nur die Kennung.
 */
final readonly class AccountRemoval
{
    public function __construct(
        private UserRepository $users,
        private AuditLogRepository $auditLog,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn nichts dagegen spricht
     */
    public function refusalFor(User $user): ?string
    {
        $isAdministrator = $user->isActive() && \in_array(UserRole::Admin->role(), $user->getRoles(), true);

        // Ohne Verwaltungskonto ließe sich die Anwendung nicht mehr einstellen.
        return $isAdministrator && !$this->users->hasOtherActiveAdministrator($user)
            ? 'console.user_delete.last_admin'
            : null;
    }

    public function remove(User $user): void
    {
        $id = (int) $user->getId();

        // In einem Zug: Ein gelöschtes Konto, dessen Name im Protokoll stehen bleibt, gibt es nicht.
        $this->entityManager->wrapInTransaction(function () use ($user, $id): void {
            $this->users->remove($user);
            $this->auditLog->anonymize($id);
        });
    }
}
