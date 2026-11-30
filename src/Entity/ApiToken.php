<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Enum\ApiScope;
use App\Repository\ApiTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Ein Zugriffstoken für die Schnittstelle.
 *
 * Der Schlüssel selbst steht hier nicht. Abgelegt wird nur sein Hash; wer die Datenbank
 * liest, bekommt damit keinen Zugang. Angezeigt wird der Schlüssel genau einmal — beim
 * Anlegen. Ein zweiter Blick wäre eine zweite Gelegenheit, ihn abzugreifen.
 *
 * Das Token ist der Benutzer der Schnittstelle, nicht das Konto dahinter. Damit hängen
 * die Befugnisse am Token und nicht an der Person: Ein Verwalterkonto, das ein Lesetoken
 * ausgibt, gibt kein Verwalterrecht mit.
 *
 * Ablauf und Widerruf sind zwei Dinge. Ein abgelaufenes Token war einmal richtig; ein
 * widerrufenes soll ab sofort nicht mehr gelten, und zwar ohne Wartezeit.
 *
 * Der Zeitpunkt der letzten Verwendung steht daran. Ohne ihn lässt sich nicht sagen, ob
 * ein Token noch gebraucht wird — und ein ungenutztes Token bleibt aus Vorsicht liegen.
 */
#[ORM\Entity(repositoryClass: ApiTokenRepository::class)]
#[ORM\Table(name: 'app_api_token')]
#[ORM\UniqueConstraint(name: 'uniq_app_api_token_hash', columns: ['token_hash'])]
#[Auditable(subjectType: 'api_token', hidden: ['tokenHash'], ignored: ['lastUsedAt'])]
class ApiToken implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $name;

    /**
     * Der SHA-256-Hash des Schlüssels, hexadezimal und damit 64 Zeichen lang. Den Schlüssel
     * selbst gibt es nur einmal, beim Anlegen.
     */
    #[ORM\Column(length: 64)]
    private string $tokenHash;

    /**
     * Die ersten zwölf Zeichen des Schlüssels, davon vier das feste Präfix. Damit lässt sich
     * ein Token in der Liste wiedererkennen, ohne dass daraus einer zu raten wäre.
     */
    #[ORM\Column(length: 12)]
    private string $prefix;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $scopes;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** Wer es ausgegeben hat. Bleibt stehen, auch wenn das Konto später entfällt. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    /**
     * @param list<ApiScope> $scopes
     */
    public function __construct(
        string $name,
        string $tokenHash,
        string $prefix,
        array $scopes,
        \DateTimeImmutable $createdAt,
        ?User $createdBy = null,
        ?\DateTimeImmutable $expiresAt = null,
    ) {
        $this->name = $name;
        $this->tokenHash = $tokenHash;
        $this->prefix = $prefix;
        $this->scopes = array_map(static fn (ApiScope $scope): string => $scope->value, $scopes);
        $this->createdAt = $createdAt;
        $this->createdBy = $createdBy;
        $this->expiresAt = $expiresAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    /**
     * @return list<ApiScope>
     */
    public function getScopes(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $scope): ?ApiScope => ApiScope::tryFrom($scope),
            $this->scopes,
        )));
    }

    /**
     * @param list<ApiScope> $scopes
     */
    public function setScopes(array $scopes): void
    {
        $this->scopes = array_map(static fn (ApiScope $scope): string => $scope->value, $scopes);
    }

    public function allows(ApiScope $scope): bool
    {
        return \in_array($scope->value, $this->scopes, true);
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function markUsed(\DateTimeImmutable $moment): void
    {
        $this->lastUsedAt = $moment;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function revoke(\DateTimeImmutable $moment): void
    {
        $this->revokedAt = $moment;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt instanceof \DateTimeImmutable;
    }

    public function isExpired(\DateTimeImmutable $moment): bool
    {
        return $this->expiresAt instanceof \DateTimeImmutable && $this->expiresAt <= $moment;
    }

    /**
     * Ob das Token in diesem Augenblick gilt.
     */
    public function isUsable(\DateTimeImmutable $moment): bool
    {
        return !$this->isRevoked() && !$this->isExpired($moment);
    }

    /**
     * Die Rollen, die dieses Token trägt.
     *
     * `ROLE_API` steht für „ein gültiges Token", nicht für eine Befugnis — genau wie
     * `ROLE_USER` bei den Konten.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        return ['ROLE_API', ...array_map(static fn (ApiScope $scope): string => $scope->role(), $this->getScopes())];
    }

    /**
     * Die Kennung im Sicherheitsteil. Der Schlüssel steht hier ausdrücklich nicht — er
     * landete sonst in jeder Protokollzeile, die den Benutzer nennt.
     */
    public function getUserIdentifier(): string
    {
        return \sprintf('token:%d', (int) $this->id);
    }

    public function eraseCredentials(): void
    {
    }
}
