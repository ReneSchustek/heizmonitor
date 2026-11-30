<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Der Sprachvorschlag des Browsers — für den, der noch kein Konto hat.
 *
 * Ein Vorschlag und keine Entscheidung. Wer angemeldet ist, bekommt die Sprache seines
 * Kontos; die setzt der {@see UserPreferenceListener} nach diesem hier und schlägt ihn
 * damit. Der Vorschlag greift also nur auf der Anmeldeseite, im Impressum und in der
 * Datenschutzerklärung — genau dort, wo noch niemand etwas wählen konnte.
 *
 * Angeboten wird nur, wofür ein Katalog vorliegt. Ein Browser, der Französisch
 * verlangt, bekommt die Vorgabe der Anwendung und keine halb übersetzte Oberfläche.
 *
 * Keine Sprachkennung in der Adresse. Die Sprache hängt am Benutzer, nicht am Weg
 * dorthin; ein `/en/anmelden` wäre eine zweite Adresse für dieselbe Seite.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 6)]
final readonly class BrowserLocaleListener
{
    /**
     * @param list<string> $availableLocales
     */
    public function __construct(
        private Security $security,
        private LocaleSwitcher $localeSwitcher,
        #[Autowire('%app.available_locales%')]
        private array $availableLocales,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        // Ein angemeldetes Konto hat gewählt. Sein Wunsch schlägt jeden Vorschlag.
        if ($this->security->getUser() instanceof User) {
            return;
        }

        $request = $event->getRequest();
        $preferred = $request->getPreferredLanguage($this->availableLocales);

        if (null === $preferred) {
            return;
        }

        $request->setLocale($preferred);
        $this->localeSwitcher->setLocale($preferred);
    }
}
