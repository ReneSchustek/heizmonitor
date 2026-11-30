<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\Backup\BackupCodeManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Erzeugt und prüft die Ersatzcodes.
 *
 * Das Prüfen liegt hier und nicht in der Entität, weil ein Ersatzcode einem Kennwort
 * gleichkommt: Er wird mit demselben Verfahren gehasht, das auch für Kennwörter
 * eingestellt ist. Damit erbt er jede spätere Verschärfung — und in der Testreihe die
 * billigen Vorgaben, statt sie eigens nachzubilden.
 */
final readonly class BackupCodeManager implements BackupCodeManagerInterface
{
    /** Genug, um ein verlorenes Telefon zu überbrücken, ohne einen Zettel zu füllen. */
    public const int CODE_COUNT = 8;

    /** Zehn Zeichen aus 32 möglichen ergeben 50 Bit und bleiben auf Papier abschreibbar. */
    private const int CODE_LENGTH = 10;

    /** Ohne 0, 1, I und O — auf Papier sind sie nicht auseinanderzuhalten. */
    private const string ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private PasswordHasherFactoryInterface $hashers,
        private TwoFactorPersister $persister,
    ) {
    }

    /**
     * Erzeugt einen neuen Satz und setzt jeden vorherigen außer Kraft.
     *
     * @return list<string> die Codes im Klartext — sie werden einmal angezeigt und sind
     *                      danach nirgends mehr lesbar
     */
    public function generate(User $user): array
    {
        $hasher = $this->hashers->getPasswordHasher(User::class);

        $codes = [];
        $hashes = [];

        for ($i = 0; $i < self::CODE_COUNT; ++$i) {
            $code = $this->createCode();
            $codes[] = $code;
            $hashes[] = $hasher->hash($code);
        }

        $user->setBackupCodes($hashes);
        $this->persister->persist($user);

        return $codes;
    }

    public function isBackupCode(object $user, string $code): bool
    {
        return null !== $this->findBackupCode($user, $code);
    }

    public function invalidateBackupCode(object $user, string $code): void
    {
        $match = $this->findBackupCode($user, $code);

        if (!$user instanceof User || null === $match) {
            return;
        }

        $codes = $user->getBackupCodes();
        unset($codes[$match]);
        $user->setBackupCodes(array_values($codes));

        $this->persister->persist($user);
    }

    /**
     * Vergleicht der Reihe nach mit jedem Hash. Ein Nachschlagen gibt es nicht: Der Code
     * liegt gehasht, und damit fehlt der Schlüssel, über den sich der passende Eintrag
     * unmittelbar finden ließe.
     */
    private function findBackupCode(object $user, string $code): ?int
    {
        if (!$user instanceof User) {
            return null;
        }

        $normalized = $this->normalize($code);

        if ('' === $normalized) {
            return null;
        }

        $hasher = $this->hashers->getPasswordHasher(User::class);

        foreach ($user->getBackupCodes() as $index => $hash) {
            if ($hasher->verify($hash, $normalized)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Die Anzeige gruppiert den Code mit einem Bindestrich. Wer ihn mitsamt Strich oder in
     * Kleinbuchstaben eintippt, hat trotzdem den richtigen Code eingegeben.
     */
    private function normalize(string $code): string
    {
        return (string) preg_replace('/[^A-Z2-9]/', '', mb_strtoupper(trim($code)));
    }

    private function createCode(): string
    {
        $alphabet = self::ALPHABET;
        $last = \strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
            $code .= $alphabet[random_int(0, $last)];
        }

        return $code;
    }
}
