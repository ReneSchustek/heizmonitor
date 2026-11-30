<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\SecretCipher;
use PHPUnit\Framework\TestCase;

/**
 * Die Verschlüsselung der Geheimnisse, die im Klartext gebraucht werden.
 *
 * Der wichtigste Fall ist der letzte: Ein Geheimtext, der nicht zum Schlüssel passt, darf
 * nicht als leeres Geheimnis durchgehen. Sonst hätte ein Wechsel des Anwendungsgeheimnisses
 * den zweiten Faktor aller Konten stillschweigend abgeschaltet.
 */
final class SecretCipherTest extends TestCase
{
    private const string SECRET = 'ein-anwendungsgeheimnis';

    public function testDecryptReturnsWhatWasEncrypted(): void
    {
        $cipher = new SecretCipher(self::SECRET);

        $result = $cipher->decrypt($cipher->encrypt('JBSWY3DPEHPK3PXP'));

        self::assertSame('JBSWY3DPEHPK3PXP', $result);
    }

    public function testEncryptProducesADifferentTextEachTime(): void
    {
        $cipher = new SecretCipher(self::SECRET);

        // Gleicher Klartext, gleicher Schlüssel — und trotzdem zwei Geheimtexte. Sonst
        // verriete die Ablage, welche Konten dasselbe Geheimnis führen.
        self::assertNotSame($cipher->encrypt('gleich'), $cipher->encrypt('gleich'));
    }

    public function testDecryptHandlesAnEmptyValue(): void
    {
        $cipher = new SecretCipher(self::SECRET);

        self::assertSame('', $cipher->decrypt($cipher->encrypt('')));
    }

    public function testDecryptRefusesTextFromAnotherKey(): void
    {
        $ciphertext = (new SecretCipher('ein-anderes-geheimnis'))->encrypt('JBSWY3DPEHPK3PXP');

        self::assertNull((new SecretCipher(self::SECRET))->decrypt($ciphertext));
    }

    public function testDecryptRefusesAlteredText(): void
    {
        $cipher = new SecretCipher(self::SECRET);
        $ciphertext = $cipher->encrypt('JBSWY3DPEHPK3PXP');

        [$fingerprint, $sealed] = explode(':', $ciphertext, 2);
        $raw = base64_decode($sealed, true);
        self::assertIsString($raw);
        $raw[\strlen($raw) - 1] = 'A' === $raw[\strlen($raw) - 1] ? 'B' : 'A';

        self::assertNull($cipher->decrypt($fingerprint.':'.base64_encode($raw)));
    }

    public function testEveryTextNamesTheKeyItBelongsTo(): void
    {
        $cipher = new SecretCipher(self::SECRET);

        // Nicht der Schlüssel steht vorn, sondern ein Abdruck davon. Er sagt nur, ob zwei
        // Geheimtexte zum selben Schlüssel gehören — und genau das braucht der
        // Umschlüsselungsbefehl.
        self::assertTrue($cipher->knows($cipher->encrypt('geheim')));
        self::assertFalse($cipher->knows((new SecretCipher('ein-anderes-geheimnis'))->encrypt('geheim')));
    }

    public function testTheFingerprintDoesNotContainTheKey(): void
    {
        $cipher = new SecretCipher(self::SECRET);

        self::assertSame(8, \strlen($cipher->fingerprint()));
        self::assertStringNotContainsString(self::SECRET, $cipher->fingerprint());
    }

    public function testDecryptRefusesTextThatIsNoText(): void
    {
        $cipher = new SecretCipher(self::SECRET);

        self::assertNull($cipher->decrypt('kein gültiger Geheimtext'));
        self::assertNull($cipher->decrypt(base64_encode('zu kurz')));
    }
}
