<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Repository\UserRepository;
use App\Security\TwoFactor\TwoFactorPersister;
use App\Tests\Support\CreatesUsers;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Der Weg des Geheimnisses in die Ablage und zurück.
 *
 * Geprüft wird beides zusammen, weil beides zusammengehört: Was verschlüsselt hineingeht,
 * muss lesbar zurückkommen — und was in der Tabelle steht, darf niemandem nützen, der sie
 * liest.
 */
final class TwoFactorSecretsTest extends KernelTestCase
{
    use CreatesUsers;

    public function testTheStoredSecretIsUnreadable(): void
    {
        self::bootKernel();
        $user = $this->createUser('geheim@example.org');
        $this->enableTotp($user);

        $stored = $this->service(Connection::class)
            ->fetchOne('SELECT totp_secret FROM app_user WHERE id = ?', [$user->getId()]);

        self::assertIsString($stored);
        self::assertStringNotContainsString(self::TEST_TOTP_SECRET, $stored);
    }

    public function testTheSecretIsReadableAgainAfterLoading(): void
    {
        self::bootKernel();
        $user = $this->createUser('lesbar@example.org');
        $this->enableTotp($user);
        $id = $user->getId();

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->service(UserRepository::class)->find($id);

        self::assertNotNull($reloaded);
        self::assertSame(self::TEST_TOTP_SECRET, $reloaded->getTotpSecret());
        self::assertNotNull($reloaded->getTotpAuthenticationConfiguration());
    }

    public function testAnUnreadableSecretSurvivesALaterSave(): void
    {
        // Nach einem Wechsel des Anwendungsgeheimnisses darf kein Speichern den Geheimtext
        // verwerfen: Mit dem alten Schlüssel ließe er sich sonst nie mehr lesen.
        self::bootKernel();
        $user = $this->createUser('unlesbar@example.org');
        $this->enableTotp($user);
        $id = $user->getId();
        $connection = $this->service(Connection::class);
        $connection->executeStatement('UPDATE app_user SET totp_secret = ? WHERE id = ?', ['00000000:fremd', $id]);

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->service(UserRepository::class)->find($id);
        self::assertNotNull($reloaded);
        $this->service(TwoFactorPersister::class)->persist($reloaded);

        self::assertSame('00000000:fremd', $connection->fetchOne('SELECT totp_secret FROM app_user WHERE id = ?', [$id]));
    }

    public function testTurningTheTimeCodeOffLeavesNothingBehind(): void
    {
        self::bootKernel();
        $user = $this->createUser('abschalten@example.org');
        $this->enableTotp($user);

        $user->disableTotpAuthentication();
        $this->service(TwoFactorPersister::class)->persist($user);

        $stored = $this->service(Connection::class)
            ->fetchOne('SELECT totp_secret FROM app_user WHERE id = ?', [$user->getId()]);

        self::assertNull($stored);
        self::assertFalse($user->isTotpAuthenticationEnabled());
    }
}
