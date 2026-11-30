<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Nachgebaute Abrechnungen für die Prüfstrecke.
 *
 * Anonym und selbst gebaut. Kein Name, keine Anschrift, keine Kundennummer — echte
 * Abrechnungen gehören in kein Repository. Was hier steht, sind die Beschriftungen und
 * Zahlenformate, auf die es beim Lesen ankommt.
 *
 * Zwei Jahrgänge, weil sich Formulare ändern. Der eine schreibt „Abrechnungszeitraum"
 * und „Gesamtkosten", der andere „Nutzungszeitraum" und „Gesamtbetrag". Ein Auswerter, der
 * nur einen davon kennt, fällt beim nächsten Jahreswechsel aus — und das soll die Prüfung
 * bemerken, nicht der Benutzer.
 */
final class SampleBilling
{
    /**
     * Der ältere Jahrgang: Beschriftung mit Doppelpunkt, Geräte in einer Zeile.
     *
     * @return list<list<string>>
     */
    public static function firstYear(): array
    {
        return [
            [
                'Techem Energy Services GmbH',
                'Heizkostenabrechnung',
                'Abrechnungszeitraum: 01.12.2024 - 30.11.2025',
                'Nutzeinheit: Wohnung im Obergeschoss',
            ],
            [
                'Erfassungsgeräte',
                'Gerät 123456789  Raum: Wohnzimmer  Leistung: 1500 W  Verbrauchseinheiten: 412,0',
                'Gerät 123456790  Raum: Bad  Leistung: 800 W  Verbrauchseinheiten: 118,5  LN',
                'Stichtag: 30.11.2025',
                'Schätzwert: 118,5',
                'Wasserverbrauch: 42,300 m3',
            ],
            [
                'Verteilerschlüssel: 70 % nach Verbrauch, 30 % nach Wohnfläche',
                'Grundkosten: 412,55 EUR',
                'Verbrauchskosten: 688,20 EUR',
                'Gesamtkosten: 1.100,75 EUR',
                'Vorauszahlungen: 1.020,00 EUR',
                'Nachzahlung: 80,75 EUR',
            ],
        ];
    }

    /**
     * Der neuere Jahrgang: andere Beschriftungen, je Angabe eine Zeile, Guthaben statt
     * Nachzahlung.
     *
     * @return list<list<string>>
     */
    public static function secondYear(): array
    {
        return [
            [
                'Techem',
                'Abrechnung der Heiz- und Warmwasserkosten',
                'Nutzungszeitraum 01.12.2025 bis 30.11.2026',
            ],
            [
                'Gerätenummer 987654321',
                'Raum Küche',
                'Heizkörperleistung 1200 W',
                'Verbrauchseinheiten 305,5',
                'Stichtagswert 30.11.2026',
                'Wasserverbrauch 38,900 m3',
                'Verteilerschlüssel 70/30',
                'Grundkosten 398,10 EUR',
                'Wärmekosten 712,40 EUR',
                'Gesamtbetrag 1.110,50 EUR',
                'Vorauszahlung 1.200,00 EUR',
                'Guthaben 89,50 EUR',
            ],
        ];
    }

    /**
     * Das gedruckte Formular, wie es im Briefkasten liegt.
     *
     * Es ist an einem echten abgelesen und dann anonymisiert. Zahlen, Geräte- und
     * Nutzernummern sind erfunden; der Aufbau ist der echte. An ihm scheitern Muster, die
     * nur die beiden nachgebauten Jahrgänge kennen: Der Zeitraum steht unter seiner
     * Überschrift statt dahinter, der eigene Anteil heißt „Ihr Anteil an den Gesamtkosten",
     * und die Kosten der Liegenschaft stehen in derselben Tabelle daneben.
     *
     * @return list<list<string>>
     */
    public static function printedForm(): array
    {
        return [
            [
                'Techem Nutzer-Nr. 1234/56789 0001/0-01',
                'Heizkostenabrechnung 2024/2025',
                'Abrechnungseinheit',
                'Zeitraum 01.12.2024 - 30.11.2025',
            ],
            [
                'Herleitung Ihres Anteils an den Gesamtkosten',
                'Gesamtkosten Heizungsanlage 40.000,00 EUR',
                'Gesamtkosten Kaltwasserkosten 10.000,00 EUR',
                'Zu verteilende Gesamtkosten 50.000,00',
                'Ihr Anteil an den Gesamtkosten 650,00 EUR',
                'Vorauszahlungen 400,00 EUR',
            ],
        ];
    }

