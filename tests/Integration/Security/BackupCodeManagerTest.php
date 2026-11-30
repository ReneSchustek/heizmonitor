<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Security\TwoFactor\BackupCodeManager;
use App\Tests\Support\CreatesUsers;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Ersatzcodes: erzeugen, einlösen, verbrauchen.
 */
final class BackupCodeManagerTest extends KernelTestCase
{
    use CreatesUsers;

    public function testGeneratesTheAgreedNumberOfDistinctCodes(): void
    {
        self::bootKernel();
        $codes = $this->manager()->generate($this->createUser('codes@example.org'));

        self::assertCount(BackupCodeManager::CODE_COUNT, $codes);
        self::assertSame($codes, array_values(array_unique($codes)));
    }

    public function testAcceptsEveryGeneratedCode(): void
    {
        self::bootKernel();
        $user = $this->createUser('alle@example.org');

        foreach ($this->manager()->generate($user) as $code) {
            self::assertTrue($this->manager()->isBackupCode($user, $code));
        }
    }

    public function testRejectsACodeThatWasNeverIssued(): void
    {
        self::bootKernel();
        $user = $this->createUser('fremd@example.org');
        $this->manager()->generate($user);

        self::assertFalse($this->manager()->isBackupCode($user, 'ZZZZZZZZZZ'));
        self::assertFalse($this->manager()->isBackupCode($user, ''));
    }

    public function testAcceptsTheCodeAsItIsPrinted(): void
    {
        self::bootKernel();
        $user = $this->createUser('geschrieben@example.org');
        $code = $this->manager()->generate($user)[0];

        // So steht er auf dem Bildschirm: in zwei Gruppen, mit Bindestrich.
        $written = mb_strtolower(substr($code, 0, 5).'-'.substr($code, 5));

        self::assertTrue($this->manager()->isBackupCode($user, $written));
    }

    public function testAUsedCodeIsUsedUp(): void
    {
        self::bootKernel();
        $user = $this->createUser('verbraucht@example.org');
        $codes = $this->manager()->generate($user);

        $this->manager()->invalidateBackupCode($user, $codes[0]);

        self::assertFalse($this->manager()->isBackupCode($user, $codes[0]));
        self::assertTrue($this->manager()->isBackupCode($user, $codes[1]));
        self::assertSame(BackupCodeManager::CODE_COUNT - 1, $user->countBackupCodes());
    }

    public function testNewCodesRevokeTheOldOnes(): void
    {
        self::bootKernel();
        $user = $this->createUser('erneuert@example.org');
        $old = $this->manager()->generate($user);

        $this->manager()->generate($user);

        self::assertFalse($this->manager()->isBackupCode($user, $old[0]));
    }

    public function testAForeignAccountModelHasNoBackupCodes(): void
    {
        self::bootKernel();

        // Das Bundle reicht ein `object` durch. Was kein Konto dieser Anwendung ist, hat
        // hier auch keine Codes — und bekommt erst recht keine gelöscht.
        self::assertFalse($this->manager()->isBackupCode(new \stdClass(), 'ZZZZZZZZZZ'));

        $this->manager()->invalidateBackupCode(new \stdClass(), 'ZZZZZZZZZZ');
    }

    public function testTheCodesAreNotReadableInTheDatabase(): void
    {
        self::bootKernel();
        $user = $this->createUser('gehasht@example.org');
        $code = $this->manager()->generate($user)[0];

        $stored = $this->service(Connection::class)
            ->fetchOne('SELECT backup_codes FROM app_user WHERE id = ?', [$user->getId()]);

        self::assertIsString($stored);
        self::assertStringNotContainsString($code, $stored);
    }

    private function manager(): BackupCodeManager
    {
        return $this->service(BackupCodeManager::class);
    }
}
