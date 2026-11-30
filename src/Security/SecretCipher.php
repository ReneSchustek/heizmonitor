<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Verschlüsselt Geheimnisse, die im Klartext gebraucht werden — das gemeinsame Geheimnis
 * eines Zeitcodes lässt sich nicht hashen, es muss zurückgelesen werden können.
 *
 * Der Schlüssel wird aus dem Anwendungsgeheimnis abgeleitet, nicht daneben gelegt: Ein
 * zweites Geheimnis in der Umgebung wäre ein zweites, das verloren gehen kann.
 *
 * Jeder Geheimtext nennt vorn, mit welchem Schlüssel er entstanden ist. Nicht der
 * Schlüssel selbst, sondern ein kurzer Abdruck davon. Das kostet ein paar Zeichen und
 * bringt zwei Dinge: Ein Wechsel des Anwendungsgeheimnisses ist als solcher erkennbar
 * statt als Datenfehler, und `app:secrets:rekey` sieht, was noch umzuschlüsseln ist.
 */
final class SecretCipher
{
    /** Trennt diesen Verwendungszweck von jeder anderen Ableitung aus demselben Geheimnis. */
    private const string DERIVATION_CONTEXT = 'heizmonitor:secret:v1';

    /**
     * So viele Zeichen des Abdrucks stehen vor dem Geheimtext. Acht Hexzeichen (32 Bit)
     * unterscheiden zwei Schlüssel; als Schutz dient der Abdruck nicht.
     */
    private const int FINGERPRINT_LENGTH = 8;

    private const string SEPARATOR = ':';

    private readonly string $key;

    private readonly string $fingerprint;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        string $applicationSecret,
    ) {
        $this->key = hash_hkdf('sha256', $applicationSecret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::DERIVATION_CONTEXT);
        $this->fingerprint = substr(hash('sha256', $this->key), 0, self::FINGERPRINT_LENGTH);
    }

    /**
     * Der Abdruck des Schlüssels. Er verrät nichts über ihn — er sagt nur, ob zwei
     * Geheimtexte zum selben Schlüssel gehören.
     */
    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return $this->fingerprint.self::SEPARATOR.base64_encode($nonce.sodium_crypto_secretbox($plaintext, $nonce, $this->key));
    }

    /**
     * Gibt `null` zurück, wenn der Geheimtext nicht zu diesem Schlüssel gehört oder
     * unterwegs verändert wurde. Beides ist kein Programmfehler, sondern ein
     * Betriebszustand — der Aufrufer entscheidet, was er meldet.
     */
    public function decrypt(string $ciphertext): ?string
    {
        $separator = strpos($ciphertext, self::SEPARATOR);

        if (false === $separator) {
            return null;
        }

        if (!hash_equals($this->fingerprint, substr($ciphertext, 0, $separator))) {
            return null;
        }

        $raw = base64_decode(substr($ciphertext, $separator + 1), true);

        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        $nonce = substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($sealed, $nonce, $this->key);

        return false === $plaintext ? null : $plaintext;
    }

    /**
     * Ob dieser Geheimtext mit diesem Schlüssel entstanden ist. Der Umschlüsselungsbefehl
     * erkennt damit, was noch zu tun ist — ohne es zu versuchen.
     */
    public function knows(string $ciphertext): bool
    {
        return str_starts_with($ciphertext, $this->fingerprint.self::SEPARATOR);
    }
}
