<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Wer diese Installation betreibt.
 *
 * Die Angaben kommen aus den Einstellungen und nicht aus dem Quelltext. Diese Anwendung
 * wird als offener Quelltext ausgeliefert; eine mitgelieferte Anschrift trüge jeder
 * Fremdnutzer als seine eigene aus.
 *
 * Ohne Namen gibt es kein Impressum. Ein halb gefülltes Impressum ist schlechter als
 * keines: Es sieht aus wie eine Angabe und ist keine.
 */
final readonly class LegalOperator
{
    public function __construct(
        public string $name = '',
        public string $company = '',
        public string $street = '',
        public string $postalCode = '',
        public string $city = '',
        public string $email = '',
    ) {
    }

    /**
     * Ob überhaupt ein Betreiber eingetragen ist.
     */
    public function isKnown(): bool
    {
        return '' !== $this->name;
    }

    /**
     * Ob die Angaben für ein Impressum reichen — Name, Anschrift und ein Weg zur
     * Kontaktaufnahme.
     */
    public function isComplete(): bool
    {
        return $this->isKnown()
            && '' !== $this->street
            && '' !== $this->postalCode
            && '' !== $this->city
            && '' !== $this->email;
    }

    /**
     * Die Zeilen der Anschrift, ohne die leeren.
     *
     * @return list<string>
     */
    public function addressLines(): array
    {
        $place = trim($this->postalCode.' '.$this->city);

        return array_values(array_filter(
            [$this->company, $this->name, $this->street, $place],
            static fn (string $line): bool => '' !== $line,
        ));
    }
}
