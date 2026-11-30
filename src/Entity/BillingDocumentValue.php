<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\BillingField;
use App\Enum\BillingValueState;
use App\Enum\DocumentTextOrigin;
use App\Repository\BillingDocumentValueRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine einzelne Angabe aus einer Abrechnung — mit der Stelle, an der sie stand.
 *
 * Eine Korrektur überschreibt nichts. Der gelesene Text und der gedeutete Wert bleiben
 * stehen; daneben tritt der Korrekturwert samt Zeitpunkt und Person. Wer den erkannten Wert
 * ersetzte, könnte nach zwei Jahren nicht mehr sagen, ob die Zahl auf der Abrechnung steht
 * oder jemand sie eingetragen hat.
 *
 * Kein erkannter Wert ohne Seite. Ein Auswerter, der eine Zahl ohne Fundstelle liefert,
 * liefert einen Beleg, den niemand gegen das Original halten kann. Leer ist die Seite nur
 * bei einer Angabe, die jemand von Hand nachgetragen hat — und genau daran ist sie später
 * auch zu erkennen.
 */
#[ORM\Entity(repositoryClass: BillingDocumentValueRepository::class)]
#[ORM\Table(name: 'app_billing_document_value')]
#[ORM\Index(name: 'idx_billing_document_value_field', columns: ['document_id', 'field'])]
class BillingDocumentValue
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BillingDocument::class, inversedBy: 'values')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private BillingDocument $document;

    #[ORM\Column(length: 40, enumType: BillingField::class)]
    private BillingField $field;

    /** Die Reihenfolge, in der die Angabe im Dokument stand. */
    #[ORM\Column]
    private int $sequence;

    /** Leer heißt: von Hand nachgetragen, nicht im Dokument gefunden. */
    #[ORM\Column(nullable: true)]
    private ?int $page = null;

    /** Die Zeile auf der Seite — so genau, wie ein Textauszug es zulässt. */
    #[ORM\Column(nullable: true)]
    private ?int $lineOnPage = null;

    /** Der Ausschnitt, in dem die Angabe gefunden wurde, im Wortlaut. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rawText = null;

    /** Der gedeutete Wert — Zahlen normalisiert, Daten als ISO-Datum. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $detectedValue = null;

    /** Die Einheit, sofern die Abrechnung eine nennt. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $unit = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $correctedValue = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $correctedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $correctedBy = null;

    #[ORM\Column(length: 20, enumType: BillingValueState::class)]
    private BillingValueState $state = BillingValueState::Detected;

    /**
     * Ob der Text gelesen oder erkannt wurde.
     *
     * Erkannt ist eine Vermutung mit Fundstelle. Eine Texterkennung verwechselt 8 und 6,
     * 1 und 7. Wer das am Wert nicht sieht, hält sie für eine Ablesung — und ein
     * Zahlendreher wandert unbemerkt in eine Kostenverteilung.
     */
    #[ORM\Column(length: 20, enumType: DocumentTextOrigin::class, options: ['default' => 'read'])]
    private DocumentTextOrigin $origin = DocumentTextOrigin::Read;

    private function __construct(BillingDocument $document, BillingField $field, int $sequence)
    {
        $this->document = $document;
        $this->field = $field;
        $this->sequence = $sequence;
    }

    /**
     * Eine im Dokument gefundene Angabe.
     *
     * @throws \InvalidArgumentException wenn die Seite fehlt — ein erkannter Wert ohne
     *                                   Fundstelle ist kein Beleg und entsteht deshalb nicht
     */
    public static function detected(
        BillingDocument $document,
        BillingField $field,
        int $sequence,
        int $page,
        string $rawText,
        string $detectedValue,
        ?int $lineOnPage = null,
        ?string $unit = null,
        DocumentTextOrigin $origin = DocumentTextOrigin::Read,
    ): self {
        if ($page < 1) {
            throw new \InvalidArgumentException(\sprintf('Der Wert "%s" trägt keine Seite.', $field->value));
        }

        $value = new self($document, $field, $sequence);
        $value->page = $page;
        $value->lineOnPage = $lineOnPage;
        $value->rawText = $rawText;
        $value->detectedValue = $detectedValue;
        $value->unit = $unit;
        $value->origin = $origin;

        return $value;
    }

    /**
     * Eine Angabe, die im Dokument nicht gefunden wurde und die jemand nachträgt.
     *
     * Sie gilt sofort als korrigiert: Es gibt keinen erkannten Wert, dem sie widerspräche,
     * und der Mensch steht mit seinem Namen dafür ein.
     */
    public static function added(
        BillingDocument $document,
        BillingField $field,
        int $sequence,
        string $value,
        \DateTimeImmutable $moment,
        ?User $user,
    ): self {
        $added = new self($document, $field, $sequence);
        $added->correct($value, $moment, $user);

        return $added;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocument(): BillingDocument
    {
        return $this->document;
    }

    public function getField(): BillingField
    {
        return $this->field;
    }

    public function getOrigin(): DocumentTextOrigin
    {
        return $this->origin;
    }

    /**
     * Ob dieser Wert als erkannt gekennzeichnet gehört.
     *
     * Ein korrigierter Wert nicht mehr: Dann steht ein Mensch mit seinem Namen dafür ein,
     * und was die Erkennung ursprünglich las, steht daneben.
     */
    public function isRecognised(): bool
    {
        return $this->origin->needsMarking() && null === $this->correctedValue;
    }

    public function getSequence(): int
    {
        return $this->sequence;
    }

    public function getPage(): ?int
    {
        return $this->page;
    }

    public function getLineOnPage(): ?int
    {
        return $this->lineOnPage;
    }

    public function getRawText(): ?string
    {
        return $this->rawText;
    }

    public function getDetectedValue(): ?string
    {
        return $this->detectedValue;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function getCorrectedValue(): ?string
    {
        return $this->correctedValue;
    }

    public function getCorrectedAt(): ?\DateTimeImmutable
    {
        return $this->correctedAt;
    }

    public function getCorrectedBy(): ?User
    {
        return $this->correctedBy;
    }

    public function getState(): BillingValueState
    {
        return $this->state;
    }

    /**
     * Der Wert, der gilt: die Korrektur, sonst das Erkannte.
     */
    public function effectiveValue(): ?string
    {
        return $this->correctedValue ?? $this->detectedValue;
    }

    /**
     * Ob die Angabe von Hand nachgetragen wurde und im Dokument nicht steht.
     */
    public function isAdded(): bool
    {
        return null === $this->page;
    }

    public function counts(): bool
    {
        return $this->state->counts();
    }

    public function confirm(): void
    {
        $this->state = BillingValueState::Confirmed;
    }

    /**
     * Trägt einen abweichenden Wert ein. Der erkannte bleibt, wo er ist.
     */
    public function correct(string $value, \DateTimeImmutable $moment, ?User $user): void
    {
        $this->correctedValue = $value;
        $this->correctedAt = $moment;
        $this->correctedBy = $user;
        $this->state = BillingValueState::Corrected;
    }

    public function discard(): void
    {
        $this->state = BillingValueState::Discarded;
    }
}
