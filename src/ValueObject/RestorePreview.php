<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was beim Einspielen einer Sicherung geschähe — vor dem Einspielen.
 *
 * Ohne Vorschau ist eine Wiederherstellung ein Sprung ins Dunkle. Wer eine Datei
 * einspielt, überschreibt alles; er muss vorher sehen, was darin ist und was er verliert.
 *
 * Die Absage steht mit ihrem Grund da. „Passt nicht" ist keine Auskunft; „aus einer
 * neueren Fassung" ist eine.
 */
final readonly class RestorePreview
{
    /**
     * @param ?BackupManifest      $manifest die Beschreibung der Sicherung, wenn lesbar
     * @param array<string, int>   $current  die heutigen Datensatzzahlen je Tabelle
     * @param ?string              $refusal  Übersetzungsschlüssel, warum nicht eingespielt wird
     */
    private function __construct(
        public ?BackupManifest $manifest,
        public array $current = [],
        public ?string $refusal = null,
    ) {
    }

    /**
     * @param array<string, int> $current
     */
    public static function of(BackupManifest $manifest, array $current): self
    {
        return new self($manifest, $current);
    }

    public static function refused(string $reason, ?BackupManifest $manifest = null): self
    {
        return new self($manifest, [], $reason);
    }

    public function isPossible(): bool
    {
        return null === $this->refusal;
    }

    /**
     * Je Tabelle: was heute darin steht und was danach darin stünde.
     *
     * Beide Zahlen nebeneinander. Eine Sicherung mit weniger Zeilen ist nicht falsch —
     * sie ist älter. Wer nur die eine Zahl sieht, merkt das nicht.
     *
     * @return list<array{table: string, current: int, restored: int}>
     */
    public function rows(): array
    {
        if (!$this->manifest instanceof BackupManifest) {
            return [];
        }

        $tables = array_unique([...array_keys($this->current), ...array_keys($this->manifest->counts)]);
        sort($tables);

        return array_map(fn (string $table): array => [
            'table' => $table,
            'current' => $this->current[$table] ?? 0,
            'restored' => $this->manifest->counts[$table] ?? 0,
        ], $tables);
    }

    /**
     * Die Tabellen, die nach dem Einspielen weniger Zeilen hätten als heute.
     *
     * Eine Sicherung ohne Messwerte leert die Messreihe. Das steht in der Tabelle darüber
     * als Zahl; hier steht es als Warnung, weil eine Zahl in einer langen Liste überlesen wird.
     *
     * @return list<string>
     */
    public function losses(): array
    {
        return array_values(array_map(
            static fn (array $row): string => $row['table'],
            array_filter($this->rows(), static fn (array $row): bool => $row['restored'] < $row['current']),
        ));
    }
}
