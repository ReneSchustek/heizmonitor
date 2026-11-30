<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Property;
use App\Entity\User;
use App\Enum\CourseMetric;
use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Service\DashboardPreferences;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Was ein Konto an seiner Übersicht einstellt.
 *
 * Je Konto und nicht für alle. Zwei Personen sehen dieselben Zahlen; dass eine sich die
 * Ventilstellung dazuholt oder die Kacheln anders ordnet, geht die andere nichts an. Das
 * prüfen die Tests mit zwei Konten, nicht mit einem.
 */
final class DashboardPreferenceTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testWithoutAChoiceTheStandardSeriesAreDrawn(): void
    {
        $client = $this->signedIn('ohne@example.org');
        $this->house();

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('input[name="reihe[]"][value="temperature"][checked]'));
        self::assertCount(1, $crawler->filter('input[name="reihe[]"][value="target"][checked]'));
        self::assertCount(0, $crawler->filter('input[name="reihe[]"][value="valve"][checked]'));
    }

    public function testAChoiceIsKeptForTheNextVisit(): void
    {
        $client = $this->signedIn('auswahl@example.org');
        $this->house();

        $client->request('POST', '/reihen', [
            'reihe' => ['temperature', 'valve', 'outside'],
            '_token' => $this->token($client, 'form[action="/reihen"] input[name="_token"]'),
        ]);

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('input[name="reihe[]"][value="valve"][checked]'));
        self::assertCount(1, $crawler->filter('input[name="reihe[]"][value="outside"][checked]'));
        self::assertCount(0, $crawler->filter('input[name="reihe[]"][value="target"][checked]'));
    }

    public function testTheChoiceOfOneAccountDoesNotReachTheOther(): void
    {
        $property = $this->house();
        $first = $this->createUser('erste@example.org', UserRole::Admin);
        $second = $this->createUser('zweite@example.org', UserRole::Admin);

        $preferences = $this->preferences();
        $preferences->chooseMetrics($first, $property, [CourseMetric::Valve]);

        self::assertSame([CourseMetric::Valve], $preferences->metricsFor($first, $property));
        // Wer nichts eingestellt hat, bekommt die Vorgabe und nicht die Wahl des anderen.
        self::assertSame(CourseMetric::standard(), $preferences->metricsFor($second, $property));
    }

    public function testTheOrderOfOneAccountDoesNotReachTheOther(): void
    {
        $property = $this->house();
        $first = $this->createUser('ordnet@example.org', UserRole::Admin);
        $second = $this->createUser('ordnet-nicht@example.org', UserRole::Admin);

        $preferences = $this->preferences();
        $preferences->chooseOrder($first, $property, [3, 1, 2]);

        self::assertSame([3, 1, 2], $preferences->orderFor($first, $property));
        self::assertSame([], $preferences->orderFor($second, $property));
    }

    public function testAnUnknownSeriesFallsBackToTheStandardInsteadOfDrawingNothing(): void
    {
        $property = $this->house();
        $user = $this->createUser('unfug@example.org', UserRole::Admin);

        $preferences = $this->preferences();
        $preferences->chooseMetrics($user, $property, CourseMetric::fromValues(['gibtesnicht']));

        // Eine leere Zeichnung wäre die Folge eines Tippfehlers, und niemand wüsste, warum.
        self::assertSame(CourseMetric::standard(), $preferences->metricsFor($user, $property));
    }

    public function testDraggingStoresTheOrder(): void
    {
        $client = $this->signedIn('zieht@example.org');
        $property = $this->house();
        $unit = $this->createUnit($property, 'Wohnung');
        $bad = $this->createRoom($unit, 'Bad');
        $kueche = $this->createRoom($unit, 'Küche');

        $client->request('POST', '/kacheln/reihenfolge', [
            'raum' => [(string) $kueche->getId(), (string) $bad->getId()],
            '_token' => $this->orderToken($client),
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(
            [$kueche->getId(), $bad->getId()],
            $this->preferences()->orderFor($this->currentUser('zieht@example.org'), $property),
        );
    }

    private function house(): Property
    {
        return $this->createProperty('Haus');
    }

    private function preferences(): DashboardPreferences
    {
        return $this->service(DashboardPreferences::class);
    }

    private function currentUser(string $email): User
    {
        $user = $this->service(UserRepository::class)->findOneByEmail($email);
        \assert($user instanceof User);

        return $user;
    }

    /**
     * Die Marke des gesuchten Formulars — nicht die erste beste auf der Seite.
     */
    private function token(KernelBrowser $client, string $selector): string
    {
        $crawler = $client->request('GET', '/');

        return (string) $crawler->filter($selector)->attr('value');
    }

    /**
     * Die Marke der Reihenfolge steht als Datenwert am Raster, nicht in einem Formular.
     */
    private function orderToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/');

        return (string) $crawler->filter('.courses')->attr('data-sortable-token-value');
    }

    private function signedIn(string $email): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser($email, UserRole::Admin));

        return $client;
    }
}
