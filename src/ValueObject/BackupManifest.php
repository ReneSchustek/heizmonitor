<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Die Beschreibungsdatei einer Sicherung.
 *
 * Eine Sicherung ohne Beschreibung ist ein Haufen Bytes. Wer sie in einem Jahr findet,
 * muss ihr ansehen können, wann sie entstand, was darin ist und ob sie noch zur Anwendung
 * passt — ohne sie einzuspielen.
 *
 * Die Datensatzzahlen sind die Probe. Nach dem Wiederherstellen lässt sich abzählen, ob
 * angekommen ist, was hineinging. Eine Sicherung, deren Wiederherstellung nie geprüft wurde,
 * ist keine.
 *
 * Sie sagt ausdrücklich, was nicht darin ist. Zugangsdaten liegen verschlüsselt, und der
 * Schlüssel dazu ist nicht Teil der Sicherung — wer das nicht weiß, hält sie für vollständig
 * und steht nach einem Rechnerwechsel ohne Verbindungen da.
 */
final readonly class BackupManifest
{
    /** Der Vermerk über das, was fehlt. Er steht in jeder Beschreibungsdatei. */
    public const string SECRET_NOTE = 'Zugangsdaten liegen verschlüsselt vor. Der Schlüssel dazu ist nicht Teil dieser Sicherung; ohne ihn bleiben sie unlesbar.';

    /**
     * @param array<string, int>    $counts     Datensatzzahlen je Tabelle
     * @param array<string, string> $checksums  Prüfsumme je Datei im Archiv
     * @param list<string>          $migrations die ausgeführten Wanderungen, älteste zuerst
     */
    public function __construct(
        public \DateTimeImmutable $createdAt,
        public string $scope,
        public string $version,
        public array $migrations,
        public array $counts,
        public array $checksums,
        public int $documents,
        public string $note = self::SECRET_NOTE,
    ) {
    }

    /**
     * Der Schemastand: die jüngste ausgeführte Wanderung.
     *
     * Sie entscheidet über die Verträglichkeit — nicht die Fassungsnummer. Ein Abzug aus
     * einem Schema, das diese Anwendung nicht kennt, lässt sich nicht einspielen.
     */
    public function schema(): string
    {
        return $this->migrations[\count($this->migrations) - 1] ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'createdAt' => $this->createdAt->format(\DATE_ATOM),
            'scope' => $this->scope,
            'version' => $this->version,
            'schema' => $this->schema(),
            'migrations' => $this->migrations,
            'counts' => $this->counts,
            'checksums' => $this->checksums,
            'documents' => $this->documents,
            'note' => $this->note,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $createdAt = \DateTimeImmutable::createFromFormat(\DATE_ATOM, (string) ($data['createdAt'] ?? ''));

        return new self(
            false === $createdAt ? self::epoch() : $createdAt,
            (string) ($data['scope'] ?? ''),
            (string) ($data['version'] ?? ''),
            self::stringsOf($data['migrations'] ?? []),
            self::countsOf($data['counts'] ?? []),
            self::mapOf($data['checksums'] ?? []),
            (int) ($data['documents'] ?? 0),
            (string) ($data['note'] ?? self::SECRET_NOTE),
        );
    }

    /**
     * Der Anfang der Zeitrechnung — für eine Beschreibung ohne lesbaren Zeitpunkt.
     *
     * Sie kommt aus einer Datei und ist damit Eingabe: Was nicht lesbar ist, wird zu einem
     * offensichtlich falschen Datum statt zu einer Ausnahme oder zu „jetzt".
     */
    private static function epoch(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('1970-01-01 00:00:00', new \DateTimeZone('UTC'));
    }

    /**
     * @return list<string>
     */
    private static function stringsOf(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        return array_values(array_map(static fn (mixed $entry): string => (string) $entry, $value));
    }

    /**
     * @return array<string, int>
     */
    private static function countsOf(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $counts = [];

        foreach ($value as $table => $count) {
            $counts[(string) $table] = (int) $count;
        }

        return $counts;
    }

    /**
     * @return array<string, string>
     */
    private static function mapOf(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $map = [];

        foreach ($value as $name => $entry) {
            $map[(string) $name] = (string) $entry;
        }

        return $map;
    }
}
