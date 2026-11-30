<?php

declare(strict_types=1);

namespace App\Tests\Support;

use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;

/**
 * Ein Sicherheitsschlüssel aus Software — genug davon, um die Anmeldung per Passkey ohne
 * Browser und ohne Gerät zu prüfen.
 *
 * Ein Passkey ist der einzige Anmeldeweg, den keine gewöhnliche Testanfrage nachstellen
 * kann. Er entsteht aus einem Zusammenspiel von Browser und Gerät,
 * und beides gibt es in der Testreihe nicht. Ohne diese Nachbildung bliebe „ein Passkey
 * führt ohne Kennwort hinein" eine Behauptung, die niemand nachrechnet.
 *
 * Nachgebildet wird genau das, was die Prüfung liest: die Erklärung des Browsers
 * (`clientDataJSON`), die Angaben des Geräts (`authenticatorData`) und die Signatur
 * darüber. Das Schlüsselpaar entsteht bei jedem Lauf neu — sein Wert steht in keiner
 * Zusicherung, geprüft wird das Verfahren.
 */
final class VirtualAuthenticator
{
    /** Der Benutzer war anwesend. */
    private const int FLAG_USER_PRESENT = 0x01;

    /** Das Gerät hat den Benutzer selbst geprüft — Fingerabdruck, Gesicht, Gerätekennwort. */
    private const int FLAG_USER_VERIFIED = 0x04;

    /** Es folgen die Angaben zum neu erzeugten Schlüssel. */
    private const int FLAG_ATTESTED_DATA = 0x40;

    /** Feste Kennung: Ein zufälliger Wert machte den Fehlerfall schwerer nachzulesen. */
    private const string CREDENTIAL_ID = 'heizmonitor-test-credential-0001';

    /** P-256, wie es die Angabe ES256 verlangt. */
    private const int COORDINATE_LENGTH = 32;

    private readonly \OpenSSLAsymmetricKey $key;

    private int $counter = 0;

    public function __construct(
        private readonly string $relyingPartyId,
        private readonly string $origin,
    ) {
        $key = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => \OPENSSL_KEYTYPE_EC,
        ]);

        if (!$key instanceof \OpenSSLAsymmetricKey) {
            throw new \RuntimeException('Für den Prüfschlüssel ließ sich kein Schlüsselpaar erzeugen.');
        }

        $this->key = $key;
    }

    public function credentialId(): string
    {
        return self::encode(self::CREDENTIAL_ID);
    }

    /**
     * Die Antwort auf das Eintragen eines Passkeys.
     *
     * @param array<string, mixed> $options die Bedingungen, die die Anwendung gestellt hat
     *
     * @return array<string, mixed>
     */
    public function register(array $options): array
    {
        $clientData = $this->describeCeremony('webauthn.create', $options);
        $authenticatorData = $this->authenticatorData(
            self::FLAG_USER_PRESENT | self::FLAG_USER_VERIFIED | self::FLAG_ATTESTED_DATA,
            $this->attestedCredentialData(),
        );

        // Herkunftsnachweis „none": Das Gerät verrät nicht, welches Modell es ist. Die
        // Anwendung fragt keine Herkunft ab.
        $attestation = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authenticatorData));

        return $this->answer([
            'clientDataJSON' => self::encode($clientData),
            'attestationObject' => self::encode((string) $attestation),
            'transports' => ['internal'],
        ]);
    }

    /**
     * Die Antwort auf eine Anmeldung.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function authenticate(array $options, string $userHandle): array
    {
        // Der Zähler wächst mit jeder Verwendung. Bliebe er stehen, hielte die Prüfung die
        // Anmeldung zu Recht für einen wiedereingespielten Mitschnitt.
        ++$this->counter;

        $clientData = $this->describeCeremony('webauthn.get', $options);
        $authenticatorData = $this->authenticatorData(self::FLAG_USER_PRESENT | self::FLAG_USER_VERIFIED, '');

        return $this->answer([
            'clientDataJSON' => self::encode($clientData),
            'authenticatorData' => self::encode($authenticatorData),
            'signature' => self::encode($this->sign($authenticatorData.hash('sha256', $clientData, true))),
            'userHandle' => self::encode($userHandle),
        ]);
    }

    /**
     * @param array<string, mixed> $response
     *
     * @return array<string, mixed>
     */
    private function answer(array $response): array
    {
        return [
            'id' => $this->credentialId(),
            'rawId' => $this->credentialId(),
            'type' => 'public-key',
            'response' => $response,
        ];
    }

    /**
     * Was der Browser über den Vorgang erklärt. Die Aufforderung wird unverändert
     * zurückgegeben — sie ist der Beleg, dass die Antwort zu dieser Anfrage gehört.
     *
     * @param array<string, mixed> $options
     */
    private function describeCeremony(string $type, array $options): string
    {
        $challenge = $options['challenge'] ?? '';

        return json_encode([
            'type' => $type,
            'challenge' => \is_string($challenge) ? $challenge : '',
            'origin' => $this->origin,
            'crossOrigin' => false,
        ], \JSON_THROW_ON_ERROR);
    }

    private function authenticatorData(int $flags, string $attestedCredentialData): string
    {
        return hash('sha256', $this->relyingPartyId, true)
            .\chr($flags & 0xFF)
            .pack('N', $this->counter)
            .$attestedCredentialData;
    }

    private function attestedCredentialData(): string
    {
        // Sechzehn Null-Bytes: Das Gerät gibt sich nicht zu erkennen.
        return str_repeat("\0", 16)
            .pack('n', \strlen(self::CREDENTIAL_ID))
            .self::CREDENTIAL_ID
            .$this->publicKey();
    }

    /**
     * Der öffentliche Schlüssel in der Schreibweise, die der Standard erwartet: eine
     * CBOR-Abbildung mit den Zahlen des COSE-Verzeichnisses als Schlüssel.
     */
    private function publicKey(): string
    {
        $details = openssl_pkey_get_details($this->key);

        if (false === $details || !isset($details['ec']['x'], $details['ec']['y'])) {
            throw new \RuntimeException('Der Prüfschlüssel gibt seine Koordinaten nicht her.');
        }

        \assert(\is_string($details['ec']['x']) && \is_string($details['ec']['y']));

        return (string) MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(self::pad($details['ec']['x'])))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(self::pad($details['ec']['y'])));
    }

    private function sign(string $data): string
    {
        if (!openssl_sign($data, $signature, $this->key, \OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Der Prüfschlüssel konnte nicht signieren.');
        }

        return $signature;
    }

    /** Eine führende Null fehlt in der Ausgabe von OpenSSL; der Standard verlangt sie. */
    private static function pad(string $coordinate): string
    {
        return str_pad($coordinate, self::COORDINATE_LENGTH, "\0", \STR_PAD_LEFT);
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
