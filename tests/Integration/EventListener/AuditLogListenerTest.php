<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\AuditLog;
use App\Enum\AuditAction;
use App\Repository\AuditLogFilter;
use App\Repository\AuditLogRepository;
use App\Repository\UserRepository;
use App\Service\SettingService;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Das Änderungsprotokoll an der Stelle, an der es entsteht.
 *
 * Zwei Aussagen tragen den ganzen Mechanismus: Eine Änderung erzeugt genau einen Eintrag,
 * und eine zurückgenommene Änderung erzeugt keinen. Ohne die zweite wäre das Protokoll
 * eine Liste von Dingen, die vielleicht passiert sind.
 */
final class AuditLogListenerTest extends KernelTestCase
{
    use CreatesUsers;

    public function testAChangeLeavesExactlyOneEntry(): void
    {
        self::bootKernel();
        $user = $this->createUser('protokoll@example.org');

        $user->setDisplayName('Neuer Name');
        $this->service(UserRepository::class)->save($user);

        $entries = $this->entriesFor('user', (string) $user->getId(), AuditAction::Updated);

        self::assertCount(1, $entries);
        self::assertSame(
            ['old' => 'Konto protokoll@example.org', 'new' => 'Neuer Name'],
            $entries[0]->getChanges()['displayName'] ?? null,
        );
    }

    public function testCreatingAnAccountIsRecorded(): void
    {
        self::bootKernel();
        $user = $this->createUser('angelegt@example.org');

        $entries = $this->entriesFor('user', (string) $user->getId(), AuditAction::Created);

        self::assertCount(1, $entries);
        self::assertSame('angelegt@example.org', $entries[0]->getChanges()['email']['new'] ?? null);
    }

    public function testTheEntryNamesWhoDidIt(): void
    {
        self::bootKernel();
        $actor = $this->createUser('urheber@example.org');

        $entries = $this->entriesFor('user', (string) $actor->getId(), AuditAction::Created);

        // Auf der Konsole und in dieser Testreihe ist niemand angemeldet. Das steht als
        // solches im Eintrag und nicht als erfundener Urheber.
        self::assertNull($entries[0]->getActorLabel());
    }

    public function testASecretIsNotedButNotShown(): void
    {
        self::bootKernel();
        $user = $this->createUser('geheimnis@example.org');

        $user->setPassword('ein-anderer-hash');
        $this->service(UserRepository::class)->save($user);

        $changes = $this->entriesFor('user', (string) $user->getId(), AuditAction::Updated)[0]->getChanges();

        // Dass jemand das Kennwort gewechselt hat, ist die Auskunft. Welcher Hash dabei
        // herauskam, ist keine.
        self::assertArrayHasKey('password', $changes);
        self::assertSame(['old' => '***', 'new' => '***'], $changes['password']);
    }

    public function testAnAutomaticFieldLeavesNoEntry(): void
    {
        self::bootKernel();
        $user = $this->createUser('anmeldung@example.org');
        $before = $this->countFor('user', (string) $user->getId());

        // Der Zeitpunkt der letzten Anmeldung schreibt sich bei jeder Anmeldung fort. Ein
        // Eintrag je Anmeldung ersäufte die Einträge, auf die es ankommt.
        $user->setLastLoginAt($this->service(ClockInterface::class)->now());
        $this->service(UserRepository::class)->save($user);

        self::assertSame($before, $this->countFor('user', (string) $user->getId()));
    }

    public function testAChangedSettingIsRecorded(): void
    {
        self::bootKernel();

        $this->service(SettingService::class)->set('billing.currency', 'CHF', null);

        $entries = $this->service(AuditLogRepository::class)
            ->findPage(new AuditLogFilter(subjectType: 'setting'), 1);

        self::assertCount(1, $entries);
        self::assertSame('CHF', $entries[0]->getChanges()['value']['new'] ?? null);
    }

    public function testAWithdrawnChangeLeavesNothingBehind(): void
    {
        self::bootKernel();
        $user = $this->createUser('abbruch@example.org');
        $before = $this->countFor('user', (string) $user->getId());

        $manager = $this->service(EntityManagerInterface::class);
        // Die Testreihe läuft bereits in einer Transaktion; diese hier ist die zweite. DBAL
        // legt dafür einen Sicherungspunkt an.
        $connection = $manager->getConnection();
        $connection->beginTransaction();

        $user->setDisplayName('Wird zurückgenommen');
        $manager->flush();
        $connection->rollBack();

        $manager->clear();

        // Der Eintrag entsteht in derselben Transaktion wie die Änderung. Wird sie
        // zurückgenommen, geht er mit — sonst berichtete das Protokoll von etwas, das nie
        // stattgefunden hat.
        self::assertSame($before, $this->countFor('user', (string) $user->getId()));
    }

    /**
     * @return list<AuditLog>
     */
    private function entriesFor(string $subjectType, string $subjectId, AuditAction $action): array
    {
        $entries = [];

        foreach ($this->service(AuditLogRepository::class)->findBy(['subjectType' => $subjectType, 'subjectId' => $subjectId]) as $entry) {
            if ($action === $entry->getAction()) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function countFor(string $subjectType, string $subjectId): int
    {
        return $this->service(AuditLogRepository::class)->count(['subjectType' => $subjectType, 'subjectId' => $subjectId]);
    }
}
