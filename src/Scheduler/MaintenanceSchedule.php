<?php

declare(strict_types=1);

namespace App\Scheduler;

use App\Message\AggregateYesterday;
use App\Message\FetchWeather;
use App\Message\PruneExpiredMeasurements;
use App\Message\RecordForecasts;
use App\Message\ScanAnomalies;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Die nächtlichen Läufe in ihrer Reihenfolge: Wetter holen, verdichten, löschen,
 * Hochrechnung mitschreiben, vollständig auf Auffälligkeiten prüfen.
 *
 * Die Reihenfolge trägt. Der Löschlauf weigert sich, wenn die Verdichtung fehlt; liefe er
 * zuerst, verweigerte er jede Nacht die Arbeit, bis jemand von Hand eingreift. Der Abstand
 * dazwischen ist die Zeit, die die Verdichtung haben darf.
 *
 * Das Prognosetagebuch steht zuletzt und hängt an keinem der beiden — es liest Ablesungen
 * und Perioden, nicht die verdichteten Messwerte. Der Wetterabruf steht ganz vorn: Die
 * Hochrechnung liest die Heizgradtage, die er beibringt.
 *
 * Ganz am Ende die vollständige Prüfung auf Auffälligkeiten: Sie sieht auch die Arten an,
 * die der häufige Lauf überspringt, und die hängen an den Ablesungen und der Hochrechnung.
 */
#[AsSchedule('maintenance')]
final class MaintenanceSchedule implements ScheduleProviderInterface
{
    /** Nachts, wenn der Vortag abgeschlossen ist. Alle Zeiten in UTC, so läuft der Kern. */
    public const string AGGREGATION_AT = '02:15';

    /** Anderthalb Stunden später: so viel Zeit darf die Verdichtung brauchen. */
    public const string PRUNE_AT = '03:45';

    /** Danach, wenn die Nacht ohnehin ruhig ist. */
    public const string FORECAST_AT = '04:30';

    /**
     * Vor der Hochrechnung: Sie liest die Heizgradtage, die dieser Lauf beibringt.
     *
     * Kurz nach Mitternacht UTC — dann liegt der Vortag beim Wetterdienst vollständig vor.
     */
    public const string WEATHER_AT = '01:30';

    /** Zuletzt: Die vollständige Prüfung liest, was die Läufe davor geschrieben haben. */
    public const string ANOMALY_AT = '05:00';

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::every('1 day', new FetchWeather(), from: self::WEATHER_AT))
            ->add(RecurringMessage::every('1 day', new AggregateYesterday(), from: self::AGGREGATION_AT))
            ->add(RecurringMessage::every('1 day', new PruneExpiredMeasurements(), from: self::PRUNE_AT))
            ->add(RecurringMessage::every('1 day', new RecordForecasts(), from: self::FORECAST_AT))
            ->add(RecurringMessage::every('1 day', new ScanAnomalies(liveOnly: false), from: self::ANOMALY_AT));
    }
}
