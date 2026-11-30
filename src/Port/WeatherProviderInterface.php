<?php

declare(strict_types=1);

namespace App\Port;

use App\Port\Dto\WeatherDay;
use App\Port\Exception\IntegrationException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Der Zugang zu Wetterdaten.
 *
 * Gebraucht werden Tageswerte und keine Vorhersage: Ein Verbrauch wird gegen die
 * Außentemperatur des Zeitraums gestellt, den er betrifft. Was das Wetter morgen tut,
 * ändert nichts an dem, was im Januar geheizt wurde.
 */
#[AutoconfigureTag('app.weather_provider')]
interface WeatherProviderInterface extends Provider
{
    /**
     * Tageswerte für einen Zeitraum an einem Ort.
     *
     * Der Ort ist eine Zeichenkette, die der Anbieter versteht — Koordinaten, Kennung
     * einer Station, Postleitzahl. Was er versteht, sagt er in seiner Dokumentation; die
     * Anwendung reicht sie durch und legt sich nicht fest.
     *
     * @return list<WeatherDay> ein Eintrag je Tag, in aufsteigender Reihenfolge; Tage ohne
     *                          Daten fehlen, statt mit erfundenen Werten dazustehen
     *
     * @throws IntegrationException
     */
    public function fetchDaily(\DateTimeImmutable $from, \DateTimeImmutable $until, string $location): array;
}
