<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OverrideDeviceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ein Gerät, das von einer Auszeit betroffen ist — mit dem gemerkten Vorzustand.
 *
 * Ob der Vorzustand gesichert gelesen wurde, steht ausdrücklich dabei. Ein fehlender
 * Wert und ein gelesener Wert sehen in einer Spalte gleich aus, wenn niemand danebenschreibt,
 * woher er kommt. Wo nichts gesichert ist, wird am Ende nicht geraten — das Gerät bleibt
 * unangetastet und erscheint im Hinweis.
 */
#[ORM\Entity(repositoryClass: OverrideDeviceRepository::class)]
#[ORM\Table(name: 'app_override_device')]
class OverrideDevice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TemporaryOverride::class, inversedBy: 'affected')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?TemporaryOverride $override = null;

    #[ORM\ManyToOne(targetEntity: SmartHomeDevice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SmartHomeDevice $device;

    /** Der Sollwert, der vor der Auszeit am Gerät stand. */
    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    private ?string $previousCelsius = null;

    /** Ob dieser Wert wirklich gelesen wurde — und nicht bloß angenommen. */
    #[ORM\Column]
    private bool $secured = false;

    public function __construct(SmartHomeDevice $device, ?float $previousCelsius)
    {
        $this->device = $device;
        $this->previousCelsius = null === $previousCelsius ? null : \sprintf('%.2F', $previousCelsius);
        $this->secured = null !== $previousCelsius;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOverride(): ?TemporaryOverride
    {
        return $this->override;
    }

    public function belongsTo(TemporaryOverride $override): void
    {
        $this->override = $override;
    }

    public function getDevice(): SmartHomeDevice
    {
        return $this->device;
    }

    public function getPreviousCelsius(): ?float
    {
        return null === $this->previousCelsius ? null : (float) $this->previousCelsius;
    }

    /**
     * Nimmt den Vorzustand auf, wie ihn die Ausführung unmittelbar vor dem Schreiben
     * gelesen hat. Er ist genauer als der beim Beginn gelesene: Zwischen Vorschau und
     * Ausführung können Minuten liegen.
     */
    public function remember(?float $celsius): void
    {
        $this->previousCelsius = null === $celsius ? null : \sprintf('%.2F', $celsius);
        $this->secured = null !== $celsius;
    }

    public function isSecured(): bool
    {
        return $this->secured;
    }
}
