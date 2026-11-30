<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BillingDocumentPageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine archivierte Datei eines Belegs.
 *
 * Ein Beleg kann aus mehreren Dateien bestehen. Ein PDF bringt alle Seiten in einer
 * Datei mit; wer seine Abrechnung abfotografiert, reicht eine Datei je Seite ein. Beides ist
 * derselbe Beleg — die Abrechnung, die im Briefkasten lag.
 *
 * Die Reihenfolge steht hier und nicht im Dateinamen. Sie entscheidet, welche Seite die
 * Fundstelle „Seite 7" meint. Ein Dateiname ist eine Angabe von außen und taugt dafür so
 * wenig wie als Pfad.
 *
 * Das Original bleibt unangetastet. Was zur Texterkennung daneben entsteht, entsteht
 * daneben und verschwindet wieder; die abgelegte Datei ist Byte für Byte die eingereichte.
 */
#[ORM\Entity(repositoryClass: BillingDocumentPageRepository::class)]
#[ORM\Table(name: 'app_billing_document_page')]
#[ORM\UniqueConstraint(name: 'uniq_billing_document_page_position', columns: ['document_id', 'position'])]
class BillingDocumentPage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BillingDocument::class, inversedBy: 'pages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BillingDocument $document;

    /** Die Stelle im Beleg, beginnend bei 1. */
    #[ORM\Column]
    private int $position;

    /** Der Name, unter dem die Datei ankam — dient nur der Anzeige. */
    #[ORM\Column(length: 255)]
    private string $originalName;

    /** Der neu vergebene Name im Archiv. */
    #[ORM\Column(length: 100)]
    private string $storedName;

    #[ORM\Column]
    private int $byteSize;

    public function __construct(
        BillingDocument $document,
        int $position,
        string $originalName,
        string $storedName,
        int $byteSize,
    ) {
        $this->document = $document;
        $this->position = $position;
        $this->originalName = $originalName;
        $this->storedName = $storedName;
        $this->byteSize = $byteSize;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocument(): BillingDocument
    {
        return $this->document;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getStoredName(): string
    {
        return $this->storedName;
    }

    public function getByteSize(): int
    {
        return $this->byteSize;
    }
}
