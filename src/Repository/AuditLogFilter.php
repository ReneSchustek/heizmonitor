<?php

declare(strict_types=1);

namespace App\Repository;

use Symfony\Component\HttpFoundation\Request;

/**
 * Die Einschränkung, mit der das Protokoll gelesen wird.
 *
 * Ein eigenes Objekt statt vier Parameter: Die Einschränkung wandert vom Controller in die
 * Abfrage, in die Seitenzahl und in die Vorlage — als Bündel bleibt sie unterwegs
 * beisammen, und eine neue Einschränkung ändert nicht vier Unterschriften.
 */
final readonly class AuditLogFilter
{
    public function __construct(
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
        public ?string $actor = null,
        public ?string $subjectType = null,
    ) {
    }

    /**
     * Liest die Einschränkung aus der Adresse. Was nicht als Datum lesbar ist, gilt als
     * nicht gesetzt — ein Filter ist kein Formular, und eine Fehlermeldung über eine
     * verunglückte Adresszeile hilft niemandem weiter. Ein Tag ist der Tag in der Zeitzone, in
     * der die Einträge auch angezeigt werden.
     */
    public static function fromRequest(Request $request, \DateTimeZone $zone): self
    {
        return new self(
            self::date($request->query->getString('von'), $zone),
            self::endOfDay(self::date($request->query->getString('bis'), $zone)),
            self::text($request->query->getString('konto')),
            self::text($request->query->getString('art')),
        );
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'von' => $this->from?->format('Y-m-d') ?? '',
            'bis' => $this->until?->format('Y-m-d') ?? '',
            'konto' => $this->actor ?? '',
            'art' => $this->subjectType ?? '',
        ], static fn (string $value): bool => '' !== $value);
    }

    public function isEmpty(): bool
    {
        return [] === $this->toQuery();
    }

    private static function date(string $value, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if ('' === $value) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);

        return false === $date ? null : $date;
    }

    /**
     * Ein Tag im Filter meint den ganzen Tag. Ohne diese Verschiebung fiele jeder Eintrag
     * des gewählten Endtages heraus, weil er nach dessen Mitternacht liegt.
     */
    private static function endOfDay(?\DateTimeImmutable $date): ?\DateTimeImmutable
    {
        return $date?->setTime(23, 59, 59);
    }

    private static function text(string $value): ?string
    {
        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
