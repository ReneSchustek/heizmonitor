<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use App\Repository\BillingDocumentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine hochgeladene Heizkostenabrechnung samt archiviertem Original.
 *
 * Das Original bleibt. Es liegt außerhalb des Web-Wurzelverzeichnisses unter einem neu
 * vergebenen Namen; der Name, unter dem die Datei ankam, dient nur der Anzeige. Ein vom
 * Absender bestimmter Pfad ist ein Einfallstor, und ein Beleg ohne Original ist keiner.
 *
 * Die Prüfsumme ist die Kennung, nicht der Name. Dieselbe Datei zweimal hochzuladen
 * ergäbe zwei Sätze erkannter Werte über denselben Sachverhalt — und niemand wüsste, welcher
 * gilt.
 *
 * Erkannt ist nicht übernommen. Solange das Dokument nicht bestätigt ist, hängt an ihm
 * kein Kostenposten und keine Zahlung. Diesen Halt hält der Zustand fest und nicht eine
 * Verabredung im Ablauf.
 *
 * Das Änderungsprotokoll führt das Dokument, nicht seine einzelnen Werte: Wer welchen Wert
 * wann korrigiert hat, steht am Wert selbst — ein zweiter Eintrag je Zeile ersäufte die
 * Einträge, auf die es ankommt.
 */
