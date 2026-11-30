<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Automation;
use App\Service\Automation\TimeTrigger;
use App\ValueObject\AutomationVerdict;
use App\ValueObject\DryRunReport;
use Symfony\Component\Clock\ClockInterface;

/**
 * Zeigt, was passieren würde — ohne es zu tun.
 *
 * Die wichtigste Sicherung gegen eine Automation, die das Falsche tut. Wer sie nur im
 * Ernstfall erprobt, macht das erste Auslösen zum Experiment, und zwar mit der Heizung
 * einer bewohnten Wohnung.
 *
 * Derselbe Weg wie im Ernstfall. Auslöser, Bedingungen und Aktionspläne entstehen aus
 * derselben Auswertung; nur das Ausführen bleibt aus. Zwei getrennte Wege ergäben eine
 * Vorschau, die etwas anderes zeigt, als danach geschieht.
 *
 * Der Blick zurück ist die zweite Hälfte. Eine Automation, die letzte Woche vierzigmal
 * geschaltet hätte, ist falsch gebaut — und das sieht man erst, wenn man sie gegen die
 * Vergangenheit laufen lässt.
 */
final readonly class AutomationDryRun
{
    /** In diesem Raster wird die Vergangenheit abgeschritten, in Minuten. */
    private const int STEP = TimeTrigger::WINDOW;

    /**
     * So viele Tage weit reicht der Blick zurück höchstens.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int MAX_DAYS = 14;

    public function __construct(
        private AutomationInputFactory $inputs,
        private AutomationEvaluator $evaluator,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Was jetzt geschähe.
     */
    public function now(Automation $automation): AutomationVerdict
    {
        return $this->evaluator->evaluate($automation, $this->inputs->for($automation->getProperty()));
    }

    /**
     * Wie oft die Automation in den zurückliegenden Tagen ausgelöst hätte.
     *
     * Die Zahl ist eine Schätzung und sagt das. Gerechnet wird gegen den heutigen
     * Zustand der Räume und Geräte — die Messreihe von damals steht nicht in derselben Form
     * zur Verfügung. Das Raster ist so breit wie das Fenster der zeitgebundenen Auslöser;
     * gezählt wird jedes Eintreten, wie im echten Lauf.
     */
    public function looking(Automation $automation, int $days): DryRunReport
    {
        $span = min(self::MAX_DAYS, max(1, $days));
        $property = $automation->getProperty();
        // In der Zone des Objekts, weil das Raster unten jeden Schritt als Ortszeit auswertet.
        $until = $this->clock->now()->setTimezone(new \DateTimeZone($property->getTimezone()));
        $from = $until->modify(\sprintf('-%d days', $span));

        // Eine Abfragerunde und kein Schritt: Viertausend Runden zur Datenbank für eine Zahl
        // wären die falsche Rechnung.
        $base = $this->inputs->for($property, $from);
        $sun = [];
        $hits = 0;
        $steps = 0;
        $wasActing = false;

        // Die Schritte in UTC: In Ortszeit überspringt PHP die wiederholte Stunde im Herbst.
        $utc = new \DateTimeZone('UTC');

        for ($step = $from->setTimezone($utc); $step < $until; $step = $step->modify(\sprintf('+%d minutes', self::STEP))) {
            $cursor = $step->setTimezone($from->getTimezone());
            $day = $cursor->format('Y-m-d');
            $sun[$day] ??= $this->inputs->sunTimes($property, $cursor);
            ++$steps;

            [$sunrise, $sunset] = $sun[$day];

            $acting = $this->evaluator->evaluate($automation, $base->at($cursor, $sunrise, $sunset))->acts();

            // Gezählt wird das Eintreten, wie im echten Lauf; ein anhaltender Zustand zählt einmal.
            if ($acting && !$wasActing) {
                ++$hits;
            }

            $wasActing = $acting;
        }

        return new DryRunReport($from, $until, $span, $steps, $hits);
    }
}
