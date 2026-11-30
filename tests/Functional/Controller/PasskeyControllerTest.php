<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Passkey;
use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\PasskeyRepository;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Umbenennen und Entfernen eines eingetragenen Passkeys.
 *
 * Das Eintragen selbst steht in `PasskeyLoginTest`, wo es mit einem Schlüssel aus Software
 * durchgespielt wird. Hier geht es um die Verwaltung danach, und dafür genügt ein
 * Datensatz in der Ablage.
 */
final class PasskeyControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testTheOwnerCanRenameHisPasskey(): void
    {
        $client = self::createClient();
        $user = $this->createUser('umbenennen@example.org');
        $passkey = $this->givePasskey($user, 'Alter Name');
        $client->loginUser($user);

        $this->submit($client, $passkey, 'umbenennen', ['name' => 'Telefon am Schlüsselbund']);

        self::assertSame('Telefon am Schlüsselbund', $this->reloadPasskey($passkey)->getName());
    }

    public function testANameIsRequired(): void
    {
        $client = self::createClient();
        $user = $this->createUser('namenlos@example.org');
        $passkey = $this->givePasskey($user, 'Bleibt so');
        $client->loginUser($user);

        $this->submit($client, $passkey, 'umbenennen', ['name' => '   ']);

        self::assertSame('Bleibt so', $this->reloadPasskey($passkey)->getName());
    }

    public function testALongNameIsCutToLength(): void
    {
        $client = self::createClient();
        $user = $this->createUser('langer-name@example.org');
        $passkey = $this->givePasskey($user, 'Kurz');
        $client->loginUser($user);

        $this->submit($client, $passkey, 'umbenennen', ['name' => str_repeat('A', 200)]);

        self::assertSame(120, mb_strlen($this->reloadPasskey($passkey)->getName()));
    }

    public function testTheOwnerCanRemoveHisPasskey(): void
    {
        $client = self::createClient();
        $user = $this->createUser('entfernen@example.org');
        $passkey = $this->givePasskey($user, 'Weg damit');
        $client->loginUser($user);

        $this->submit($client, $passkey, 'entfernen', []);

        self::assertSame(0, $this->service(PasskeyRepository::class)->countOwnedBy($user));
    }

    public function testAForeignPasskeyIsNoneOfAnybodyElsesBusiness(): void
    {
        $client = self::createClient();
        $owner = $this->createUser('inhaber@example.org');
        $foreign = $this->givePasskey($owner, 'Fremd');

        // Auch ein Verwalter kommt hier nicht heran: Ein Passkey ist ein Anmeldeweg, kein
        // Kontodatensatz.
        $administrator = $this->createUser('verwalter@example.org', UserRole::Admin);
        $own = $this->givePasskey($administrator, 'Eigener');
        $client->loginUser($administrator);

        // Die Marke stammt aus dem eigenen Formular, abgeschickt wird sie gegen einen
        // fremden Schlüssel. Nur so prüft dieser Test die Zuständigkeit und nicht die Marke.
        $crawler = $client->request('GET', '/profil/zweiter-faktor');
        $token = $crawler->filter('form[action="'.$this->path($own, 'entfernen').'"] input[name="_token"]')->attr('value');

        $client->request('POST', $this->path($foreign, 'entfernen'), ['_token' => (string) $token]);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertSame(1, $this->service(PasskeyRepository::class)->countOwnedBy($owner));
    }

    public function testRemovingNeedsTheFormToken(): void
    {
        $client = self::createClient();
        $user = $this->createUser('ohne-marke@example.org');
        $passkey = $this->givePasskey($user, 'Bleibt');
        $client->loginUser($user);

        $client->request('POST', $this->path($passkey, 'entfernen'), ['_token' => 'erfunden']);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertSame(1, $this->service(PasskeyRepository::class)->countOwnedBy($user));
    }

    public function testTheLastWayIntoAnAccountStays(): void
    {
        $client = self::createClient();
        $user = $this->createUser('nurpasskey@example.org');

        // Ein Konto ohne Kennwort kommt nur noch über seinen Passkey hinein. Wäre der zu
        // entfernen, käme niemand mehr an das Konto — auch kein Verwalter.
        $user->setPassword('');
        $this->service(UserRepository::class)->save($user);
        $passkey = $this->givePasskey($user, 'Der einzige');
        $client->loginUser($user);

        $this->submit($client, $passkey, 'entfernen', []);

        self::assertSame(1, $this->service(PasskeyRepository::class)->countOwnedBy($user));
    }

    public function testTheLastPasskeyGoesWhenAPasswordRemains(): void
    {
        $client = self::createClient();
        $user = $this->createUser('mitkennwort@example.org');
        $passkey = $this->givePasskey($user, 'Einer von einem');
        $client->loginUser($user);

        $this->submit($client, $passkey, 'entfernen', []);

        self::assertSame(0, $this->service(PasskeyRepository::class)->countOwnedBy($user));
    }

    /**
     * Legt einen Passkey in der Ablage an.
     *
     * Der Datensatz der Bibliothek ist hier ein Platzhalter: Umbenennen und Entfernen
     * lesen ihn nicht. Der echte Weg, auf dem er entsteht, wird in `PasskeyLoginTest`
     * durchgespielt.
     */
    private function givePasskey(User $user, string $name): Passkey
    {
        $passkeys = $this->service(PasskeyRepository::class);
        $passkey = new Passkey(
            $user,
            base64_encode($name),
            $name,
            '{}',
            $this->service(ClockInterface::class)->now(),
        );

        $passkeys->store($passkey);

        return $passkey;
    }

    /**
     * @param array<string, string> $fields
     */
    private function submit(KernelBrowser $client, Passkey $passkey, string $action, array $fields): void
    {
        $crawler = $client->request('GET', '/profil/zweiter-faktor');
        $path = $this->path($passkey, $action);
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token, ...$fields]);
    }

    private function path(Passkey $passkey, string $action): string
    {
        return \sprintf('/profil/zweiter-faktor/passkey/%d/%s', (int) $passkey->getId(), $action);
    }

    private function reloadPasskey(Passkey $passkey): Passkey
    {
        $reloaded = $this->service(PasskeyRepository::class)->find((int) $passkey->getId());
        self::assertInstanceOf(Passkey::class, $reloaded);

        return $reloaded;
    }
}
