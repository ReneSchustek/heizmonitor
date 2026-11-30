<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Repository\PasskeyRepository;
use App\Security\Passkey\PasskeyUserEntityRepository;
use App\Security\TwoFactor\TwoFactorPersister;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Die Ablage der Passkeys von der Seite der Bibliothek aus.
 *
 * Was durch die Anmeldung hindurch bereits belegt ist, steht in `PasskeyLoginTest`. Hier
 * geht es um die Ränder: unbekannte Kennungen, fremde Modelle, entfernte Schlüssel.
 */
final class PasskeyStorageTest extends KernelTestCase
{
    use CreatesUsers;

    /** Ein Gerät, das sich nicht zu erkennen gibt — der Regelfall bei Passkeys. */
    private const string NO_DEVICE = '00000000-0000-0000-0000-000000000000';

    public function testFindsEveryPasskeyOfAnAccount(): void
    {
        self::bootKernel();
        $user = $this->createUser('mehrere@example.org');
        $this->givePasskey('erster', (string) $user->getId());
        $this->givePasskey('zweiter', (string) $user->getId());

        $entity = $this->userEntities()->findOneByUsername('mehrere@example.org');
        self::assertNotNull($entity);

        self::assertCount(2, $this->passkeys()->findAllForUserEntity($entity));
    }

    public function testAnUnknownCredentialIsNotFound(): void
    {
        self::bootKernel();

        self::assertNull($this->passkeys()->findOneByCredentialId('gibt-es-nicht'));
    }

    public function testAKnownCredentialComesBackReadable(): void
    {
        self::bootKernel();
        $user = $this->createUser('lesbar-passkey@example.org');
        $this->givePasskey('wiederlesbar', (string) $user->getId());

        $record = $this->passkeys()->findOneByCredentialId('wiederlesbar');

        self::assertNotNull($record);
        self::assertSame((string) $user->getId(), $record->userHandle);
        self::assertSame(base64_encode('wiederlesbar'), $this->passkeys()->findOwnedBy($user)[0]->getCredentialId());
    }

    public function testAPasskeyWithoutAnAccountIsNotStored(): void
    {
        self::bootKernel();

        // Ein Schlüssel, der auf ein Konto zeigt, das es nicht gibt, ließe sich nirgends
        // zuordnen — er wird verworfen statt gespeichert.
        $this->givePasskey('verwaist', '999999');

        self::assertNull($this->passkeys()->findOneByCredentialId('verwaist'));
    }

    public function testAUsedPasskeyIsWrittenBack(): void
    {
        self::bootKernel();
        $user = $this->createUser('wiederholt@example.org');
        $this->givePasskey('mehrfach', (string) $user->getId());

        // Beim zweiten Mal ist der Schlüssel bekannt: Der Zähler wird fortgeschrieben,
        // kein zweiter Datensatz angelegt.
        $this->givePasskey('mehrfach', (string) $user->getId());

        self::assertSame(1, $this->passkeys()->countOwnedBy($user));
        self::assertNotNull($this->passkeys()->findOwnedBy($user)[0]->getLastUsedAt());
    }

    public function testARemovedPasskeyIsGone(): void
    {
        self::bootKernel();
        $user = $this->createUser('weg@example.org');
        $this->givePasskey('einziger', (string) $user->getId());

        $this->passkeys()->remove($this->passkeys()->findOwnedBy($user)[0]);

        self::assertSame(0, $this->passkeys()->countOwnedBy($user));
    }

    public function testAnUnknownAccountHasNoEntity(): void
    {
        self::bootKernel();

        self::assertNull($this->userEntities()->findOneByUsername('niemand@example.org'));
        self::assertNull($this->userEntities()->findOneByUserHandle('999999'));
    }

    public function testAHandleThatIsNoNumberIsNoAccount(): void
    {
        self::bootKernel();

        // Die Kennung kommt vom Gerät und ist damit Fremdeingabe. Sie wird geprüft, bevor
        // sie in eine Abfrage geht.
        self::assertNull($this->userEntities()->findOneByUserHandle('../../etc/passwd'));
    }

    public function testAnAccountIsDescribedByItsNumber(): void
    {
        self::bootKernel();
        $user = $this->createUser('kennung@example.org');

        $entity = $this->userEntities()->findOneByUserHandle((string) $user->getId());

        self::assertNotNull($entity);
        self::assertSame('kennung@example.org', $entity->name);
    }

    public function testTheSecondFactorPersisterRefusesAForeignModel(): void
    {
        self::bootKernel();

        $this->expectException(\LogicException::class);

        $this->service(TwoFactorPersister::class)->persist(new \stdClass());
    }

    /**
     * Legt einen Passkey über denselben Weg an, den auch das Gerät nimmt. Ein von Hand
     * zusammengesetzter Datensatz ließe sich nicht wieder lesen — und genau das Lesen ist
     * hier die Frage.
     */
    private function givePasskey(string $credentialId, string $userHandle): void
    {
        $this->passkeys()->saveCredentialRecord(PublicKeyCredentialSource::create(
            $credentialId,
            'public-key',
            [],
            'none',
            EmptyTrustPath::create(),
            Uuid::fromString(self::NO_DEVICE),
            'public-key-bytes',
            $userHandle,
            0,
        ));
    }

    private function passkeys(): PasskeyRepository
    {
        return $this->service(PasskeyRepository::class);
    }

    private function userEntities(): PasskeyUserEntityRepository
    {
        return $this->service(PasskeyUserEntityRepository::class);
    }
}
