<?php

declare(strict_types=1);

namespace App\Service\Forecast;

use App\ValueObject\Forecast;
use App\ValueObject\ForecastInput;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Ein Verfahren, das aus dem bisher Verbrauchten eine Erwartung für die Periode macht.
 *
 * Jedes Verfahren sagt selbst, ob es kann. Fehlen ihm die Voraussetzungen, wird es nicht
 * angeboten und nennt den Grund. Es liefert dann keinen Ersatzwert: Eine Zahl, damit die
 * Spalte gefüllt ist, wäre erfunden — und eine erfundene Zahl in einer Abrechnungssache ist
 * das Erste, was jemand angreift.
 *
 * Kein Verfahren rechnet Heizaktivität in Verbrauchseinheiten um. Die
 * Grundlage jeder Hochrechnung ist gemessener Verbrauch, nichts anderes.
 *
 * Ohne Datenbank prüfbar. Ein Verfahren bekommt seine Eingaben als Wertobjekt; damit
 * lässt sich die Rechnung von Hand nachvollziehen — und genau das muss sie, denn sie steht
 * später in einem Papier, das jemand anficht.
 */
#[AutoconfigureTag('app.forecast_method')]
interface ForecastMethod
{
    /**
     * Der Schlüssel des Verfahrens. Er steht in der Adresszeile und im Export und ändert
     * sich nicht.
     */
    public function key(): string;

    /**
     * Ob dieses Verfahren mit diesen Eingaben rechnen kann.
     */
    public function supports(ForecastInput $input): bool;

    /**
     * Warum es nicht kann — als Übersetzungsschlüssel.
     */
    public function refusal(): string;

    /**
     * Die Hochrechnung. Wird nur gerufen, wenn `supports()` zugestimmt hat.
     */
    public function forecast(ForecastInput $input): Forecast;
}
