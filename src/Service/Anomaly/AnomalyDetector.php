<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Eine Regel, die eine Auffälligkeit erkennt.
 *
 * Sie beobachtet, sie diagnostiziert nicht. „Bad wurde von 08:12 bis 12:40 durchgehend
 * beheizt" ist eine Beobachtung. „Fenster steht offen" wäre eine Diagnose — es sei denn, ein
 * Fensterkontakt meldet es tatsächlich.
 *
 * Sie ist zurückhaltend. Ein Regelwerk, das täglich zwanzig Hinweise erzeugt, wird nach
 * einer Woche übersehen, und dann fällt auch der eine wichtige durch. Im Zweifel schweigt
 * eine Regel.
 *
 * Ohne Datenbank prüfbar. Sie bekommt ihre Eingaben als Wertobjekt und gibt Beobachtungen
 * zurück; ob daraus ein neuer Datensatz wird oder ein bestehender fortgeschrieben, entscheidet
 * der Prüflauf.
 */
#[AutoconfigureTag('app.anomaly_detector')]
interface AnomalyDetector
{
    /**
     * Die Art, die diese Regel erkennt. Sie steht in den Einstellungen und in der Übersicht.
     */
    public function kind(): AnomalyKind;

    /**
     * @return list<AnomalyObservation> je Gegenstand höchstens eine Beobachtung
     */
    public function detect(AnomalyInput $input): array;
}
