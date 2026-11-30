<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Heizgradtage nach dem in Deutschland üblichen Verfahren (VDI 2067).
 *
 * Sie machen aus „es war kälter" eine Zahl. Ein Tag zählt mit der Differenz zwischen
 * Raumbezugstemperatur und Tagesmittel — aber nur, wenn das Tagesmittel unter der
 * Heizgrenze liegt. An einem milden Tag wird nicht geheizt, und ein Grad Unterschied zur
 * Raumtemperatur ist dann kein Heizbedarf.
 *
 * Beide Grenzwerte sind Einstellungen und stehen an jeder Auswertung. Zwei Zahlen aus
 * verschiedenen Heizgrenzen sind nicht vergleichbar; wer das nicht dazuschreibt, stellt
 * hinterher Äpfel gegen Birnen.
 *
 * Ohne Datenbank prüfbar. Die Rechnung trägt jede wetterbereinigte Aussage der
 * Anwendung; sie muss sich von Hand nachvollziehen lassen.
 */
final readonly class DegreeDays
{
    /** Die Heizgrenztemperatur: Darüber wird nicht geheizt. */
    public const string HEATING_LIMIT = 'weather.heating_limit';

    /** Die Raumbezugstemperatur: der Sollwert, gegen den gerechnet wird. */
    public const string REFERENCE = 'weather.reference_temperature';

    public function __construct(
        private SettingService $settings,
    ) {
    }

    public function heatingLimit(): float
    {
        return $this->settings->getDecimal(self::HEATING_LIMIT);
    }

    public function reference(): float
    {
        return $this->settings->getDecimal(self::REFERENCE);
    }

    /**
     * Die Heizgradtage eines Tages mit den eingestellten Grenzwerten.
     */
    public function forDay(float $mean): float
    {
        return self::of($mean, $this->heatingLimit(), $this->reference());
    }

    /**
     * Die Heizgradtage eines Tages mit ausdrücklich genannten Grenzwerten.
     *
     * Ein Tag über der Heizgrenze zählt nicht — und auch keiner, dessen Mittel über der
     * Raumbezugstemperatur liegt: Eine negative Zahl hieße gekühlt, und das tut hier
     * niemand.
     */
    public static function of(float $mean, float $heatingLimit, float $reference): float
    {
        if ($mean >= $heatingLimit) {
            return 0.0;
        }

        return round(max($reference - $mean, 0.0), 2);
    }
}
