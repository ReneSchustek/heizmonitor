<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Stellschrauben der Heizintervall-Erkennung.
 *
 * Sie stehen als Einstellungen und nicht als Konstanten im Verfahren: Ein Stellantrieb, der
 * schon bei fünf Prozent Öffnung Wärme durchlässt, und einer, der erst bei zwanzig anfängt,
 * sind beide üblich. Wer die Schwelle nicht ändern kann, bekommt für sein Haus falsche
 * Intervalle und merkt es nie.
 *
 * Die Vorgaben der Parameter sind die Werte aus `config/packages/app_settings.yaml`; dort steht
 * auch der Grund je Wert.
 */
final readonly class DetectionOptions
{
    public function __construct(
        /** Ab dieser Ventilöffnung in Prozent gilt der Heizkörper als heizend. */
        public float $valveThreshold = 10.0,

        /**
         * Um so viel Kelvin muss die gemessene Temperatur unter dem Sollwert liegen, bevor
         * die dritte Stufe ein Heizen annimmt. Ohne diesen Abstand wäre jede Schwankung um
         * den Sollwert ein Intervall.
         */
        public float $hysteresis = 0.3,

        /** Kürzere Intervalle werden verworfen: Ein Ausschlag ist kein Heizvorgang. */
        public int $minimumSeconds = 600,

        /**
         * Ab dieser Lücke zwischen zwei Messpunkten endet ein laufendes Intervall mit dem
         * Vermerk „unterbrochen". Ein durchgehendes Intervall über eine achtstündige Lücke
         * wäre eine Behauptung über eine Zeit, für die keine Werte vorliegen.
         */
        public int $gapSeconds = 1800,
    ) {
    }
}
