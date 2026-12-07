<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\User;
use App\Enum\BillingField;
use App\Enum\BillingValueState;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingDocumentValueRepository;
use App\ValueObject\ImportSummary;
use App\ValueObject\ReviewPage;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Prüfung der erkannten Werte — bestätigen, korrigieren, verwerfen, nachtragen.
 *
 * Eine Korrektur ergänzt, sie ersetzt nicht. Der erkannte Wert und der Text, in dem er
 * stand, bleiben stehen; daneben tritt, was jemand stattdessen für richtig hält. Beides
 * nebeneinander ist der ganze Sinn der Übung: Sonst wäre nach zwei Jahren nicht mehr zu
 * sagen, ob eine Zahl auf der Abrechnung steht oder jemand sie eingetragen hat.
 *
 * Was sich nicht deuten lässt, wird nicht angenommen. Ein Datum im Geldfeld fiele sonst
 * erst bei der Übernahme auf — dann, wenn niemand mehr auf das Original schaut.
 */
final readonly class BillingDocumentReview
{
    /** Nach der Übernahme tragen die Werte die Posten; sie ändern sich nicht mehr. */
    private const string LOCKED = 'billing.document.refused.adopted';

    public function __construct(
        private BillingDocumentRepository $documents,
        private BillingDocumentValueRepository $values,
        private BillingDocumentStore $store,
        private GermanNotation $notation,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn er bestätigt ist
     */
    public function confirm(BillingDocumentValue $value): ?string
    {
        if ($value->getDocument()->isAdopted()) {
            return self::LOCKED;
        }

        $value->confirm();
        $this->values->save($value);

        return null;
    }

    /**
     * Trägt einen abweichenden Wert ein.
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn die Korrektur steht
     */
    public function correct(BillingDocumentValue $value, string $input, ?User $user): ?string
    {
        if ($value->getDocument()->isAdopted()) {
            return self::LOCKED;
        }

        $interpreted = $this->notation->interpret($input, $value->getField()->kind());

        if (null === $interpreted) {
            return 'billing.document.value.unreadable';
        }

        $value->correct($interpreted, $this->clock->now(), $user);
        $this->values->save($value);

        return null;
    }

    /**
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn er verworfen ist
     */
    public function discard(BillingDocumentValue $value): ?string
    {
        if ($value->getDocument()->isAdopted()) {
            return self::LOCKED;
        }

        $value->discard();
        $this->values->save($value);

        return null;
    }

    /**
     * Trägt eine Angabe nach, die im Dokument nicht gefunden wurde.
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn sie steht
     */
    public function add(BillingDocument $document, BillingField $field, string $input, ?User $user): ?string
    {
        if ($document->isAdopted()) {
            return self::LOCKED;
        }

        $interpreted = $this->notation->interpret($input, $field->kind());

        if (null === $interpreted) {
            return 'billing.document.value.unreadable';
        }

        $value = BillingDocumentValue::added(
            $document,
            $field,
            $this->values->nextSequence($document),
            $interpreted,
            $this->clock->now(),
            $user,
        );

        $document->addValue($value);
        $this->values->save($value);

        return null;
    }

    /**
     * Verwirft das ganze Dokument.
     *
     * Das Original bleibt archiviert und lässt sich erneut auswerten — verworfen heißt
     * „gilt nicht", nicht „ist weg". Ein übernommenes Dokument dagegen bleibt, wie es ist:
     * An ihm hängen Posten, die sonst ihre Fundstelle verlören.
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn es verworfen ist
     */
    public function reject(BillingDocument $document): ?string
    {
        if ($document->isAdopted()) {
            return 'billing.document.refused.adopted';
        }

        $document->reject();
        $this->documents->save($document);

        return null;
    }

    /**
     * Entfernt ein Dokument samt Original.
     *
     * Ein übernommenes Dokument bleibt. An ihm hängen Posten, die sonst ihre Fundstelle
     * verlören — und ein Beleg, den man nicht aufschlagen kann, ist keiner.
     *
     * Alles andere darf verschwinden. Eine versehentlich hochgeladene Datei nennt Namen,
     * Anschrift und Verbrauch eines Haushalts; sie für immer liegen zu lassen, weil die
     * Anwendung keinen Weg zum Entfernen kennt, wäre die schlechtere Auskunft.
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn es entfernt ist
     */
    public function remove(BillingDocument $document): ?string
    {
        if ($document->isAdopted()) {
            return 'billing.document.refused.adopted_removal';
        }

        $this->store->discard($document);
        $this->documents->remove($document);

        return null;
    }

    /**
     * Der Stand der Prüfung.
     */
    public function summaryOf(BillingDocument $document): ImportSummary
    {
        $counts = [
            BillingValueState::Detected->value => 0,
            BillingValueState::Confirmed->value => 0,
            BillingValueState::Corrected->value => 0,
            BillingValueState::Discarded->value => 0,
        ];

        foreach ($document->getValues() as $value) {
            ++$counts[$value->getState()->value];
        }

        return new ImportSummary(
            $counts[BillingValueState::Detected->value],
            $counts[BillingValueState::Confirmed->value],
            $counts[BillingValueState::Corrected->value],
            $counts[BillingValueState::Discarded->value],
            $this->missingIn($document),
        );
    }

    /**
     * Die Pflichtangaben, die weder erkannt noch nachgetragen wurden.
     *
     * Sie bleiben leer und werden hervorgehoben. Sie aus anderen Werten herzuleiten oder
     * aus dem Vorjahr zu übernehmen wäre eine Behauptung — „nicht erkannt" ist dagegen eine
     * Auskunft.
     *
     * @return list<BillingField>
     */
    public function missingIn(BillingDocument $document): array
    {
        $missing = [];

        foreach (BillingField::required() as $field) {
            if (!$this->hasAnswerFor($document, $field)) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /**
     * Die Angaben des Dokuments, nach Seiten geordnet — so, wie die Maske sie zeigt.
     *
     * @return list<ReviewPage>
     */
    public function pagesOf(BillingDocument $document): array
    {
        $byPage = [];
        $added = [];

        foreach ($document->getValues() as $value) {
            $page = $value->getPage();

            if (null === $page) {
                $added[] = $value;

                continue;
            }

            $byPage[$page][] = $value;
        }

        ksort($byPage);

        $pages = [];

        foreach ($byPage as $page => $values) {
            $pages[] = new ReviewPage($page, $values);
        }

        if ([] !== $added) {
            $pages[] = new ReviewPage(null, $added);
        }

        return $pages;
    }

    /**
     * Ob für dieses Feld eine gültige Angabe vorliegt — erkannt und offen zählt bereits,
     * verworfen nicht.
     */
    private function hasAnswerFor(BillingDocument $document, BillingField $field): bool
    {
        foreach ($document->getValues() as $value) {
            if ($value->getField() === $field && BillingValueState::Discarded !== $value->getState()) {
                return true;
            }
        }

        return false;
    }
}
