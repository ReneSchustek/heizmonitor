<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was ein Aufruf der Schnittstelle einschränken will.
 *
 * Was sich nicht lesen lässt, wird weggelassen und nicht abgewiesen. Ein unbrauchbares
 * Datum in der Adresszeile soll die ganze Reihe liefern und keine Fehlerseite — dieselbe
 * Haltung wie bei der Zeitraumauswahl der Oberfläche.
 *
 * Die Zahl der Einträge hat eine Obergrenze, die der Aufrufer nicht anheben kann. Ohne
 * sie holte ein einziger Aufruf die ganze Messreihe und der Zeiger wäre eine Zierde.
 */
final readonly class ApiFilter
{
    /**
     * So viele Einträge liefert eine Seite, wenn nichts anderes gefragt ist.
     *
     * Vorgabe, je Aufruf einstellbar.
     */
    public const int DEFAULT_LIMIT = 100;

    /** Mehr gibt es auf Nachfrage nicht. Gewählter Richtwert, nicht gemessen. */
    public const int MAXIMUM_LIMIT = 500;

    /** Die angenommenen Schreibweisen eines Zeitpunkts: mit Versatz oder in UTC mit `Z`. */
    private const array MOMENT_FORMATS = ['!Y-m-d\TH:i:sP', '!Y-m-d\TH:i:s\Z'];

    public function __construct(
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
        public ?int $room = null,
        public ?int $device = null,
        public ?string $metric = null,
        public ?int $property = null,
        public int $limit = self::DEFAULT_LIMIT,
        public ?ApiCursor $cursor = null,
    ) {
    }

    /**
     * Der Filter aus den Abfrageparametern.
     *
     * @param array<string, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        return new self(
            self::momentOf($query['from'] ?? null),
            self::momentOf($query['until'] ?? null),
            self::identifierOf($query['room'] ?? null),
            self::identifierOf($query['device'] ?? null),
            \is_string($query['metric'] ?? null) && '' !== $query['metric'] ? $query['metric'] : null,
            self::identifierOf($query['property'] ?? null),
            self::limitOf($query['limit'] ?? null),
            ApiCursor::decode(\is_string($query['cursor'] ?? null) ? $query['cursor'] : null),
        );
    }

    /**
     * Derselbe Filter, aber ab diesem Zeiger.
     */
    public function from(?ApiCursor $cursor): self
    {
        return new self($this->from, $this->until, $this->room, $this->device, $this->metric, $this->property, $this->limit, $cursor);
    }

    /**
     * Ein Zeitpunkt nach ISO 8601 mit Versatz oder `Z` — oder nichts.
     *
     * Streng gelesen. Der Konstruktor von `DateTimeImmutable` nähme auch „now" oder
     * „+10 years" an; ein Aufrufer der Schnittstelle bestimmte damit Zeiträume, die niemand
     * dokumentiert hat. Ein Datum mit Überlauf wie der 31. Februar gilt ebenso als unlesbar.
     *
     * In UTC gehoben. Danach steht überall dieselbe Zeitzone.
     */
    private static function momentOf(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        foreach (self::MOMENT_FORMATS as $format) {
            $moment = \DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('UTC'));

            if (false !== $moment && false === \DateTimeImmutable::getLastErrors()) {
                return $moment->setTimezone(new \DateTimeZone('UTC'));
            }
        }

        return null;
    }

    private static function identifierOf(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function limitOf(mixed $value): int
    {
        if (!is_numeric($value)) {
            return self::DEFAULT_LIMIT;
        }

        return max(1, min(self::MAXIMUM_LIMIT, (int) $value));
    }
}
