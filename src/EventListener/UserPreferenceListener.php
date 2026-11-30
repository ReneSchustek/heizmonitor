<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Übernimmt die Sprache des angemeldeten Kontos für diese Anfrage.
 *
 * Die Reihenfolge ist der ganze Trick: Die Firewall stellt den Benutzer erst bei Priorität
 * 8 bereit, Symfonys eigener Sprachverteiler läuft schon bei 16. Wer die Sprache nur an der
 * Anfrage setzt, kommt für den Übersetzer zu spät — deshalb wird sie hier zusätzlich
 * ausdrücklich umgeschaltet.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 5)]
final readonly class UserPreferenceListener
{
    public function __construct(
        private Security $security,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return;
        }

        $event->getRequest()->setLocale($user->getLocale());
        $this->localeSwitcher->setLocale($user->getLocale());
    }
}
