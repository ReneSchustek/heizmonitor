<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\ValueObject\Money;
use App\ValueObject\ObservationValues;
use App\ValueObject\Quantity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Darstellung von Zahlen, Temperaturen und Zeitpunkten.
 *
 * Zusammengesetzt wird nichts von Hand: Ein Komma als Dezimaltrenner, ein Punkt als
 * Tausendertrenner und die Reihenfolge von Tag und Monat hängen an der Sprache, nicht am
 * Programmierer. Sobald es eine englische Fassung gibt, stimmt die Ausgabe von selbst.
 *
 * Gespeichert wird in UTC, angezeigt in der Zeitzone des angemeldeten Kontos. Ist niemand
 * angemeldet — Anmeldeseite, Fehlerseite —, greift die Vorgabe der Anwendung. Beides sind
 * Angaben über den Betrieb und stehen deshalb als Daten da, nicht als Konstante im Code.
 */
final class FormatExtension extends AbstractExtension
{
    public function __construct(
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.display_timezone%')]
        private readonly string $fallbackTimezone,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('temperature', $this->temperature(...)),
            new TwigFilter('decimal', $this->decimal(...)),
            new TwigFilter('local_date', $this->localDate(...)),
            new TwigFilter('local_datetime', $this->localDateTime(...)),
            new TwigFilter('remaining', $this->remaining(...)),
            new TwigFilter('money', $this->money(...)),
            new TwigFilter('quantity', $this->quantity(...)),
            new TwigFilter('area', $this->area(...)),
            new TwigFilter('observation_values', $this->observationValues(...)),
        ];
    }

    /**
     * @param array<string, string|float> $values
     *
     * @return array<string, string>
     */
    public function observationValues(array $values): array
    {
        return ObservationValues::localized($values, $this->localeSwitcher->getLocale());
    }

    /**
     * Eine Wohnfläche mit Einheit.
     *
     * Sie kommt als Zeichenkette aus der Datenbank; erst hier wird daraus eine Zahl. Roh
     * ausgegeben stünde in einer deutschen Oberfläche ein englischer Dezimalpunkt.
     *
     * @param numeric-string $squareMetres
     */
    public function area(string $squareMetres): string
    {
        return $this->decimal((float) $squareMetres, 2)."\u{00A0}m²";
    }

    /**
     * Eine Temperatur mit Einheit, durch ein geschütztes Leerzeichen verbunden — Zahl und
     * Einheit sollen nie über einen Zeilenumbruch getrennt werden.
     */
    public function temperature(float $celsius, int $decimals = 1): string
    {
        return $this->decimal($celsius, $decimals)."\u{00A0}°C";
    }

    public function decimal(float $value, int $decimals = 1): string
    {
        $formatter = new \NumberFormatter($this->localeSwitcher->getLocale(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        $formatted = $formatter->format($value);

        // Bei einem nicht darstellbaren Wert lieber nichts behaupten als eine Ersatzzahl.
        return false === $formatted ? '' : $formatted;
    }

    /**
     * Ein Datum. Die Zeitzone darf mitgegeben werden: Der Tag eines Objekts ist der Tag
     * dort und nicht der des Betrachters — sonst hieße ein Berliner Heiztag für ein Konto
     * in Lissabon anders.
     */
    public function localDate(\DateTimeInterface $moment, ?string $timezone = null): string
    {
        return $this->format($moment, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, $timezone);
    }

    public function localDateTime(\DateTimeInterface $moment, ?string $timezone = null): string
    {
        return $this->format($moment, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT, $timezone);
    }

    /**
     * Ein Geldbetrag mit Währung.
     *
     * Erst hier wird aus dem Betrag eine Zahl. Gerechnet wird in `Money` auf
     * Zeichenketten; die Umwandlung steht an genau dieser Stelle, damit sich niemand darauf
     * verlässt, dass anderswo mit Gleitkomma gerechnet werden dürfte.
     *
     * Die Währung kommt vom Betrag, das Format von der Sprache: Wo das Zeichen steht und
     * welches Trennzeichen gilt, entscheidet nicht der Programmierer.
     */
    public function money(Money $money): string
    {
        $formatter = new \NumberFormatter($this->localeSwitcher->getLocale(), \NumberFormatter::CURRENCY);

        return $formatter->formatCurrency($money->asNumber(), $money->currency);
    }

    /**
     * Eine Verbrauchsmenge mit ihrer Einheit — oder ohne, wo es keine gibt.
     *
     * Ein Heizkostenverteiler zählt dimensionslos. Ihm eine Einheit anzuhängen
     * behauptete eine physikalische Menge, die er nicht liefert.
     *
     * Angezeigt wird so genau, wie die Menge dasteht: Nachkommastellen nur dort, wo welche
     * stehen. „412,000" behauptete eine Genauigkeit, die kein Gerät hergibt.
     */
    public function quantity(Quantity $quantity): string
    {
        $number = $this->decimal($quantity->asNumber(), $this->decimalsOf($quantity->trimmed()));

        return null === $quantity->unit ? $number : $number."\u{00A0}".$quantity->unit;
    }

    /**
     * Wie lange es noch dauert — grob, in der größten passenden Einheit.
     *
     * „Noch 3 Stunden" ist die Auskunft, die jemand braucht; „noch 3 Stunden 17 Minuten 4
     * Sekunden" behauptet eine Genauigkeit, die eine Restdauer nicht hat und die sich mit
     * jeder Sekunde ändert.
     */
    public function remaining(\DateTimeInterface $until, \DateTimeInterface $from): string
    {
        $seconds = $until->getTimestamp() - $from->getTimestamp();

        if ($seconds <= 0) {
            return $this->translator->trans('format.remaining.over');
        }

        $minutes = intdiv($seconds, 60);

        return match (true) {
            $minutes >= 60 * 24 => $this->translator->trans('format.remaining.days', ['%count%' => intdiv($minutes, 60 * 24)]),
            $minutes >= 60 => $this->translator->trans('format.remaining.hours', ['%count%' => intdiv($minutes, 60)]),
            default => $this->translator->trans('format.remaining.minutes', ['%count%' => max($minutes, 1)]),
        };
    }

    /**
     * Wie viele Nachkommastellen eine bereits gekürzte Menge trägt.
     */
    private function decimalsOf(string $trimmed): int
    {
        $point = strpos($trimmed, '.');

        return false === $point ? 0 : \strlen($trimmed) - $point - 1;
    }

    private function timezone(): string
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        return $user instanceof User ? $user->getTimezone() : $this->fallbackTimezone;
    }

    private function format(\DateTimeInterface $moment, int $dateStyle, int $timeStyle, ?string $timezone = null): string
    {
        $formatter = new \IntlDateFormatter(
            $this->localeSwitcher->getLocale(),
            $dateStyle,
            $timeStyle,
            new \DateTimeZone($timezone ?? $this->timezone()),
        );

        $formatted = $formatter->format($moment);

        return false === $formatted ? '' : $formatted;
    }
}
