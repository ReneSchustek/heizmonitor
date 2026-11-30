<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\ExportFormat;
use App\Enum\ExportSubject;

/**
 * Was ausgegeben werden soll: Gegenstand, Form und Umfang.
 *
 * Der Umfang grenzt die Menge ein: Zeitraum, Raum, Gerät und Periode sind einzeln wählbar. Eine
 * Messreihe über zwei Jahre hat Millionen Zeilen, und ohne Einschränkung entstünde eine Datei,
 * die niemand öffnet.
 *
 * Das Ende ist ausschließend, wie überall in dieser Anwendung.
 */
final readonly class ExportRequest
{
    public function __construct(
        public ExportSubject $subject,
        public ExportFormat $format,
        public int $property,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
        public ?int $room = null,
        public ?int $device = null,
        public ?int $period = null,
    ) {
    }

    /**
     * Der Dateiname, unter dem der Export erscheint.
     *
     * Er nennt Gegenstand und Zeitpunkt: Drei Dateien namens „export.csv" im
     * Download-Ordner lassen sich nicht auseinanderhalten.
     */
    public function fileName(\DateTimeImmutable $moment): string
    {
        return \sprintf('%s-%s.%s', $this->subject->value, $moment->format('Y-m-d-His'), $this->format->extension());
    }

    /**
     * Die Angaben für das Protokoll und die Beschreibung — ohne Interna.
     *
     * @return array<string, string|int|null>
     */
    public function toArray(): array
    {
        return [
            'subject' => $this->subject->value,
            'format' => $this->format->value,
            'property' => $this->property,
            'from' => $this->from?->format(\DATE_ATOM),
            'until' => $this->until?->format(\DATE_ATOM),
            'room' => $this->room,
            'device' => $this->device,
            'period' => $this->period,
        ];
    }

    /**
     * Der Auftrag aus seiner abgelegten Form.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            ExportSubject::from((string) ($data['subject'] ?? ExportSubject::Measurements->value)),
            ExportFormat::from((string) ($data['format'] ?? ExportFormat::Csv->value)),
            (int) ($data['property'] ?? 0),
            self::momentOf($data['from'] ?? null),
            self::momentOf($data['until'] ?? null),
            self::identifierOf($data['room'] ?? null),
            self::identifierOf($data['device'] ?? null),
            self::identifierOf($data['period'] ?? null),
        );
    }

    private static function momentOf(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        $moment = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $value);

        return false === $moment ? null : $moment;
    }

    private static function identifierOf(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
