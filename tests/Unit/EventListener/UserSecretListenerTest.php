<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\Entity\User;
use App\EventListener\UserSecretListener;
use App\Security\SecretCipher;
use App\Tests\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Lesen der verschlüsselt abgelegten Geheimnisse.
 *
 * Der wichtigste Fall ist der dritte: Ein Geheimnis, das nicht zum Schlüssel passt, darf
 * den zweiten Faktor nicht stillschweigend abschalten.
 */
#[CoversClass(UserSecretListener::class)]
final class UserSecretListenerTest extends TestCase
{
    private const string SECRET = 'ein-anwendungsgeheimnis';

    private const string TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    public function testMakesTheTimeCodeSecretReadable(): void
    {
        $cipher = new SecretCipher(self::SECRET);
        $user = $this->user();
        $user->setEncryptedTotpSecret($cipher->encrypt(self::TOTP_SECRET));

        $this->listen($cipher)->postLoad($user);

        self::assertSame(self::TOTP_SECRET, $user->getTotpSecret());
    }

    public function testMakesTheMailCodeReadable(): void
    {
        $cipher = new SecretCipher(self::SECRET);
        $user = $this->user();
        $user->setEncryptedEmailAuthCode($cipher->encrypt('123456'));

        $this->listen($cipher)->postLoad($user);

        self::assertSame('123456', $user->getEmailAuthCode());
    }

    public function testAnUnreadableSecretDoesNotSwitchTheSecondFactorOff(): void
    {
        $foreign = (new SecretCipher('ein-anderes-geheimnis'))->encrypt(self::TOTP_SECRET);
        $user = $this->user();
        $user->setEncryptedTotpSecret($foreign);

        $this->listen(new SecretCipher(self::SECRET))->postLoad($user);

        // Kein lesbares Geheimnis, aber der Faktor bleibt eingeschaltet: Die Anmeldung
        // bricht damit ab, statt das Kennwort allein durchzulassen.
        self::assertNull($user->getTotpSecret());
        self::assertTrue($user->isTotpAuthenticationEnabled());
    }

    public function testAnUnreadableSecretIsReportedWithoutItsValue(): void
    {
        $logger = new RecordingLogger();
        $user = $this->user();
        $user->setEncryptedTotpSecret((new SecretCipher('ein-anderes-geheimnis'))->encrypt(self::TOTP_SECRET));

        $this->listen(new SecretCipher(self::SECRET), $logger)->postLoad($user);

        self::assertStringContainsString('entschlüsseln', $logger->everythingWritten());
        self::assertStringNotContainsString(self::TOTP_SECRET, $logger->everythingWritten());
    }

    public function testAnAccountWithoutSecretsStaysEmpty(): void
    {
        $user = $this->user();

        $this->listen(new SecretCipher(self::SECRET))->postLoad($user);

        self::assertNull($user->getTotpSecret());
        self::assertNull($user->getEmailAuthCode());
    }

    private function listen(SecretCipher $cipher, ?RecordingLogger $logger = null): UserSecretListener
    {
        return new UserSecretListener($cipher, $logger ?? new RecordingLogger());
    }

    private function user(): User
    {
        return new User(
            'geheim@example.org',
            'Ein Konto',
            'de',
            'Europe/Berlin',
            new \DateTimeImmutable('2026-08-30T09:00:00+00:00'),
        );
    }
}
