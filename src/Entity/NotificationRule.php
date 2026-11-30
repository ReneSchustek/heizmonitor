<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Repository\NotificationRuleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Was worüber an wen geht.
 *
 * Die Gefahr ist dieselbe wie bei den Auffälligkeiten: zu viele Nachrichten. Ein
 * Thermostat mit schwacher Batterie darf nicht stündlich melden. Dagegen stehen hier drei
 * Schrauben: die Ruhezeit, das Zusammenfassungsfenster und die Sperrfrist.
 *
 * Außerhalb der Ruhezeit wird zurückgestellt, nicht verworfen. Eine verlorene Nachricht
 * ist schlimmer als eine späte.
 *
 * Kritisches geht sofort und einzeln. Es wartet auf keine Ruhezeit und auf kein
 * Sammelfenster; wer eine kritische Meldung zurückstellt, hat die Stufe nicht verstanden.
 */
#[ORM\Entity(repositoryClass: NotificationRuleRepository::class)]
#[ORM\Table(name: 'app_notification_rule')]
#[Auditable(subjectType: 'notification_rule')]
class NotificationRule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Property::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Property $property;

    #[ORM\Column(length: 120)]
    private string $name;

    /** Leer heißt: jede Art. Der Normalfall — wer nur eine will, trägt sie ein. */
    #[ORM\Column(length: 40, nullable: true, enumType: AnomalyKind::class)]
    private ?AnomalyKind $kind = null;

    #[ORM\Column(length: 20, enumType: FindingSeverity::class)]
    private FindingSeverity $minimumSeverity = FindingSeverity::Remarkable;

    /**
     * Die Wege dieser Regel.
     *
     * Mehrere, weil ein Weg ausfallen kann: Wer nur eine Adresse führt, merkt einen
     * ausgefallenen Server erst, wenn er ihn braucht.
     *
     * @var Collection<int, NotificationChannel>
     */
    #[ORM\ManyToMany(targetEntity: NotificationChannel::class)]
    #[ORM\JoinTable(name: 'app_notification_rule_channel')]
    private Collection $channels;

    #[ORM\Column]
    private bool $active = true;

    /** Beginn der Ruhezeit als Stunde, oder leer für keine. */
    #[ORM\Column(nullable: true)]
    private ?int $quietFromHour = null;

    #[ORM\Column(nullable: true)]
    private ?int $quietUntilHour = null;

    /** Minuten, in denen mehrere Befunde zu einer Nachricht zusammengefasst werden. */
    #[ORM\Column]
    private int $digestMinutes = 0;

    /** Minuten, in denen dieselbe Meldung nicht wiederholt wird. Vorgabe, einstellbar. */
    #[ORM\Column]
    private int $cooldownMinutes = 720;

    /** Ob diese Regel einmal täglich alles Offene schickt statt einzelner Anlässe. */
    #[ORM\Column]
    private bool $dailyDigest = false;

    /** Die Stunde der Tageszusammenfassung. Vorgabe, einstellbar. */
    #[ORM\Column]
    private int $dailyDigestHour = 8;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct(Property $property, string $name)
    {
        $this->property = $property;
        $this->name = $name;
        $this->channels = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProperty(): Property
    {
        return $this->property;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getKind(): ?AnomalyKind
    {
        return $this->kind;
    }

    public function setKind(?AnomalyKind $kind): void
    {
        $this->kind = $kind;
    }

    public function getMinimumSeverity(): FindingSeverity
    {
        return $this->minimumSeverity;
    }

    public function setMinimumSeverity(FindingSeverity $severity): void
    {
        $this->minimumSeverity = $severity;
    }

    /**
     * @return Collection<int, NotificationChannel>
     */
    public function getChannels(): Collection
    {
        return $this->channels;
    }

    public function addChannel(NotificationChannel $channel): void
    {
        if (!$this->channels->contains($channel)) {
            $this->channels->add($channel);
        }
    }

    public function removeChannel(NotificationChannel $channel): void
    {
        $this->channels->removeElement($channel);
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getQuietFromHour(): ?int
    {
        return $this->quietFromHour;
    }

    public function setQuietFromHour(?int $hour): void
    {
        $this->quietFromHour = $hour;
    }

    public function getQuietUntilHour(): ?int
    {
        return $this->quietUntilHour;
    }

    public function setQuietUntilHour(?int $hour): void
    {
        $this->quietUntilHour = $hour;
    }

    public function getDigestMinutes(): int
    {
        return $this->digestMinutes;
    }

    public function setDigestMinutes(int $minutes): void
    {
        $this->digestMinutes = max(0, $minutes);
    }

    public function getCooldownMinutes(): int
    {
        return $this->cooldownMinutes;
    }

    public function setCooldownMinutes(int $minutes): void
    {
        $this->cooldownMinutes = max(0, $minutes);
    }

    public function isDailyDigest(): bool
    {
        return $this->dailyDigest;
    }

    public function setDailyDigest(bool $daily): void
    {
        $this->dailyDigest = $daily;
    }

    public function getDailyDigestHour(): int
    {
        return $this->dailyDigestHour;
    }

    public function setDailyDigestHour(int $hour): void
    {
        $this->dailyDigestHour = min(23, max(0, $hour));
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
     * Ob diese Regel für einen Befund dieser Art und dieses Grades zuständig ist.
     */
    public function covers(AnomalyKind $kind, FindingSeverity $severity): bool
    {
        if (!$this->active || (null !== $this->kind && $this->kind !== $kind)) {
            return false;
        }

        return $this->weightOf($severity) <= $this->weightOf($this->minimumSeverity);
    }

    /**
     * Ob eine Ruhezeit eingerichtet ist.
     */
    public function hasQuietHours(): bool
    {
        return null !== $this->quietFromHour && null !== $this->quietUntilHour;
    }

    /**
     * Ob diese Stunde in der Ruhezeit liegt — auch über Mitternacht hinweg.
     */
    public function isQuietAt(int $hour): bool
    {
        if (!$this->hasQuietHours()) {
            return false;
        }

        $from = (int) $this->quietFromHour;
        $until = (int) $this->quietUntilHour;

        // Von 22 bis 7 Uhr läuft über Mitternacht; von 1 bis 5 Uhr nicht. Ohne diese
        // Fallunterscheidung wäre die häufigere der beiden Ruhezeiten nie in Kraft.
        return $from <= $until
            ? $hour >= $from && $hour < $until
            : $hour >= $from || $hour < $until;
    }

    /**
     * Je kleiner, desto schwerer — die Reihenfolge aus `FindingSeverity::byWeight()`.
     */
    private function weightOf(FindingSeverity $severity): int
    {
        return (int) array_search($severity, FindingSeverity::byWeight(), true);
    }
}
