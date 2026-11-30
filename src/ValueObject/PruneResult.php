<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Property;

/**
 * Was ein Löschlauf getan hat — oder warum er es nicht getan hat.
 *
 * Die Weigerung ist ein Ergebnis, kein Fehler. Sie sagt, dass die Verdichtung für den
 * Zeitraum fehlt; wer sie nachholt, kann danach löschen. Eine Ausnahme an dieser Stelle
 * ließe den Aufrufer im Unklaren darüber, ob etwas kaputt ist oder etwas fehlt.
 *
 * Die Meldung steht als Übersetzungsschlüssel darin und nicht als fertiger Satz: Wer das
 * Ergebnis anzeigt, entscheidet über die Sprache, nicht wer es erzeugt.
 */
final readonly class PruneResult
{
    public const string NOT_AGGREGATED = 'prune.not_aggregated';
    public const string DRY_RUN = 'prune.dry_run';
    public const string DONE = 'prune.done';
    public const string UNLIMITED = 'prune.unlimited';
    public const string NOTHING_EXPIRED = 'prune.nothing_expired';

    private function __construct(
        public Property $property,
        public bool $successful,
        public string $note,
        public ?\DateTimeImmutable $cutoff = null,
        public int $candidates = 0,
        public int $deleted = 0,
        public int $missingDays = 0,
    ) {
    }

    public static function done(Property $property, \DateTimeImmutable $cutoff, int $candidates, int $deleted): self
    {
        return new self($property, true, self::DONE, $cutoff, $candidates, $deleted);
    }

    /**
     * Der Probelauf: Er nennt die Zahl und rührt nichts an.
     */
    public static function planned(Property $property, \DateTimeImmutable $cutoff, int $candidates): self
    {
        return new self($property, true, self::DRY_RUN, $cutoff, $candidates);
    }

    public static function refused(Property $property, \DateTimeImmutable $cutoff, int $missingDays): self
    {
        return new self($property, false, self::NOT_AGGREGATED, $cutoff, missingDays: $missingDays);
    }

    public static function nothingToDo(Property $property, string $note): self
    {
        return new self($property, true, $note);
    }

    /**
     * Die Zahl, die in die Meldung gehört: die geplante beim Probelauf, sonst die
     * gelöschte. Beide in einer Meldung zu nennen, hieße den Leser rechnen zu lassen.
     */
    public function reportedCount(): int
    {
        return match ($this->note) {
            self::DRY_RUN => $this->candidates,
            self::NOT_AGGREGATED => $this->missingDays,
            default => $this->deleted,
        };
    }
}
