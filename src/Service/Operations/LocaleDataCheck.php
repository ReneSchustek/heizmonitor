<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\ValueObject\OperationReading;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ob die Sprachdaten für die eingestellten Sprachen überhaupt da sind.
 *
 * Ohne sie fällt nichts aus, es wird nur falsch. Fehlen die ICU-Daten einer Sprache,
 * antwortet PHP trotzdem — mit der englischen Form. Aus „06.09.2026" wird „Sep 6, 2026",
 * aus „1.234,5" wird „1,234.5", und beides steht ohne Warnung in jeder Auswertung und in
 * jedem Export. Ein Alpine-Abbild mit `icu-libs`, aber ohne `icu-data-full`, ist genau
 * dieser Fall.
 *
 * Gefragt wird das System, nicht ein Paketverzeichnis. ICU führt selbst, welche
 * Sprachen es kennt; welches Paket sie mitgebracht hat, ist von Betriebssystem zu
 * Betriebssystem verschieden und sagt für sich genommen nichts.
 */
final readonly class LocaleDataCheck implements OperationCheck
{
    /**
     * @param list<string> $locales
     */
    public function __construct(
        #[Autowire('%app.available_locales%')]
        private array $locales,
    ) {
    }

    public function key(): string
    {
        return 'locale_data';
    }

    public function position(): int
    {
        return 95;
    }

    public function inspect(): OperationReading
    {
        $installed = \ResourceBundle::getLocales('');

        // Eine leere Liste ist kein Befund, sondern eine fehlende Auskunft: Dann trägt der
        // Aufbau die Angabe nicht, und eine Warnung daraus wäre erfunden.
        if (!\is_array($installed) || [] === $installed) {
            return new OperationReading($this->key(), FindingSeverity::Notice, '—', [], 'operations.locale_data.unknown');
        }

        $missing = array_values(array_filter(
            $this->locales,
            static fn (string $locale): bool => !\in_array($locale, $installed, true)
                && !\in_array(\Locale::getPrimaryLanguage($locale) ?? $locale, $installed, true),
        ));

        $known = \count($this->locales) - \count($missing);
        $headline = \sprintf('%d/%d', $known, \count($this->locales));

        if ([] === $missing) {
            return new OperationReading($this->key(), FindingSeverity::Normal, $headline);
        }

        return new OperationReading(
            $this->key(),
            FindingSeverity::Remarkable,
            $headline,
            ['operations.locale_data.missing' => implode(', ', $missing)],
            'operations.locale_data.incomplete',
        );
    }
}
