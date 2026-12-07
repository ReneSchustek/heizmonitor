<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Backup;

use App\Service\Backup\BackupSeal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Verschließen einer Sicherung.
 *
 * Verschlossen wird mit dem öffentlichen, geöffnet mit dem geheimen Teil. Nur so ist die
 * Sicherung auf einem fremden Speicher etwas anderes als eine Kopie der ganzen Anlage: Wer
 * den Rechner übernimmt, übernimmt die Sicherungen nicht mit.
 *
 * Die offene Fassung bleibt nicht liegen. Ein Schloss mit dem Schlüssel daneben ist
 * keines.
 *
 * Ein verändertes Archiv fällt beim Öffnen auf, nicht erst beim Einspielen. Jeder
 * Abschnitt ist für sich beglaubigt.
 */
#[CoversClass(BackupSeal::class)]
final class BackupSealTest extends TestCase
{
    /** Größer als ein Abschnitt: Sonst liefe die Schleife nur einmal. */
    private const int LARGE = 1_400_000;

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function testWithoutAPublicKeyNothingIsSealed(): void
    {
        self::assertFalse((new BackupSeal())->isConfigured());
    }

    public function testAKeyPairIsWrittenAndItsPublicPartHandedBack(): void
    {
        $file = $this->path('keypair');
        $public = (new BackupSeal())->createKeyPair($file);

        self::assertFileExists($file);
        self::assertSame(\SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, \strlen((string) base64_decode($public, true)));
        // Der geheime Teil steht in der Datei und nirgends sonst.
        self::assertStringNotContainsString($public, (string) file_get_contents($file));
    }

    public function testWhatWasSealedComesBackWhole(): void
    {
        $key = $this->path('key');
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));

        $plain = $this->file('backup.zip', random_bytes(self::LARGE));
        $expected = (string) file_get_contents($plain);

        $sealed = $seal->seal($plain);
        $opened = $seal->open($sealed, $key, $this->path('opened.zip'));

        self::assertTrue(BackupSeal::isSealed($sealed));
        // Die offene Fassung ist weg — sie läge sonst neben der verschlossenen.
        self::assertFileDoesNotExist($plain);
        self::assertSame($expected, (string) file_get_contents($opened));
    }

    public function testTheSealedFileLooksNothingLikeTheOriginal(): void
    {
        $key = $this->path('key');
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));
        $plain = $this->file('backup.zip', str_repeat('Wohnzimmer', 500));

        $content = (string) file_get_contents($seal->seal($plain));

        self::assertStringNotContainsString('Wohnzimmer', $content);
        self::assertStringStartsWith('HEIZMONITOR-SEAL-1', $content);
    }

    public function testAnotherKeyDoesNotOpenIt(): void
    {
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($this->path('key')));
        $sealed = $seal->seal($this->file('backup.zip', 'Abzug'));
        $stranger = $this->path('stranger-key');
        (new BackupSeal())->createKeyPair($stranger);

        $this->expectExceptionMessage('öffnet die Sicherung nicht');

        $seal->open($sealed, $stranger, $this->path('opened.zip'));
    }

    public function testATruncatedArchiveIsNoticed(): void
    {
        $key = $this->path('key');
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));
        $sealed = $seal->seal($this->file('backup.zip', str_repeat('Abzug', 100)));

        // Abgeschnitten: Was fehlt, fällt beim Öffnen auf und nicht erst beim Einspielen.
        file_put_contents($sealed, substr((string) file_get_contents($sealed), 0, 200));

        $this->expectExceptionMessage('unvollständig');

        $seal->open($sealed, $key, $this->path('opened.zip'));
    }

    public function testAMissingLastSectionIsNoticed(): void
    {
        $key = $this->path('key');
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));
        $plain = $this->path('plain');
        file_put_contents($plain, random_bytes(self::LARGE));
        $sealed = $seal->seal($plain);

        // Abgeschnitten genau an einer Abschnittsgrenze: Jeder verbliebene Abschnitt ist echt.
        $content = (string) file_get_contents($sealed);
        $head = \strlen("HEIZMONITOR-SEAL-1\n")
            + \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES + \SODIUM_CRYPTO_BOX_SEALBYTES
            + \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
        /** @var array{1: int} $first */
        $first = unpack('N', substr($content, $head, 4));
        file_put_contents($sealed, substr($content, 0, $head + 4 + $first[1]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('unvollständig');

        $seal->open($sealed, $key, $this->path('opened'));
    }

    public function testAChangedArchiveIsNoticed(): void
    {
        $key = $this->path('key');
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));
        $sealed = $seal->seal($this->file('backup.zip', str_repeat('Abzug', 100)));

        $content = (string) file_get_contents($sealed);
        $last = \strlen($content) - 1;
        $content[$last] = \chr(\ord($content[$last]) ^ 1);
        file_put_contents($sealed, $content);

        $this->expectExceptionMessage('beschädigt');

        $seal->open($sealed, $key, $this->path('opened.zip'));
    }

    public function testSomethingThatWasNeverSealedIsRefused(): void
    {
        $key = $this->path('key');
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($key));

        $this->expectExceptionMessage('keine verschlossene Sicherung');

        $seal->open($this->file('backup.zip', str_repeat('Abzug', 100)), $key, $this->path('opened.zip'));
    }

    public function testAKeyFileThatIsNoneIsRefused(): void
    {
        $seal = new BackupSeal((new BackupSeal())->createKeyPair($this->path('key')));
        $sealed = $seal->seal($this->file('backup.zip', 'Abzug'));

        $this->expectExceptionMessage('kein Schlüsselpaar');

        $seal->open($sealed, $this->file('no-key', 'nur Text'), $this->path('opened.zip'));
    }

    public function testAPublicKeyThatIsNoneIsRefused(): void
    {
        $this->expectExceptionMessage('ist keiner');

        (new BackupSeal('kein Schlüssel'))->seal($this->file('backup.zip', 'Abzug'));
    }

    private function file(string $name, string $content): string
    {
        $path = $this->path($name);
        file_put_contents($path, $content);

        return $path;
    }

    private function path(string $name): string
    {
        $path = sys_get_temp_dir().'/heizmonitor-'.uniqid().'-'.$name;
        $this->files[] = $path;
        $this->files[] = $path.BackupSeal::SUFFIX;

        return $path;
    }
}
