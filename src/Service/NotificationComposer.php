<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Anomaly;
use App\Entity\Property;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Formuliert, was hinausgeht.
 *
 * Der Betreff nennt Raum und Sachverhalt. „Heizmonitor: Wohnzimmer seit 60 Minuten nicht
 * erreichbar" sagt am Sperrbildschirm alles; „Heizmonitor: neue Auffälligkeit" zwingt zum
 * Öffnen — und beim dritten Mal öffnet niemand mehr.
 *
 * Keine Zugangsdaten, keine Koordinaten, keine internen Pfade. Die Nachricht verlässt
 * das Haus. Sie trägt Beobachtung, Zahlen, Zeitpunkt und den Namen des Objekts, sonst
 * nichts — der Verweis auf die Anwendung ist die eingestellte Adresse und kein Dateipfad.
 *
 * Sie entsteht in der Sprache ihres Empfängers. Die steht am Versandweg und nicht am
 * Konto: Ein Empfänger ist eine Adresse oder ein Thema und muss kein Konto dieser Anwendung
 * sein. Ohne Angabe gilt die Vorgabe der Anwendung — geplant wird im Hintergrund, und dort
 * gibt es keine Anfrage, deren Sprache sich übernehmen ließe.
 */
final readonly class NotificationComposer
{
    /** Die Einstellung mit der öffentlichen Adresse der Anwendung. */
    private const string BASE_URL = 'notification.base_url';

    public function __construct(
        private TranslatorInterface $translator,
        private SettingService $settings,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * Der Betreff zu einem einzelnen Befund.
     */
    public function subjectOf(Anomaly $anomaly, ?string $locale = null): string
    {
        return $this->inLocale($locale, fn (): string => $this->translator->trans('notification.subject', [
            '%severity%' => $this->translator->trans($anomaly->getSeverity()->anomalyLabel()),
            '%subject%' => $this->subjectNameOf($anomaly),
            '%kind%' => $this->translator->trans($anomaly->getKind()->label()),
        ]));
    }

    /**
     * Der Text zu einem einzelnen Befund.
     */
    public function bodyOf(Anomaly $anomaly, ?string $locale = null): string
    {
        return $this->inLocale($locale, fn (): string => $this->body($anomaly));
    }

    private function body(Anomaly $anomaly): string
    {
        $lines = [
            $this->translator->trans($anomaly->observationText(), $anomaly->getObservation()),
            '',
            $this->translator->trans('notification.observed_since', [
                // Der Zeitpunkt folgt der Sprache der Nachricht. Ein festes d.m.Y stünde
                // in einer englischen Nachricht als deutsches Datum.
                '%moment%' => $this->moment($anomaly->getStartedAt(), $anomaly->getProperty()->getTimezone()),
            ]),
            $this->translator->trans('notification.property', [
                '%property%' => $anomaly->getProperty()->getName(),
            ]),
        ];

        if ($anomaly->isThin()) {
            $lines[] = $this->translator->trans('notification.thin_data', [
                '%coverage%' => (string) (int) round($anomaly->getCoverage()),
            ]);
        }

        $lines[] = '';
        $lines[] = $this->translator->trans('notification.explanations');
        $lines[] = $this->translator->trans($anomaly->getKind()->explanations());

        return $this->closed($lines);
    }

    /**
     * Betreff und Text einer Zusammenfassung mehrerer Befunde.
     *
     * @param list<Anomaly> $anomalies
     *
     * @return array{string, string}
     */
    public function digestOf(Property $property, array $anomalies, ?string $locale = null): array
    {
        return $this->inLocale($locale, fn (): array => $this->digest($property, $anomalies));
    }

    /**
     * @param list<Anomaly> $anomalies
     *
     * @return array{string, string}
     */
    private function digest(Property $property, array $anomalies): array
    {
        $lines = [$this->translator->trans('notification.digest_intro', [
            '%count%' => (string) \count($anomalies),
            '%property%' => $property->getName(),
        ]), ''];

        foreach ($anomalies as $anomaly) {
            $lines[] = $this->lineOf($anomaly);
        }

        return [$this->digestSubject($property, \count($anomalies)), $this->closed($lines)];
    }

    /**
     * Der Betreff einer Sammelnachricht.
     */
    public function digestSubject(Property $property, int $count, ?string $locale = null): string
    {
        return $this->inLocale($locale, fn (): string => $this->translator->trans('notification.digest_subject', [
            '%count%' => (string) $count,
            '%property%' => $property->getName(),
        ]));
    }

    /**
     * Ein Befund als eine Zeile — die Form, in der er in eine Sammelnachricht geht.
     */
    public function lineOf(Anomaly $anomaly, ?string $locale = null): string
    {
        return $this->inLocale($locale, fn (): string => '- '.$this->translator->trans($anomaly->getSeverity()->anomalyLabel())
            .': '.$this->translator->trans($anomaly->observationText(), $anomaly->getObservation()));
    }

    /**
     * Führt das Formulieren in der Sprache des Empfängers aus.
     *
     * Ohne Angabe bleibt es bei der Sprache, die gerade gilt — im Hintergrundlauf ist das
     * die Vorgabe der Anwendung.
     *
     * @template T
     *
     * @param callable(): T $render
     *
     * @return T
     */
    private function inLocale(?string $locale, callable $render): mixed
    {
        if (null === $locale || '' === $locale) {
            return $render();
        }

        return $this->localeSwitcher->runWithLocale($locale, $render);
    }

    /**
     * Ein Zeitpunkt in der Sprache der Nachricht.
     */
    private function moment(\DateTimeImmutable $moment, string $timezone): string
    {
        $formatter = new \IntlDateFormatter(
            $this->localeSwitcher->getLocale(),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::SHORT,
            $timezone,
        );

        $formatted = $formatter->format($moment);

        return false === $formatted ? '' : $formatted;
    }

    /**
     * Der Raum, das Gerät oder das Objekt — was auch immer diesen Befund trägt.
     */
    private function subjectNameOf(Anomaly $anomaly): string
    {
        return $anomaly->getRoom()?->getName()
            ?? $anomaly->getDevice()?->getName()
            ?? $anomaly->getProperty()->getName();
    }

    /**
     * Hängt den Verweis auf die Anwendung an — sofern einer eingestellt ist.
     *
     * Ohne Einstellung bleibt er weg. Ein geratener Verweis auf `localhost` führt den
     * Empfänger auf seinem Telefon nirgendwohin.
     *
     * @param list<string> $lines
     */
    private function closed(array $lines): string
    {
        $base = trim($this->settings->getText(self::BASE_URL));

        if ('' !== $base) {
            $lines[] = '';
            $lines[] = $this->translator->trans('notification.open_at', ['%url%' => rtrim($base, '/').'/hinweise']);
        }

        return implode("\n", $lines);
    }
}
