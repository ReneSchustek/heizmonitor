<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\SettingScope;
use App\Repository\SettingRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Einstellung, die jemand vom Vorgabewert weg geändert hat.
 *
 * Wer nichts ändert, hat hier keine Zeile: Die Vorgabewerte stehen in der Konfiguration.
 * Eine Tabelle, die beim Start mit allen Vorgaben gefüllt würde, hätte zwei Wahrheiten —
 * und die eine ließe sich nicht mehr korrigieren, ohne die andere anzufassen.
 */
#[ORM\Entity(repositoryClass: SettingRepository::class)]
#[ORM\Table(name: 'app_setting')]
#[ORM\UniqueConstraint(name: 'uniq_app_setting_key', columns: ['setting_key', 'scope', 'scope_reference'])]
#[Auditable(subjectType: 'setting', ignored: ['changedAt'])]
class Setting
{
    /**
     * Der Bereich `global` hat kein Objekt. Als Kennung steht dort die Null und nicht
     * `NULL`: PostgreSQL hält zwei `NULL` für verschieden, und der eindeutige Index ließe
     * dieselbe Einstellung dann beliebig oft zu.
     */
    public const int NO_OBJECT = 0;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'setting_key', length: 120)]
    private string $key;

    #[ORM\Column(type: Types::TEXT)]
    private string $value;

    #[ORM\Column(length: 20, enumType: SettingScope::class)]
    private SettingScope $scope;

    #[ORM\Column]
    private int $scopeReference;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $changedBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $changedAt;

    public function __construct(
        string $key,
        string $value,
        SettingScope $scope,
        \DateTimeImmutable $changedAt,
        int $scopeReference = self::NO_OBJECT,
    ) {
        $this->key = $key;
        $this->value = $value;
        $this->scope = $scope;
        $this->scopeReference = $scopeReference;
        $this->changedAt = $changedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function change(string $value, ?User $changedBy, \DateTimeImmutable $changedAt): void
    {
        $this->value = $value;
        $this->changedBy = $changedBy;
        $this->changedAt = $changedAt;
    }

    public function getScope(): SettingScope
    {
        return $this->scope;
    }

    public function getScopeReference(): int
    {
        return $this->scopeReference;
    }

    public function getChangedBy(): ?User
    {
        return $this->changedBy;
    }

    public function getChangedAt(): \DateTimeImmutable
    {
        return $this->changedAt;
    }
}
