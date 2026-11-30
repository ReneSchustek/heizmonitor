<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Zeiger, an dem eine Blätterung weitergeht.
 *
 * Zeiger statt Versatz. `OFFSET 900000` lässt die Datenbank neunhunderttausend Zeilen
 * lesen und wegwerfen; bei einer Messreihe über Jahre ist das unbrauchbar. Ein Zeiger sagt
 * „hinter diesem Eintrag weiter" und trifft den Index.
 *
 * Und er ist stabil. Kommen während der Blätterung neue Werte hinzu, verschiebt ein
 * Versatz die ganze Folge: Der Aufrufer sieht Einträge doppelt oder gar nicht. Ein Zeiger
 * kennt diese Verschiebung nicht.
 *
 * Der Wert ist undurchsichtig, aber nicht geheim. Wer ihn zerlegt, findet einen
 * Zeitpunkt und eine Kennung — beides steht ohnehin in der Antwort. Undurchsichtig ist er,
 * damit sich niemand darauf verlässt und die Form sich später ändern kann.
 */
final readonly class ApiCursor
{
    private function __construct(
        public ?\DateTimeImmutable $moment,
        public int $id,
    ) {
    }

    /**
     * Ein Zeiger für eine Folge, die nach ihrer Kennung geordnet ist.
     */
    public static function afterId(int $id): self
    {
        return new self(null, $id);
    }

    /**
     * Ein Zeiger für eine Folge, die nach einem Zeitpunkt und dann nach der Kennung
     * geordnet ist. Ohne die Kennung stünden zwei Werte derselben Sekunde beliebig.
     */
    public static function after(\DateTimeImmutable $moment, int $id): self
    {
        return new self($moment, $id);
    }

    /**
     * Der Zeiger aus der Adresszeile — oder nichts.
     *
     * Was sich nicht lesen lässt, ist kein Fehler, sondern der Anfang. Ein Zeiger aus
     * einem alten Lesezeichen soll etwas liefern und keine Fehlerseite.
     */
    public static function decode(?string $raw): ?self
    {
        if (null === $raw || '' === $raw) {
            return null;
        }

        $json = base64_decode(strtr($raw, '-_', '+/'), true);

        if (false === $json) {
            return null;
        }

        try {
            // Ein Zeiger besteht aus zwei flachen Feldern; tiefer Verschachteltes ist keiner.
            $data = json_decode($json, true, 4, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!\is_array($data) || !isset($data['i']) || !is_numeric($data['i'])) {
            return null;
        }

        $moment = \is_string($data['t'] ?? null) ? \DateTimeImmutable::createFromFormat(\DATE_ATOM, $data['t']) : false;

        return new self(false === $moment ? null : $moment, (int) $data['i']);
    }

    public function encode(): string
    {
        $data = ['i' => $this->id];

        if ($this->moment instanceof \DateTimeImmutable) {
            $data['t'] = $this->moment->format(\DATE_ATOM);
        }

        return rtrim(strtr(base64_encode(json_encode($data, \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
