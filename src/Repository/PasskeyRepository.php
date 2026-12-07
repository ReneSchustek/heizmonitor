<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Passkey;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Webauthn\Bundle\Repository\CanSaveCredentialRecord;
use Webauthn\Bundle\Repository\CredentialRecordRepositoryInterface;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Die Ablage der Passkeys.
 *
 * Nach außen spricht sie die Sprache der Bibliothek, innen liegt eine gewöhnliche
 * Entität. Serialisiert wird über `PublicKeyCredentialSource` und nicht über die neuere
 * Oberklasse: Nur für diese Klasse bringt das Bundle einen Serialisierer mit.
 *
 * @extends ServiceEntityRepository<Passkey>
 */
class PasskeyRepository extends ServiceEntityRepository implements CredentialRecordRepositoryInterface, CanSaveCredentialRecord
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly UserRepository $users,
        private readonly SerializerInterface $serializer,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct($registry, Passkey::class);
    }

    /**
     * @return list<CredentialRecord>
     */
    public function findAllForUserEntity(PublicKeyCredentialUserEntity $publicKeyCredentialUserEntity): array
    {
        $records = [];

        foreach ($this->findBy(['user' => (int) $publicKeyCredentialUserEntity->id]) as $passkey) {
            $records[] = $this->toRecord($passkey);
        }

        return $records;
    }

    public function findOneByCredentialId(string $publicKeyCredentialId): ?CredentialRecord
    {
        $passkey = $this->findOneBy(['credentialId' => self::identify($publicKeyCredentialId)]);

        return null === $passkey ? null : $this->toRecord($passkey);
    }

    /**
     * Wird zweimal aufgerufen: einmal beim Anlegen und danach nach jeder Anmeldung, weil
     * der Zähler des Schlüssels weitergelaufen ist.
     */
    public function saveCredentialRecord(CredentialRecord $credentialRecord): void
    {
        $source = PublicKeyCredentialSource::fromCredentialRecord($credentialRecord);
        $identifier = self::identify($source->publicKeyCredentialId);
        $record = $this->serializer->serialize($source, 'json');
        $existing = $this->findOneBy(['credentialId' => $identifier]);

        if (null !== $existing) {
            $existing->refresh($record, $this->clock->now());
            $this->store($existing);

            return;
        }

        $owner = $this->users->find((int) $source->userHandle);

        // Ein Schlüssel ohne Konto lässt sich nirgends zuordnen. Er wird verworfen statt
        // gespeichert — sonst läge ein Anmeldeweg herum, der niemandem gehört.
        if (null === $owner) {
            $this->logger->error('Ein Passkey nennt ein Konto, das es nicht gibt.', [
                'userHandle' => $source->userHandle,
            ]);

            return;
        }

        $this->store(new Passkey($owner, $identifier, $this->defaultName(), $record, $this->clock->now()));
    }

    /**
     * @return list<Passkey>
     */
    public function findOwnedBy(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'ASC']);
    }

    public function countOwnedBy(User $user): int
    {
        return $this->count(['user' => $user]);
    }

    public function store(Passkey $passkey): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($passkey);
        $manager->flush();
    }

    public function remove(Passkey $passkey): void
    {
        $manager = $this->getEntityManager();
        $manager->remove($passkey);
        $manager->flush();
    }

    private function toRecord(Passkey $passkey): CredentialRecord
    {
        return $this->serializer->deserialize($passkey->getRecord(), PublicKeyCredentialSource::class, 'json');
    }

    /**
     * Der Name, unter dem ein frischer Passkey zuerst erscheint. Umbenennen geht im
     * Profil — beim Anlegen ist der Browser an der Reihe, nicht die Anwendung.
     */
    private function defaultName(): string
    {
        return $this->translator->trans('passkey.default_name', [
            '%date%' => (string) \IntlDateFormatter::formatObject($this->clock->now(), [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE], $this->translator->getLocale()),
        ]);
    }

    private static function identify(string $rawCredentialId): string
    {
        return base64_encode($rawCredentialId);
    }
}