    /**
     * Die Jahresrechnung des Wärme- und Wasserlieferanten — dieselbe Post, anderer Absender.
     *
     * Sie rechnet ab, was das Haus bezogen hat, und nennt daneben den eigenen Anteil.
     * Beide Zahlen stehen in derselben Zeile, und sie unterscheiden sich um etwa das
     * Hundertfache.
     *
     * @return list<list<string>>
     */
    public static function supplierInvoice(): array
    {
        return [
            [
                'DEW21',
                'Verbrauchsstelle: Musterweg 1, 12345 Musterstadt',
                'Jahresrechnung für den Zeitraum vom 01.12.2024 bis 30.11.2025',
                'Vertragsnummer Gesamtkosten Eigenanteil',
                'Nahwärme 1000000001 40.000,00 EUR 450,00 EUR',
                'Wasser 1000000002 10.000,00 EUR 200,00 EUR',
                'Rechnungsbetrag 650,00 EUR',
                'Abschlagszahlungen gemäß Abschlagsplan -400,00 EUR',
                'Gesamtforderung, fällig am 01.09.2026 250,00 EUR',
            ],
        ];
    }

    /**
     * Eine Jahresrechnung, die mit einem Guthaben endet.
     *
     * @return list<list<string>>
     */
    public static function supplierCredit(): array
    {
        return [
            [
                'DEW21',
                'Jahresrechnung für den Zeitraum vom 01.12.2023 bis 30.11.2024',
                'Rechnungsbetrag 600,00 EUR',
                'Guthaben -300,00 EUR',
            ],
        ];
    }

    /**
     * Eine Abrechnung eines anderen Hauses. Für sie gibt es keinen Auswerter — und sie
     * wird abgewiesen, statt geraten.
     *
     * @return list<list<string>>
     */
    public static function foreign(): array
    {
        return [
            [
                'Heizdienst Musterstadt GmbH',
                'Heizkostenabrechnung',
                'Abrechnungszeitraum: 01.01.2025 - 31.12.2025',
                'Gesamtkosten: 900,00 EUR',
            ],
        ];
    }

    /**
     * Ein eingescanntes Blatt: ein gültiges PDF mit Seiten, von denen keine ein Zeichen
     * trägt. Genau das kommt heraus, wenn jemand Papier ohne Texterkennung einliest.
     *
     * @return list<list<string>>
     */
    public static function scan(): array
    {
        return [[], []];
    }

    /**
     * Ein Deckblatt ohne Text vor der eigentlichen Abrechnung. Eine leere Seite allein ist
     * kein Scan — sonst fiele jede Rückseite durch.
     *
     * @return list<list<string>>
     */
    public static function withBlankCover(): array
    {
        return array_merge([[]], self::firstYear());
    }

    /**
     * Schreibt eine dieser Abrechnungen in eine Datei und gibt deren Pfad zurück.
     *
     * @param list<list<string>> $pages
     */
    public static function file(array $pages, string $name = 'abrechnung.pdf'): string
    {
        $path = self::directory().\DIRECTORY_SEPARATOR.uniqid('billing-', true).'-'.$name;
        PdfDocument::write($path, $pages);

        return $path;
    }

    /**
     * Dieselbe Datei als Upload, wie sie aus einem Formular käme.
     *
     * @param list<list<string>> $pages
     */
    public static function upload(array $pages, string $name = 'abrechnung.pdf'): UploadedFile
    {
        // Der eingereichte Name geht nur als Angabe mit, nie in den Pfad — sonst prüfte
        // die Prüfung einen Ablauf, den es so nicht gibt.
        return new UploadedFile(self::file($pages), $name, 'application/pdf', null, true);
    }

    /**
     * Eine Datei, die kein PDF ist — für die Prüfung, dass der Inhalt entscheidet und
     * nicht die Endung.
     */
    public static function notAPdf(string $name = 'abrechnung.pdf'): UploadedFile
    {
        $path = self::directory().\DIRECTORY_SEPARATOR.uniqid('billing-', true).'-'.$name;
        file_put_contents($path, 'Das ist ein Text und kein Dokument.');

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /**
     * Räumt ein Verzeichnis leer.
     *
     * Nach einem Lauf bleibt sonst jede geschriebene Datei liegen, und die nächste Prüfung
     * arbeitet auf einem Bestand, den sie nicht angelegt hat.
     */
    public static function purge(string $directory): void
    {
        foreach (glob($directory.\DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Ein eigenes Verzeichnis je Lauf, damit sich zwei Prüfungen nicht in die Quere kommen.
     */
    public static function directory(): string
    {
        $directory = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'heizmonitor-billing';

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        return $directory;
    }
}
