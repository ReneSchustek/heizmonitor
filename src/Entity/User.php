<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\Auditable;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\Email\TwoFactorInterface as EmailTwoFactorInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface as TotpTwoFactorInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Ein Konto.
 *
 * Zwei Rollen, mehr nicht. Verwalter und Betrachter — jede weitere Abstufung wäre ein
 * Rechtesystem, und das braucht ein Haushalt nicht.
 *
 * Kennwort, TOTP-Geheimnis und Ersatzcodes stehen im Änderungsprotokoll nur als
 * „geändert". Was sie enthalten, gehört in keinen Eintrag; dass sie sich geändert haben,
 * dagegen sehr wohl.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\UniqueConstraint(name: 'uniq_app_user_email', columns: ['email'])]
#[Auditable(
    subjectType: 'user',
    hidden: ['password', 'encryptedTotpSecret', 'backupCodes'],
    ignored: ['lastLoginAt', 'encryptedEmailAuthCode'],
)]
class User implements UserInterface, PasswordAuthenticatedUserInterface, TotpTwoFactorInterface, EmailTwoFactorInterface
{
    /**
     * Die Vorgaben, auf die sich jede verbreitete Authenticator-App verlässt. Ein anderer
     * Wert funktioniert nur, wenn die App ihn aus dem QR-Code übernimmt — viele tun das
     * nicht und rechnen still weiter mit 30 Sekunden und sechs Stellen.
     */
    private const int TOTP_PERIOD = 30;
    private const int TOTP_DIGITS = 6;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Immer in Kleinschreibung. Der eindeutige Index greift damit unabhängig davon, wie
     * jemand seine Adresse eintippt — eine Sonderbehandlung in der Abfrage entfällt.
     *
     * @var non-empty-string
     */
    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 120)]
    private string $displayName;

    #[ORM\Column]
    private string $password = '';

    /**
     * Nur die zusätzlich vergebenen Rollen. `ROLE_USER` kommt in getRoles() hinzu und wird
     * nicht gespeichert — sonst stünde in jeder Zeile dasselbe.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(length: 64)]
    private string $timezone;

    #[ORM\Column(length: 8)]
    private string $locale;

    #[ORM\Column]
    private bool $active = true;

    /**
     * Das gemeinsame Geheimnis des Zeitcodes, verschlüsselt abgelegt.
     *
     * Der Klartext daneben ist bewusst nicht abgebildet: In der Datenbank steht nur der
     * Geheimtext, den Klartext setzt beim Laden der Listener und beim Schreiben der
     * Ablagedienst. Wer eine der beiden Seiten vergisst, bemerkt das sofort — ein
     * eingeschalteter zweiter Faktor ohne lesbares Geheimnis bricht die Anmeldung ab,
     * statt sie stillschweigend durchzulassen.
     */
    #[ORM\Column(name: 'totp_secret', type: Types::TEXT, nullable: true)]
    private ?string $encryptedTotpSecret = null;

    private ?string $totpSecret = null;

    /**
     * Ersatzcodes, ausschließlich als Hash. Sie sind Kennwörtern gleichwertig — wer die
     * Ablage liest, darf damit nichts anfangen können.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $backupCodes = [];

    #[ORM\Column]
    private bool $emailAuthEnabled = false;

    #[ORM\Column(name: 'email_auth_code', type: Types::TEXT, nullable: true)]
    private ?string $encryptedEmailAuthCode = null;

    private ?string $emailAuthCode = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $email,
        string $displayName,
        string $locale,
        string $timezone,
        \DateTimeImmutable $createdAt,
    ) {
        $normalized = self::normalizeEmail($email);

        // Ohne Adresse gibt es keinen Anmeldenamen. Das hier abzufangen ist billiger, als
        // später einem Konto nachzugehen, an dem sich niemand anmelden kann.
        if ('' === $normalized) {
            throw new \InvalidArgumentException('Ein Konto braucht eine E-Mail-Adresse.');
        }

        $this->email = $normalized;
        $this->displayName = $displayName;
        $this->locale = $locale;
        $this->timezone = $timezone;
        $this->createdAt = $createdAt;
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return non-empty-string
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): void
    {
        $this->roles = array_values(array_filter($roles, static fn (string $role): bool => 'ROLE_USER' !== $role));
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): void
    {
        $this->timezone = $timezone;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(\DateTimeImmutable $lastLoginAt): void
    {
        $this->lastLoginAt = $lastLoginAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return null !== $this->encryptedTotpSecret;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->email;
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        if (null === $this->totpSecret) {
            return null;
        }

        return new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, self::TOTP_PERIOD, self::TOTP_DIGITS);
    }

    public function getTotpSecret(): ?string
    {
        return $this->totpSecret;
    }

    public function setTotpSecret(?string $secret): void
    {
        $this->totpSecret = $secret;
    }

    /**
     * Schaltet den Zeitcode ab — beide Seiten auf einmal.
     *
     * Nur den Klartext zu löschen genügte nicht: `isTotpAuthenticationEnabled()` liest den
     * abgelegten Geheimtext, und der stünde bis zum nächsten Schreiben noch da.
     */
    public function disableTotpAuthentication(): void
    {
        $this->totpSecret = null;
        $this->encryptedTotpSecret = null;
    }

    public function getEncryptedTotpSecret(): ?string
    {
        return $this->encryptedTotpSecret;
    }

    public function setEncryptedTotpSecret(?string $ciphertext): void
    {
        $this->encryptedTotpSecret = $ciphertext;
    }

    /**
     * @return list<string>
     */
    public function getBackupCodes(): array
    {
        return $this->backupCodes;
    }

    public function countBackupCodes(): int
    {
        return \count($this->backupCodes);
    }

    /**
     * @param list<string> $hashedCodes
     */
    public function setBackupCodes(array $hashedCodes): void
    {
        $this->backupCodes = $hashedCodes;
    }

    public function isEmailAuthEnabled(): bool
    {
        return $this->emailAuthEnabled;
    }

    public function setEmailAuthEnabled(bool $enabled): void
    {
        $this->emailAuthEnabled = $enabled;

        if (!$enabled) {
            $this->clearEmailAuthCode();
        }
    }

    public function clearEmailAuthCode(): void
    {
        $this->emailAuthCode = null;
        $this->encryptedEmailAuthCode = null;
    }

    public function getEmailAuthRecipient(): string
    {
        return $this->email;
    }

    public function getEmailAuthCode(): ?string
    {
        return $this->emailAuthCode;
    }

    public function setEmailAuthCode(string $authCode): void
    {
        $this->emailAuthCode = $authCode;
    }

    public function getEncryptedEmailAuthCode(): ?string
    {
        return $this->encryptedEmailAuthCode;
    }

    public function setEncryptedEmailAuthCode(?string $ciphertext): void
    {
        $this->encryptedEmailAuthCode = $ciphertext;
    }
}
