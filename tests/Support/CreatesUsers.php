<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Security\TwoFactor\TwoFactorPersister;
use OTPHP\TOTP;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Legt Konten für Tests an.
 *
 * Über die echten Dienste, nicht über die Datenbank: Ein von Hand eingefügter Datensatz
 * hätte einen Hash, den die Anwendung nie erzeugt hätte, und der Test prüfte dann etwas
 * anderes als den Betrieb.
 */
trait CreatesUsers
{
    /** Lang genug für die Mindestlänge des Kennwortwechsels. */
    private const string TEST_PASSWORD = 'ein-langes-kennwort';

    /**
     * Ein festes Geheimnis. Ein zufällig erzeugtes machte den Test von der Erzeugung
     * abhängig, die er gar nicht prüfen will.
     */
    private const string TEST_TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    /** Die Gültigkeitsdauer eines Zeitcodes in Sekunden, wie das Konto sie vorgibt. */
    private const int TOTP_PERIOD = 30;

    private function createUser(
        string $email,
        UserRole $role = UserRole::Viewer,
        bool $active = true,
        string $password = self::TEST_PASSWORD,
    ): User {
        $users = $this->service(UserRepository::class);
        $hasher = $this->service(UserPasswordHasherInterface::class);
        $clock = $this->service(ClockInterface::class);

        $user = new User($email, 'Konto '.$email, 'de', 'Europe/Berlin', $clock->now());
        $user->setRoles([$role->role()]);
        $user->setActive($active);
        $user->setPassword($hasher->hashPassword($user, $password));

        $users->save($user);

        return $user;
    }

    /**
     * Schaltet den Zeitcode für ein Konto ein — über denselben Weg, den auch die
     * Oberfläche nimmt, damit das Geheimnis verschlüsselt in der Ablage landet.
     */
    private function enableTotp(User $user): void
    {
        $user->setTotpSecret(self::TEST_TOTP_SECRET);
        $this->service(TwoFactorPersister::class)->persist($user);
    }

    private function totpCodeAt(\DateTimeImmutable $moment): string
    {
        return TOTP::create(self::TEST_TOTP_SECRET, self::TOTP_PERIOD, 'sha1', 6)->at(max(0, $moment->getTimestamp()));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