#[ORM\Entity(repositoryClass: BillingDocumentRepository::class)]
#[ORM\Table(name: 'app_billing_document')]
#[ORM\UniqueConstraint(name: 'uniq_billing_document_checksum', columns: ['unit_id', 'checksum'])]
#[ORM\Index(name: 'idx_billing_document_state', columns: ['unit_id', 'state'])]
#[Auditable(subjectType: 'billing_document')]
class BillingDocument
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Unit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Unit $unit;

    /** Die Periode, zu der die Abrechnung gehört — erst bekannt, wenn jemand sie zuordnet. */
    #[ORM\ManyToOne(targetEntity: BillingPeriod::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BillingPeriod $period = null;

    /** Wie die Datei beim Hochladen hieß. Anzeige, nie Pfad. */
    #[ORM\Column(length: 255)]
    private string $originalName;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column]
    private int $byteSize;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $uploadedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $uploadedBy = null;

    /** Der Name des Auswerters, der das Dokument gelesen hat. */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $parserName = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $detectedStart = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $detectedEnd = null;

    #[ORM\Column(length: 20, enumType: BillingDocumentState::class)]
    private BillingDocumentState $state = BillingDocumentState::Uploaded;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $adoptedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $adoptedBy = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    /** @var Collection<int, BillingDocumentValue> */
    #[ORM\OneToMany(targetEntity: BillingDocumentValue::class, mappedBy: 'document', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['sequence' => \SortDirection::Ascending])]
    private Collection $values;

    /**
     * Die archivierten Dateien in der Reihenfolge ihrer Seiten.
     *
     * @var Collection<int, BillingDocumentPage>
     */
    #[ORM\OneToMany(targetEntity: BillingDocumentPage::class, mappedBy: 'document', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $pages;

    public function __construct(
        Unit $unit,
        string $originalName,
        string $checksum,
        int $byteSize,
        \DateTimeImmutable $uploadedAt,
    ) {
        $this->unit = $unit;
        $this->originalName = $originalName;
        $this->checksum = $checksum;
        $this->byteSize = $byteSize;
        $this->uploadedAt = $uploadedAt;
        $this->values = new ArrayCollection();
        $this->pages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUnit(): Unit
    {
        return $this->unit;
    }

    public function getProperty(): Property
    {
        return $this->unit->getProperty();
    }

    public function getPeriod(): ?BillingPeriod
    {
        return $this->period;
    }

    public function setPeriod(?BillingPeriod $period): void
    {
        $this->period = $period;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    /**
     * Die archivierten Dateien des Belegs, in der Reihenfolge ihrer Seiten.
     *
     * @return list<BillingDocumentPage>
     */
    public function getPages(): array
    {
        return array_values($this->pages->toArray());
    }

    public function addPage(BillingDocumentPage $page): void
    {
        if (!$this->pages->contains($page)) {
            $this->pages->add($page);
        }
    }

    /**
     * Aus wie vielen Dateien der Beleg besteht. Eine ist der Normalfall, neunzehn sind eine
     * abfotografierte Abrechnung.
     */
    public function countPages(): int
    {
        return $this->pages->count();
    }

    /**
     * Ob jede Datei genau eine Seite trägt.
     *
     * Ein PDF bringt alle Seiten in einer Datei mit; eine abfotografierte Abrechnung hat
     * eine Datei je Seite. Davon hängt ab, wie das Original zu einer Fundstelle zu finden
     * ist — in derselben Datei weiter unten oder in einer anderen Datei.
     */
    public function isPagePerFile(): bool
    {
        return $this->pages->count() > 1;
    }

    /**
     * Die Datei, die die Seite `$page` trägt, sofern es sie gibt.
     */
    public function fileFor(int $page): ?BillingDocumentPage
    {
        $pages = $this->getPages();

        return $this->isPagePerFile() ? ($pages[$page - 1] ?? null) : ($pages[0] ?? null);
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getByteSize(): int
    {
        return $this->byteSize;
    }

    public function getUploadedAt(): \DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function getUploadedBy(): ?User
    {
        return $this->uploadedBy;
    }

    public function setUploadedBy(?User $user): void
    {
        $this->uploadedBy = $user;
    }

    public function getParserName(): ?string
    {
        return $this->parserName;
    }

    public function getDetectedStart(): ?\DateTimeImmutable
    {
        return $this->detectedStart;
    }

    public function getDetectedEnd(): ?\DateTimeImmutable
    {
        return $this->detectedEnd;
    }

    public function getState(): BillingDocumentState
    {
        return $this->state;
    }

    public function getAdoptedAt(): ?\DateTimeImmutable
    {
        return $this->adoptedAt;
    }

    public function getAdoptedBy(): ?User
    {
        return $this->adoptedBy;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    /**
     * @return list<BillingDocumentValue>
     */
    public function getValues(): array
    {
        return array_values($this->values->toArray());
    }

    public function addValue(BillingDocumentValue $value): void
    {
        $this->values->add($value);
    }

    /**
     * Verwirft die erkannten Werte, damit erneut ausgewertet werden kann.
     *
     * Das Original bleibt liegen — es ist der Beleg, nicht die Erkennung.
     */
    public function forgetValues(): void
    {
        $this->values->clear();
    }

    /**
     * Hält fest, wer das Dokument gelesen hat und welchen Zeitraum er darin fand.
     */
    public function markParsed(string $parserName, ?\DateTimeImmutable $start, ?\DateTimeImmutable $end): void
    {
        $this->parserName = $parserName;
        $this->detectedStart = $start?->setTime(0, 0);
        $this->detectedEnd = $end?->setTime(0, 0);
        $this->state = BillingDocumentState::Parsed;
    }

    public function adopt(\DateTimeImmutable $moment, ?User $user): void
    {
        $this->state = BillingDocumentState::Confirmed;
        $this->adoptedAt = $moment;
        $this->adoptedBy = $user;
    }

    public function reject(): void
    {
        $this->state = BillingDocumentState::Rejected;
    }

    public function isAdopted(): bool
    {
        return $this->state->isAdopted();
    }

    /**
     * Die Angabe, die für dieses Feld gilt — sofern es eine gibt.
     *
     * Mehrfach vorkommende Felder haben keine einzelne Angabe; für sie liefert das hier
     * nichts, und der Aufrufer geht über alle Werte.
     */
    public function effectiveValueOf(BillingField $field): ?BillingDocumentValue
    {
        if ($field->isRepeated()) {
            return null;
        }

        foreach ($this->values as $value) {
            if ($value->getField() === $field && $value->counts()) {
                return $value;
            }
        }

        return null;
    }
}
