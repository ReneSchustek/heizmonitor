<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Passkey;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Wer einen Passkey umbenennen und entfernen darf.
 *
 * Nur sein Besitzer — und ausdrücklich kein Verwalter. Ein Passkey ist kein
 * Kontodatensatz, sondern ein Anmeldeweg: Wer einen fremden entfernen könnte, könnte
 * jemanden aus seinem eigenen Konto aussperren.
 *
 * @extends Voter<string, Passkey>
 */
final class PasskeyVoter extends Voter
{
    public const string MANAGE = 'passkey.manage';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Passkey;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $current = $token->getUser();

        if (!$current instanceof User) {
            $vote?->addReason('Es ist niemand angemeldet.');

            return false;
        }

        if (null !== $current->getId() && $current->getId() === $subject->getUser()->getId()) {
            return true;
        }

        $vote?->addReason('Ein Passkey gehört zu genau einem Konto und wird nur dort verwaltet.');

        return false;
    }
}
