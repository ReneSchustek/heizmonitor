<?php

declare(strict_types=1);

namespace App\Tests\Integration\Port;

use App\Enum\DocumentTextOrigin;
use App\Integration\Fake\FakeBillingDocumentParser;
use App\Integration\Fake\FakeNotificationProvider;
use App\Integration\Fake\FakeWeatherProvider;
use App\Integration\Fake\PlainTextReader;
use App\Port\Dto\Notification;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\UnexpectedResponseException;
use App\ValueObject\DocumentPage;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die drei übrigen Attrappen: Wetter, Abrechnung, Benachrichtigung.
 *
 * Mit ihnen lässt sich die Anwendung ohne Hardware, ohne Wetterdienst und ohne echte
 * Abrechnung entwickeln und testen.
 */
final class FakeProvidersTest extends KernelTestCase
{
    public function testTheWeatherFollowsTheSeasons(): void
    {
        self::bootKernel();
        $weather = $this->weather();

        $january = $weather->fetchDaily(new \DateTimeImmutable('2026-01-15'), new \DateTimeImmutable('2026-01-15'), 'zuhause');
        $july = $weather->fetchDaily(new \DateTimeImmutable('2026-07-15'), new \DateTimeImmutable('2026-07-15'), 'zuhause');

        // Ein Jahresgang, kein Rauschen: An Zufallszahlen ließe sich keine Auswertung
        // erproben, die Verbrauch gegen Außentemperatur stellt.
        self::assertLessThan($july[0]->mean, $january[0]->mean);
    }

    public function testEveryDayOfThePeriodIsThereExactlyOnce(): void
    {
        self::bootKernel();

        $days = $this->weather()->fetchDaily(new \DateTimeImmutable('2026-03-01'), new \DateTimeImmutable('2026-03-07'), 'zuhause');

        self::assertCount(7, $days);
        self::assertSame('2026-03-07', $days[6]->date->format('Y-m-d'));
    }

    public function testEveryDayNamesItsSource(): void
    {
        self::bootKernel();

        $days = $this->weather()->fetchDaily(new \DateTimeImmutable('2026-03-01'), new \DateTimeImmutable('2026-03-01'), 'zuhause');

        // Ein Verbrauch, der gegen eine Außentemperatur gestellt wird, ist nur so belastbar
        // wie die Angabe, woher diese Temperatur kommt.
        self::assertNotSame('', $days[0]->source);
    }

    public function testTheWeatherCanMisbehaveOnRequest(): void
    {
        self::bootKernel();
        $weather = $this->weather();
        $weather->failWith(new NotReachableException('Der Dienst antwortet nicht.'));

        $this->expectException(NotReachableException::class);

        $weather->fetchDaily(new \DateTimeImmutable('2026-03-01'), new \DateTimeImmutable('2026-03-01'), 'zuhause');
    }

    public function testEveryReadValueNamesItsPlaceInTheDocument(): void
    {
        self::bootKernel();
        $values = $this->parser()->parse($this->pagesOf("Gesamtverbrauch: 1284\nAnteil Heizung: 812\n\nkeine Wertzeile\n"));

        // Kein importierter Wert ohne Quelle: Datei, Zeile und der Ausschnitt gehören dazu.
        self::assertCount(2, $values);
        self::assertSame('Gesamtverbrauch', $values[0]->key);
        self::assertSame(1, $values[0]->page);
    }

    public function testALineWithoutAValueIsSkippedInsteadOfGuessed(): void
    {
        self::bootKernel();
        $values = $this->parser()->parse($this->pagesOf("nur Text ohne Trennzeichen\nSumme: 5\n"));

        self::assertCount(1, $values);
        self::assertSame('Summe', $values[0]->key);
    }

    public function testTheParserOnlyClaimsWhatItCanRead(): void
    {
        self::bootKernel();

        self::assertFalse($this->parser()->supports([new DocumentPage(1, 'eine-rechnung.pdf', 'Summe: 1', DocumentTextOrigin::Read)]));
        self::assertTrue($this->parser()->supports($this->pagesOf("Summe: 1\n")));
    }

    public function testANotificationIsKeptInsteadOfSent(): void
    {
        self::bootKernel();
        $provider = $this->notifications();

        $provider->handle('mail');
        $provider->send(new Notification('mail', 'wer@example.org', 'Betreff', 'Text'));

        self::assertCount(1, $provider->sent());
        self::assertSame('Betreff', $provider->sent()[0]->subject);
    }

    public function testTheNotificationProviderSaysWhichChannelItServes(): void
    {
        self::bootKernel();

        $provider = $this->notifications();

        // Sie zieht keinen Weg von sich aus an sich: Sonst ginge in der Entwicklungsumgebung
        // kein echter Testversand mehr hinaus, und niemand merkte es.
        self::assertFalse($provider->supports('mail'));

        $provider->handle('mail');

        self::assertTrue($provider->supports('mail'));
        self::assertFalse($provider->supports('rauchzeichen'));
        self::assertNotSame('', $provider->name());
        self::assertGreaterThan(0, $provider->timeout());
    }

    public function testAFileThatCannotBeReadIsReported(): void
    {
        self::bootKernel();

        $this->expectException(UnexpectedResponseException::class);

        // Eine Datei, die es nicht gibt, wird gemeldet und nicht als leere Abrechnung
        // ausgegeben — eine Abrechnung ohne Werte sähe aus wie eine mit lauter Nullen.
        $this->textSource()->pages(sys_get_temp_dir().'/gibt-es-nicht.abrechnung.txt', 10);
    }

    /**
     * Der Seitentext einer Textdatei — so, wie die Quelle ihn liefert.
     *
     * @return list<DocumentPage>
     */
    private function pagesOf(string $content): array
    {
        $path = $this->writeDocument($content);

        try {
            return [new DocumentPage(1, basename($path), $this->textSource()->pages($path, 10)[0], DocumentTextOrigin::Read)];
        } finally {
            unlink($path);
        }
    }

    private function writeDocument(string $content): string
    {
        // Ein eigener Name je Aufruf: Zwei Läufe nebeneinander überschrieben sich sonst die Datei.
        $path = sys_get_temp_dir().'/heizmonitor-test-'.bin2hex(random_bytes(6)).'.abrechnung.txt';
        file_put_contents($path, $content);

        return $path;
    }

    private function textSource(): PlainTextReader
    {
        $service = static::getContainer()->get(PlainTextReader::class);
        self::assertInstanceOf(PlainTextReader::class, $service);

        return $service;
    }

    private function weather(): FakeWeatherProvider
    {
        $service = static::getContainer()->get(FakeWeatherProvider::class);
        self::assertInstanceOf(FakeWeatherProvider::class, $service);

        return $service;
    }

    private function parser(): FakeBillingDocumentParser
    {
        $service = static::getContainer()->get(FakeBillingDocumentParser::class);
        self::assertInstanceOf(FakeBillingDocumentParser::class, $service);

        return $service;
    }

    private function notifications(): FakeNotificationProvider
    {
        $service = static::getContainer()->get(FakeNotificationProvider::class);
        self::assertInstanceOf(FakeNotificationProvider::class, $service);

        return $service;
    }
}
