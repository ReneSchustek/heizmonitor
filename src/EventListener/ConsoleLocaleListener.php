<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Service\SettingService;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Die Sprache der Konsole.
 *
 * Sie hat keinen angemeldeten Benutzer und damit keine Sprache, die sich von ihm ableiten
 * ließe. Was sie hat, ist die Sprache der Installation — dieselbe Einstellung, die ein
 * neues Konto bekommt. Ein Befehl gibt deshalb aus, was der Betreiber liest, und nicht, was
 * der Entwickler geschrieben hat.
 *
 * Ein Befehl läuft weiter, wenn die Einstellung nicht zu lesen ist. Sie liegt in der
 * Datenbank, und genau dann, wenn die nicht antwortet, ist `app:health` am wichtigsten. Ein
 * Zuhörer, der die Sprache setzen will und dabei den Befehl abbricht, hätte den Betreiber
 * um die einzige Auskunft gebracht, die ihm dann noch hilft.
 */
#[AsEventListener(event: ConsoleEvents::COMMAND)]
final readonly class ConsoleLocaleListener
{
    /** Die Sprache der Oberfläche für neue Konten — und für die Konsole. */
    private const string LOCALE = 'general.locale';

    public function __construct(
        private SettingService $settings,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    public function __invoke(ConsoleCommandEvent $event): void
    {
        // Wer hier liest, lädt Zuordnungsdaten, bevor Doctrine sie ablegt: Der Aufbau bricht ab.
        if (str_starts_with((string) $event->getCommand()?->getName(), 'cache:')) {
            return;
        }

        try {
            $locale = trim($this->settings->getText(self::LOCALE));
        } catch (\Throwable) {
            // Ohne Datenbank keine Einstellung. Die Vorgabe des Kerns bleibt stehen.
            return;
        }

        if ('' === $locale) {
            return;
        }

        $this->localeSwitcher->setLocale($locale);
    }
}
