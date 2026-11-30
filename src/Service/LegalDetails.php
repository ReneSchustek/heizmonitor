<?php

declare(strict_types=1);

namespace App\Service;

use App\ValueObject\LegalOperator;

/**
 * Die Angaben, die unter jeder Seite stehen: Betreiber und Quelltext.
 *
 * Eine Stelle, an der sie herkommen. Die Fußzeile steht auf jeder Seite, das Impressum
 * und die Datenschutzerklärung greifen auf dieselben Angaben zu. Drei Stellen, die die
 * Einstellungen selbst auslesen, liefen nach der ersten Änderung auseinander.
 */
final readonly class LegalDetails
{
    public const string OPERATOR = 'legal.operator';
    public const string COMPANY = 'legal.company';
    public const string STREET = 'legal.street';
    public const string POSTAL_CODE = 'legal.postal_code';
    public const string CITY = 'legal.city';
    public const string EMAIL = 'legal.email';
    public const string SOURCE_URL = 'general.source_url';

    public function __construct(
        private SettingService $settings,
    ) {
    }

    public function operator(): LegalOperator
    {
        return new LegalOperator(
            $this->settings->getText(self::OPERATOR),
            $this->settings->getText(self::COMPANY),
            $this->settings->getText(self::STREET),
            $this->settings->getText(self::POSTAL_CODE),
            $this->settings->getText(self::CITY),
            $this->settings->getText(self::EMAIL),
        );
    }

    /**
     * Die Adresse des Quelltextes — oder nichts, solange keine eingetragen ist.
     *
     * Ein Verweis auf ein Repository, das es noch nicht gibt, verspräche etwas, das
     * die Anwendung nicht hält. Dann steht in der Fußzeile eben nur die Lizenz.
     */
    public function sourceUrl(): ?string
    {
        $url = trim($this->settings->getText(self::SOURCE_URL));

        return '' === $url ? null : $url;
    }
}
