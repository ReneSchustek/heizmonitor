<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Verschließt eine Sicherung für genau einen Empfänger.
 *
 * Der Schlüssel zum Öffnen gehört nicht auf denselben Rechner. Verschlossen wird mit dem
 * öffentlichen Teil, geöffnet mit dem geheimen — wer den Rechner übernimmt, übernimmt die
 * Sicherungen nicht mit. Eine Sicherung auf einem Netzlaufwerk oder in einem fremden
 * Speicher ist sonst eine Kopie der ganzen Anlage für jeden, der hinsieht.
 *
 * Verschlossen wird in Strömen. Eine Sicherung mit zwölf Millionen Messwerten passt nicht
 * in den Arbeitsspeicher; sie wird abschnittsweise verschlossen, jeder Abschnitt für sich
 * beglaubigt. Ein abgeschnittener oder veränderter Abschnitt fällt beim Öffnen auf.
 *
 * Ohne öffentlichen Schlüssel geschieht nichts. Das Verschließen ist ein Angebot, keine
 * Pflicht — wer keinen hinterlegt, bekommt seine Sicherung offen und weiß das.
 */
final readonly class BackupSeal
{
    /** Die Endung einer verschlossenen Sicherung. */
    public const string SUFFIX = '.verschlossen';

    /** Die Kennung am Anfang der Datei — sie sagt, was das hier ist. */
    private const string MAGIC = "HEIZMONITOR-SEAL-1\n";

    /** Ein Abschnitt. Groß genug, um zügig zu laufen, klein genug für jeden Rechner. */
    private const int CHUNK = 1_048_576;

    public function __construct(
        #[Autowire('%app.backup.public_key%')]
        private string $publicKey = '',
    ) {
    }

    /**
     * Ob ein öffentlicher Schlüssel hinterlegt ist.
     */
    public function isConfigured(): bool
    {
        return '' !== $this->publicKey;
    }

    public static function isSealed(string $path): bool
    {
        return str_ends_with($path, self::SUFFIX);
    }

    /**
     * Erzeugt ein Schlüsselpaar: den geheimen Teil als Datei, den öffentlichen als Rückgabe.
     *
     * Der geheime Teil wird nirgends protokolliert und liegt nur so offen, wie das
     * Dateisystem es zulässt.
     */
    public function createKeyPair(string $secretFile): string
    {
        $pair = sodium_crypto_box_keypair();

        // Die Datei entsteht gleich mit engen Rechten. Erst schreiben und dann einschränken
        // ließe den geheimen Teil für einen Augenblick für jeden auf dem Rechner lesbar.
        $previous = umask(0o077);

        try {
            $written = file_put_contents($secretFile, base64_encode($pair));
        } finally {
            umask($previous);
        }

        if (false === $written) {
            throw new \RuntimeException('Die Schlüsseldatei ließ sich nicht schreiben.');
        }

        chmod($secretFile, 0o600);
        $public = base64_encode(sodium_crypto_box_publickey($pair));
        sodium_memzero($pair);

        return $public;
    }

    /**
     * Verschließt die Datei und gibt den Pfad der verschlossenen zurück.
     *
     * Die offene Fassung verschwindet dabei: Zwei Dateien nebeneinander, von denen eine
     * offen ist, wären ein Schloss mit dem Schlüssel daneben.
     */
    public function seal(string $path): string
    {
        $recipient = $this->recipient();
        $target = $path.self::SUFFIX;

        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);

        $source = $this->openFile($path, 'rb');
        $sink = $this->openFile($target, 'wb');

        try {
            fwrite($sink, self::MAGIC);
            fwrite($sink, sodium_crypto_box_seal($key, $recipient));
            fwrite($sink, $header);

            while (!feof($source)) {
                $chunk = fread($source, self::CHUNK);

                if (false === $chunk) {
                    throw new \RuntimeException('Die Sicherung ließ sich nicht lesen.');
                }

                $tag = feof($source)
                    ? \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                $block = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);

                fwrite($sink, pack('N', \strlen($block)));
                fwrite($sink, $block);
            }
        } finally {
            fclose($source);
            fclose($sink);
            sodium_memzero($key);
        }

        unlink($path);

        return $target;
    }

    /**
     * Öffnet eine verschlossene Sicherung mit dem geheimen Schlüssel.
     *
     * @param string $keyFile die Datei mit dem geheimen Teil des Schlüsselpaars
     */
    public function open(string $path, string $keyFile, string $target): string
    {
        $pair = $this->keyPair($keyFile);
        $source = $this->openFile($path, 'rb');
        $sink = $this->openFile($target, 'wb');

        try {
            if (self::MAGIC !== $this->take($source, \strlen(self::MAGIC))) {
                throw new \RuntimeException('Das ist keine verschlossene Sicherung.');
            }

            $key = sodium_crypto_box_seal_open(
                $this->take($source, \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES + \SODIUM_CRYPTO_BOX_SEALBYTES),
                $pair,
            );

            if (false === $key) {
                throw new \RuntimeException('Dieser Schlüssel öffnet die Sicherung nicht.');
            }

            $header = $this->take($source, \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            sodium_memzero($key);
            $this->unseal($state, $source, $sink);
        } finally {
            fclose($source);
            fclose($sink);
            sodium_memzero($pair);
        }

        return $target;
    }

    /**
     * Liest Abschnitt für Abschnitt und schreibt das Offene weg.
     *
     * @param resource $source
     * @param resource $sink
     */
    private function unseal(string $state, $source, $sink): void
    {
        $final = false;

        while (!feof($source)) {
            $length = fread($source, 4);

            // Das Ende der Datei fällt genau auf eine Abschnittsgrenze.
            if (false === $length || '' === $length) {
                break;
            }

            /** @var array{1: int} $unpacked */
            $unpacked = unpack('N', $length);
            $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $this->take($source, $unpacked[1]));

            if (false === $opened) {
                throw new \RuntimeException('Die verschlossene Sicherung ist beschädigt.');
            }

            fwrite($sink, $opened[0]);
            $final = \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $opened[1];
        }

        // Jeder Abschnitt ist für sich beglaubigt; ob welche fehlen, sagt nur die Schlussmarke.
        if (!$final) {
            throw new \RuntimeException('Die verschlossene Sicherung ist unvollständig.');
        }
    }

    /**
     * @param resource $handle
     */
    private function take($handle, int $length): string
    {
        // Eine Länge von null käme aus einer beschädigten Datei und nicht aus dem Aufruf.
        $read = $length < 1 ? false : fread($handle, $length);

        if (false === $read || \strlen($read) !== $length) {
            throw new \RuntimeException('Die verschlossene Sicherung ist unvollständig.');
        }

        return $read;
    }

    private function recipient(): string
    {
        $key = base64_decode($this->publicKey, true);

        if (false === $key || \SODIUM_CRYPTO_BOX_PUBLICKEYBYTES !== \strlen($key)) {
            throw new \RuntimeException('Der hinterlegte öffentliche Schlüssel ist keiner.');
        }

        return $key;
    }

    private function keyPair(string $file): string
    {
        $raw = is_file($file) ? file_get_contents($file) : false;
        $pair = false === $raw ? false : base64_decode(trim($raw), true);

        if (false === $pair || \SODIUM_CRYPTO_BOX_KEYPAIRBYTES !== \strlen($pair)) {
            throw new \RuntimeException('Die Schlüsseldatei enthält kein Schlüsselpaar.');
        }

        return $pair;
    }

    /**
     * @return resource
     */
    private function openFile(string $path, string $mode)
    {
        $handle = fopen($path, $mode);

        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Die Datei "%s" ließ sich nicht öffnen.', basename($path)));
        }

        return $handle;
    }
}
