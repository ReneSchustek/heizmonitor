<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Unit;
use App\Entity\User;
use App\Enum\BillingField;
use App\Port\BillingDocumentParserInterface;
use App\Port\Dto\ParsedValue;
use App\Port\Exception\DocumentWithoutTextException;
use App\Port\Exception\IntegrationException;
use App\Repository\BillingDocumentRepository;
use App\ValueObject\ImportOutcome;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Nimmt eine Heizkostenabrechnung auf: archivieren, auswerten, zur Prüfung vorlegen.
 *
 * Es entsteht nichts Wirksames. Am Ende des Vorgangs stehen erkannte Werte und sonst
 * nichts, keine Kosten, keine Zahlung, keine Ablesung. Die Übernahme ist ein eigener
 * Schritt, und zwischen beiden steht ein Mensch.
 *
 * Entweder ganz oder gar nicht. Wird die Datei abgewiesen, bleibt weder ein Datensatz
 * noch eine Datei zurück. Ein aufgenommenes Dokument dagegen bleibt für immer — es ist der
 * Beleg, auf den sich jede spätere Zahl beruft.
 */
#[WithMonologChannel('app')]
final readonly class BillingImportService
{
    public function __construct(
        private BillingDocumentStore $store,
        private BillingDocumentParsers $parsers,
        private DocumentText $text,
        private BillingDocumentRepository $documents,
        private LoggerInterface $logger,
        #[Autowire('%app.billing_document.timeout%')]
        private int $timeout,
        #[Autowire('%app.billing_document.recognition_timeout%')]
        private int $recognitionTimeout,
    ) {
    }

    /**
     * Nimmt die hochgeladenen Dateien als einen Beleg auf und wertet ihn aus.
     *
     * @param list<UploadedFile> $files in der Reihenfolge ihrer Seiten
     */
    public function import(array $files, Unit $unit, ?BillingPeriod $period, ?User $user): ImportOutcome
    {
        $refusal = $this->store->refusalFor($files, $unit);

        if (null !== $refusal) {
            $this->logger->warning('Ein Abrechnungsdokument wurde abgewiesen.', [
                'unit' => $unit->getId(),
                'reason' => $refusal,
            ]);

            return ImportOutcome::refused($refusal);
        }

        try {
            $document = $this->store->archive($files, $unit);
        } catch (FileException $error) {
            $this->logger->error('Ein Abrechnungsdokument ließ sich nicht ablegen.', [
                'unit' => $unit->getId(),
                'error' => $error->getMessage(),
            ]);

            return ImportOutcome::refused('billing.document.refused.storage');
        }

        $document->setPeriod($period);
        $document->setUploadedBy($user);

        return $this->read($document);
    }

    /**
     * Wertet ein bereits archiviertes Dokument (erneut) aus.
     *
     * Ein verworfenes Dokument lässt sich damit noch einmal lesen — etwa, wenn der
     * Auswerter inzwischen einen weiteren Jahrgang kennt. Ein übernommenes nicht: An ihm
     * hängen Posten, denen sonst ihre Fundstelle unter den Füßen weggezogen würde.
     */
    public function reread(BillingDocument $document): ImportOutcome
    {
        if ($document->isAdopted()) {
            return ImportOutcome::refused('billing.document.refused.adopted');
        }

        return $this->read($document);
    }

    private function read(BillingDocument $document): ImportOutcome
    {
        $paths = $this->store->pathsOf($document);

        try {
            // Einmal lesen, dann weiterreichen: Bei neunzehn Aufnahmen wäre ein zweiter
            // Lauf der Texterkennung eine zweite Minutenrechnung.
            $pages = $this->text->of($paths, $this->timeoutFor($paths));
            $parser = $this->parsers->forPages($pages);
        } catch (DocumentWithoutTextException $error) {
            // Vor „unlesbar": Die Datei ist in Ordnung, sie trägt nur keinen Text. Wer
            // stattdessen „verschlüsselt, beschädigt oder zu groß" liest, sucht am
            // falschen Ende.
            return $this->refuse($document, 'billing.document.refused.no_text', $error->getMessage());
        } catch (IntegrationException $error) {
            return $this->refuse($document, 'billing.document.refused.unreadable', $error->getMessage());
        }

        if (!$parser instanceof BillingDocumentParserInterface) {
            return $this->refuse($document, 'billing.document.refused.unknown_vendor');
        }

        try {
            $parsed = $parser->parse($pages);
        } catch (IntegrationException $error) {
            return $this->refuse($document, 'billing.document.refused.unreadable', $error->getMessage());
        }

        // Erst nach dem gelungenen Lesen werden die Werte am Dokument durch die neuen ersetzt.
        // Früher zu räumen hieße, bei einem Fehlschlag ohne Werte dazustehen.
        $document->forgetValues();
        $this->attach($document, $parsed);
        $document->markParsed(
            $parser->name(),
            $this->dateOf($document, BillingField::PeriodStart),
            $this->dateOf($document, BillingField::PeriodEnd),
        );

        $this->documents->save($document);

        $this->logger->info('Ein Abrechnungsdokument wurde ausgewertet.', [
            'document' => $document->getId(),
            'parser' => $parser->name(),
            'values' => \count($document->getValues()),
        ]);

        return ImportOutcome::of($document);
    }

    /**
     * Hängt die erkannten Werte an das Dokument.
     *
     * Ein Wert ohne Seite entsteht nicht. Der Vertrag verlangt die Fundstelle; ein
     * Auswerter, der sie schuldig bleibt, liefert für diese Stelle nichts — gemeldet wird
     * das im Protokoll, damit es auffällt und nicht stillschweigend verschwindet.
     *
     * @param list<ParsedValue> $parsed
     */
    private function attach(BillingDocument $document, array $parsed): void
    {
        $sequence = 0;

        foreach ($parsed as $value) {
            $field = BillingField::tryFrom($value->key);

            if (!$field instanceof BillingField || null === $value->page) {
                $this->logger->warning('Ein erkannter Wert wurde verworfen.', [
                    'document' => $document->getId(),
                    'key' => $value->key,
                    'reason' => $field instanceof BillingField ? 'no_page' : 'unknown_field',
                ]);

                continue;
            }

            $document->addValue(BillingDocumentValue::detected(
                $document,
                $field,
                $sequence++,
                $value->page,
                $value->excerpt ?? $value->value,
                $value->value,
                $value->line,
                $value->unit,
                $value->origin,
            ));
        }
    }

    /**
     * Wie lange das Lesen dauern darf.
     *
     * Eine Texterkennung braucht ein Vielfaches dessen, was ein PDF braucht — und je
     * Aufnahme noch einmal. Das Zeitlimit des PDF wiese schon die zweite Seite ab.
     *
     * @param list<string> $paths
     */
    private function timeoutFor(array $paths): int
    {
        foreach ($paths as $path) {
            if (true === $this->text->originOf($path)?->needsMarking()) {
                return $this->recognitionTimeout;
            }
        }

        return $this->timeout;
    }

    /**
     * Der erste erkannte Wert dieses Feldes als Datum — für den Zeitraum am Dokument.
     */
    private function dateOf(BillingDocument $document, BillingField $field): ?\DateTimeImmutable
    {
        foreach ($document->getValues() as $value) {
            if ($value->getField() !== $field) {
                continue;
            }

            $found = $value->effectiveValue();

            if (null === $found) {
                return null;
            }

            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $found);

            return false === $date ? null : $date;
        }

        return null;
    }

    private function refuse(BillingDocument $document, string $reason, ?string $detail = null): ImportOutcome
    {
        // Weggeräumt wird nur, was nie ein Beleg wurde. Ein bereits aufgenommenes Dokument
        // behält sein Original auch dann, wenn eine erneute Auswertung scheitert — es ist
        // die Grundlage der Posten, die daran hängen.
        if (null === $document->getId()) {
            $this->store->discard($document);
        }

        $this->logger->warning('Ein Abrechnungsdokument wurde nach der Auswertung abgewiesen.', [
            'unit' => $document->getUnit()->getId(),
            'reason' => $reason,
            'detail' => $detail,
        ]);

        return ImportOutcome::refused($reason);
    }
}
