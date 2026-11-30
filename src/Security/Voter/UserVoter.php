<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Wer darf ein Konto ansehen und ändern.
 *
 * Jeder darf sein eigenes, ein Verwalter jedes. Die Rollenfrage geht über `Security` und
 * nicht über `getRoles()`: Nur so greift die Rollenhierarchie — `ROLE_ADMIN` schließt
 * `ROLE_VIEWER` ein, aber in `getRoles()` steht das nicht.
 *
 * @extends Voter<string, User>
 */
final class UserVoter extends Voter
{
    public const string VIEW = 'user.view';

    public const string EDIT = 'user.edit';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT], true) && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        // Dass der Gegenstand ein Konto ist, hat supports() bereits sichergestellt.
        $current = $token->getUser();

        if (!$current instanceof User) {
            $vote?->addReason('Es ist niemand angemeldet.');

            return false;
        }

        if ($this->security->isGranted('ROLE_ADMIN')) {
            return true;
        }

        // Ein Konto ohne Kennung ist noch nicht gespeichert und gehört niemandem.
        if (null !== $current->getId() && $current->getId() === $subject->getId()) {
            return true;
        }

        // Die Begründung landet im Protokoll der Zugriffsentscheidung, nicht beim Besucher.
        $vote?->addReason('Ein fremdes Konto darf nur ein Verwalter ansehen oder ändern.');

        return false;
    }
}
