<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Das eigene Konto und das Konto anderer in der Oberfläche.
 *
 * Wer fremde Konten bearbeiten darf, entscheidet der Voter und nicht die Menüführung.
 * Die Tests rufen die Adressen deshalb direkt auf, auch ohne Menüeintrag.
 */
final class ProfileControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testShowsTheOwnAccount(): void
    {
        $client = self::createClient();
        $user = $this->createUser('self@example.org');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('self@example.org', $crawler->filter('.page-head__lead')->text());
    }

    public function testSavesTheOwnAccount(): void
    {
        $client = self::createClient();
        $user = $this->createUser('edit@example.org');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil');
        $form = $crawler->filter('form')->form();
        $form['profile[displayName]'] = 'Neuer Name';
        $form['profile[timezone]'] = 'Europe/Vienna';

        $client->submit($form);
        self::assertResponseRedirects('/profil');

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('edit@example.org');

        self::assertNotNull($reloaded);
        self::assertSame('Neuer Name', $reloaded->getDisplayName());
        self::assertSame('Europe/Vienna', $reloaded->getTimezone());
    }

    public function testAViewerIsRefusedOnAForeignAccountEvenWithoutAMenuEntry(): void
    {
        // Kein Verweis führt hierher. Wer die Adresse errät, kommt trotzdem an — und wird
        // vom Voter abgewiesen, nicht von der Menüführung.
        $client = self::createClient();
        $viewer = $this->createUser('viewer@example.org');
        $other = $this->createUser('other@example.org');
        $client->loginUser($viewer);

        $client->request('GET', '/profil/'.$other->getId());

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAViewerIsRefusedOnAWritingRequestToo(): void
    {
        $client = self::createClient();
        $viewer = $this->createUser('viewer2@example.org');
        $other = $this->createUser('other2@example.org');
        $client->loginUser($viewer);

        $client->request('POST', '/profil/'.$other->getId(), ['profile' => ['displayName' => 'Untergeschoben']]);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnAdminMayEditAForeignAccount(): void
    {
        $client = self::createClient();
        $admin = $this->createUser('admin@example.org', UserRole::Admin);
        $other = $this->createUser('other3@example.org');
        $client->loginUser($admin);

        $client->request('GET', '/profil/'.$other->getId());

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testAnAdminStaysOnTheForeignAccountAfterSaving(): void
    {
        // Sonst landete ein Verwalter nach dem Speichern in seinem eigenen Profil und
        // wüsste nicht, ob die Änderung angekommen ist.
        $client = self::createClient();
        $admin = $this->createUser('admin3@example.org', UserRole::Admin);
        $other = $this->createUser('other4@example.org');
        $client->loginUser($admin);

        $crawler = $client->request('GET', '/profil/'.$other->getId());
        $form = $crawler->filter('form')->form();
        $form['profile[displayName]'] = 'Von der Verwaltung gesetzt';

        $client->submit($form);

        self::assertResponseRedirects('/profil/'.$other->getId());

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('other4@example.org');

        self::assertNotNull($reloaded);
        self::assertSame('Von der Verwaltung gesetzt', $reloaded->getDisplayName());
    }

    public function testAnUnknownAccountIsNotFound(): void
    {
        $client = self::createClient();
        $admin = $this->createUser('admin2@example.org', UserRole::Admin);
        $client->loginUser($admin);

        $client->request('GET', '/profil/999999');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testChangesThePassword(): void
    {
        $client = self::createClient();
        $user = $this->createUser('password@example.org');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil/kennwort');
        $form = $crawler->filter('form')->form();
        $form['change_password[currentPassword]'] = self::TEST_PASSWORD;
        $form['change_password[newPassword][first]'] = 'ein-frisches-kennwort-2026';
        $form['change_password[newPassword][second]'] = 'ein-frisches-kennwort-2026';

        $client->submit($form);

        self::assertResponseRedirects('/profil');

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('password@example.org');

        self::assertNotNull($reloaded);
        self::assertTrue($this->service(UserPasswordHasherInterface::class)
            ->isPasswordValid($reloaded, 'ein-frisches-kennwort-2026'));
    }

    public function testRefusesThePasswordChangeWithoutTheCurrentPassword(): void
    {
        $client = self::createClient();
        $user = $this->createUser('password2@example.org');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil/kennwort');
        $form = $crawler->filter('form')->form();
        $form['change_password[currentPassword]'] = 'das-ist-nicht-das-alte';
        $form['change_password[newPassword][first]'] = 'ein-frisches-kennwort-2026';
        $form['change_password[newPassword][second]'] = 'ein-frisches-kennwort-2026';

        $client->submit($form);

        // Kein Redirect: Das Formular kommt mit Fehler zurück.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('password2@example.org');

        self::assertNotNull($reloaded);
        self::assertTrue($this->service(UserPasswordHasherInterface::class)
            ->isPasswordValid($reloaded, self::TEST_PASSWORD));
    }

    public function testRefusesAShortNewPassword(): void
    {
        $client = self::createClient();
        $user = $this->createUser('password3@example.org');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil/kennwort');
        $form = $crawler->filter('form')->form();
        $form['change_password[currentPassword]'] = self::TEST_PASSWORD;
        $form['change_password[newPassword][first]'] = 'kurz';
        $form['change_password[newPassword][second]'] = 'kurz';

        $client->submit($form);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
    }
}
