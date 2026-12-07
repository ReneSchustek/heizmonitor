<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie schwer ein Befund wiegt — in der Abrechnungsprüfung wie bei den Auffälligkeiten.
 *
 * Eine Skala für die ganze Anwendung. Zwei Skalen mit denselben fünf Stufen wären zwei
 * Stellen, an denen jemand eine Stufe ergänzt und die andere vergisst; und ein Benutzer
 * müsste zweimal lernen, was „auffällig" bedeutet.
 *
 * Der Grad sagt etwas über die Beobachtung, nicht über ihre Ursache. „Kritisch" heißt:
 * Hier passt etwas nicht zusammen, das zusammenpassen müsste. Es heißt nicht, dass jemand
 * einen Fehler gemacht hat — das festzustellen ist nicht Sache eines Programms.
 *
 * Fünf Stufen und nicht drei. Ohne die unteren Stufen landet jeder Hinweis bei
 * „auffällig", und eine Liste, in der alles auffällig ist, wird nicht gelesen.
 */
enum FindingSeverity: string
{
    /** Geprüft und in Ordnung. */
    case Normal = 'normal';

    /** Eine Angabe zur Einordnung, kein Befund. */
    case Info = 'info';

    /** Etwas fehlt oder ließ sich nicht prüfen. */
    case Notice = 'notice';

    /** Die Zahlen weichen weiter voneinander ab, als eine Rundung erklärt. */
    case Remarkable = 'remarkable';

    /** Zwei Zahlen widersprechen sich, die dieselbe Größe meinen. */
    case Critical = 'critical';

    public function label(): string
    {
        return 'severity.'.$this->value;
    }

    /**
     * Die Bezeichnung bei Auffälligkeiten.
     *
     * „Nicht prüfbar" und „widersprüchlich" beschreiben einen Abrechnungsbefund, nicht eine
     * schwache Batterie oder ein Gerät, das sich nicht meldet.
     */
    public function anomalyLabel(): string
    {
        return 'anomaly.severity.'.$this->value;
    }

    /**
     * Der Ton der Anzeige — ein Abzeichen und nicht nur eine Farbe.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Normal => 'ok',
            self::Info, self::Notice => 'neutral',
            self::Remarkable => 'warn',
            self::Critical => 'error',
        };
    }

    /**
     * Ob dieser Grad als Befund zählt.
     *
     * Was in Ordnung ist, wird gezählt und nicht aufgeführt: Eine Liste, die jede bestandene
     * Prüfung einzeln nennt, versteckt die drei, auf die es ankommt.
     */
    public function isFinding(): bool
    {
        return self::Normal !== $this;
    }

    /**
     * Die Grade von schwer nach leicht — die Reihenfolge des Berichts.
     *
     * @return list<self>
     */
    public static function byWeight(): array
    {
        return [self::Critical, self::Remarkable, self::Notice, self::Info, self::Normal];
    }
}
