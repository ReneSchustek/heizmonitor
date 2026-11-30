<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ExportFormat;
use App\Enum\ExportState;
use App\Enum\ExportSubject;
use App\Repository\ExportJobRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Ausgabelauf und seine Datei.
 *
 * Der Lauf steht in der Datenbank, bevor er beginnt. Ein Export, der nur im
 * Arbeitsspeicher geplant ist, verschwindet mit dem Neustart — und niemand erfährt, dass er
 * ausblieb. So sieht der Benutzer, dass etwas läuft, und findet die Datei danach wieder.
 *
 * Die Datei liegt außerhalb des Webverzeichnisses. Ein Export nennt Räume, Verbräuche
 * und Beträge eines Haushalts; er darf nicht dadurch erreichbar sein, dass jemand den Pfad
 * errät.
 *
 * Er trägt keine Kennzeichnung fürs Änderungsprotokoll: Er entsteht aus einem Lauf und
 * ändert nichts am Bestand.
 */
#[ORM\Entity(repositoryClass: ExportJobRepository::class)]
#[ORM\Table(name: 'app_export_job')]
#[ORM\Index(name: 'idx_export_job_open', columns: ['state'])]
class ExportJob
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(length: 30, enumType: ExportSubject::class)]
    private ExportSubject $subject;

    #[ORM\Column(length: 10, enumType: ExportFormat::class)]
    private ExportFormat $format;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $filter;

    #[ORM\Column(length: 20, enumType: ExportState::class)]
    private ExportState $state = ExportState::Pending;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $fileName = null;

    #[ORM\Column(nullable: true)]
    private ?int $byteSize = null;

    #[ORM\Column(nullable: true)]
    private ?int $rows = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $problem = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $requestedBy = null;

    /**
     * @param array<string, mixed> $filter
     */
    public function __construct(
        Property $property,
        ExportSubject $subject,
        ExportFormat $format,
        array $filter,
        \DateTimeImmutable $createdAt,
        ?User $requestedBy = null,
    ) {
        $this->property = $property;
        $this->subject = $subject;
        $this->format = $format;
        $this->filter = $filter;
        $this->createdAt = $createdAt;
        $this->requestedBy = $requestedBy;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getSubject(): ExportSubject
    {
        return $this->subject;
    }

    public function getFormat(): ExportFormat
    {
        return $this->format;
    }

    /**
     * @return array<string, mixed>
     */
    public function getFilter(): array
    {
        return $this->filter;
    }

    public function getState(): ExportState
    {
        return $this->state;
    }

    public function getFileName(): ?string
    {
        return $this->fileName;
    }

    public function getByteSize(): ?int
    {
        return $this->byteSize;
    }

    public function getRows(): ?int
    {
        return $this->rows;
    }

    public function getProblem(): ?string
    {
        return $this->problem;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getRequestedBy(): ?User
    {
        return $this->requestedBy;
    }

    public function started(): void
    {
        $this->state = ExportState::Running;
    }

    public function ready(string $fileName, int $rows, int $byteSize, \DateTimeImmutable $moment): void
    {
        $this->state = ExportState::Ready;
        $this->fileName = $fileName;
        $this->rows = $rows;
        $this->byteSize = $byteSize;
        $this->finishedAt = $moment;
        $this->problem = null;
    }

    /**
     * Hält einen Fehlschlag fest. Der Grund steht in der Oberfläche, deshalb gehört kein
     * Pfad hinein; gekürzt wird er auf die Länge der Spalte.
     */
    public function failed(string $problem, \DateTimeImmutable $moment): void
    {
        $this->state = ExportState::Failed;
        $this->problem = mb_substr($problem, 0, 255);
        $this->finishedAt = $moment;
    }
}
