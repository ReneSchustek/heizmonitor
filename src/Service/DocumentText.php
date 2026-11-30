<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DocumentTextOrigin;
use App\Port\DocumentTextSourceInterface;
use App\Port\Exception\UnexpectedResponseException;
use App\ValueObject\DocumentPage;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Der Text eines Belegs — gleich, ob er in den Dateien steht oder erst erkannt werden muss.
 *
 * Die Zuordnung ist eine Frage an die Quellen, keine Liste hier. Jede sagt selbst, ob
 * sie mit einer Datei etwas anfangen kann; eine Tabelle an dieser Stelle müsste bei jedem
 * neuen Format mitgepflegt werden und wäre die erste Stelle, die man vergisst.
 *
 * Ein Beleg kann aus mehreren Dateien bestehen. Ein PDF bringt viele Seiten in einer
 * Datei mit, eine abfotografierte Abrechnung eine Seite je Aufnahme. Nach außen ist beides
 * dasselbe: eine durchgezählte Folge von Seiten.
 *
 * Gelesen wird einmal. Der Text wandert danach als Wert weiter; kein Auswerter fasst
 * eine Datei noch einmal an. Bei neunzehn Aufnahmen wäre ein zweiter Lauf der Texterkennung
 * eine zweite Minutenrechnung.
 */
final readonly class DocumentText
{
    /**
     * @param iterable<DocumentTextSourceInterface> $sources
     */
    public function __construct(
        #[AutowireIterator('app.document_text_source')]
        private iterable $sources,
    ) {
    }

    /**
     * Die Seiten eines Belegs, in der Reihenfolge seiner Dateien.
     *
     * @param list<string> $paths
     *
     * @return list<DocumentPage>
     *
     * @throws UnexpectedResponseException wenn für eine Datei keine Quelle zuständig ist
     * @throws \App\Port\Exception\IntegrationException
     */
    public function of(array $paths, int $timeout): array
    {
        $pages = [];
        $number = 0;

        foreach ($paths as $path) {
            $source = $this->sourceFor($path);

            foreach ($source->pages($path, $timeout) as $text) {
                $pages[] = new DocumentPage(++$number, basename($path), $text, $source->origin());
            }
        }

        return $pages;
    }

    /**
     * Ob es für diese Datei überhaupt eine Quelle gibt — ohne sie zu lesen.
     */
    public function canRead(string $path): bool
    {
        return null !== $this->originOf($path);
    }

    /**
     * Die Herkunft, die diese Datei ergäbe — ohne sie zu lesen.
     */
    public function originOf(string $path): ?DocumentTextOrigin
    {
        foreach ($this->sources as $source) {
            if ($source->supports($path)) {
                return $source->origin();
            }
        }

        return null;
    }

    /**
     * @throws UnexpectedResponseException
     */
    private function sourceFor(string $path): DocumentTextSourceInterface
    {
        foreach ($this->sources as $source) {
            if ($source->supports($path)) {
                return $source;
            }
        }

        throw new UnexpectedResponseException('Für diese Datei gibt es keine Textquelle.', ['file' => basename($path)]);
    }
}
