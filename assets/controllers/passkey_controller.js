import { Controller } from '@hotwired/stimulus';

/*
 * Führt die beiden Passkey-Abläufe im Browser: einen Schlüssel eintragen und sich mit
 * ihm anmelden. Beide bestehen aus zwei Schritten — die Anwendung nennt die Bedingungen,
 * das Gerät antwortet, die Anwendung prüft die Antwort.
 *
 * Umgerechnet wird von Hand. Die Schnittstelle des Browsers spricht Bytepuffer, der
 * Server spricht base64url; die fertigen Umwandlungen des Browsers gibt es erst in
 * neueren Fassungen, und ein Gerät, das sonst alles kann, soll daran nicht scheitern.
 *
 * Alle Texte kommen aus der Vorlage: Übersetzt wird in Twig, nicht hier.
 */
export default class extends Controller {
    static values = {
        optionsUrl: String,
        resultUrl: String,
        redirectUrl: String,
        unsupported: String,
        failed: String,
    };

    static targets = ['button', 'status'];

    connect() {
        if (!window.PublicKeyCredential) {
            this.buttonTarget.disabled = true;
            this.report(this.unsupportedValue);
        }
    }

    async register(event) {
        event.preventDefault();

        await this.run(async () => {
            const options = await this.requestOptions();
            options.challenge = decode(options.challenge);
            options.user.id = decode(options.user.id);
            options.excludeCredentials = decodeDescriptors(options.excludeCredentials);

            const credential = await navigator.credentials.create({ publicKey: options });

            await this.submit({
                id: credential.id,
                rawId: encode(credential.rawId),
                type: credential.type,
                response: {
                    clientDataJSON: encode(credential.response.clientDataJSON),
                    attestationObject: encode(credential.response.attestationObject),
                    transports: credential.response.getTransports ? credential.response.getTransports() : [],
                },
            });

            window.location.reload();
        });
    }

    async login(event) {
        event.preventDefault();

        await this.run(async () => {
            const options = await this.requestOptions();
            options.challenge = decode(options.challenge);
            options.allowCredentials = decodeDescriptors(options.allowCredentials);

            const assertion = await navigator.credentials.get({ publicKey: options });

            await this.submit({
                id: assertion.id,
                rawId: encode(assertion.rawId),
                type: assertion.type,
                response: {
                    clientDataJSON: encode(assertion.response.clientDataJSON),
                    authenticatorData: encode(assertion.response.authenticatorData),
                    signature: encode(assertion.response.signature),
                    userHandle: assertion.response.userHandle ? encode(assertion.response.userHandle) : null,
                },
            });

            window.location = this.redirectUrlValue;
        });
    }

    /*
     * Ein Abbruch durch den Benutzer ist kein Fehler: Wer den Fingerabdruck-Dialog
     * wegklickt, bekommt die Seite zurück, wie sie war, und keine Meldung.
     */
    async run(ceremony) {
        this.buttonTarget.disabled = true;
        this.report('');

        try {
            await ceremony();
        } catch (error) {
            if (error.name !== 'NotAllowedError' && error.name !== 'AbortError') {
                this.report(this.failedValue);
            }

            this.buttonTarget.disabled = false;
        }
    }

    async requestOptions() {
        return this.post(this.optionsUrlValue, {});
    }

    async submit(body) {
        return this.post(this.resultUrlValue, body);
    }

    async post(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(body),
        });

        if (!response.ok) {
            throw new Error(`Der Server hat mit ${response.status} geantwortet.`);
        }

        return response.json();
    }

    report(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }
}

function decode(value) {
    const padded = value.replace(/-/g, '+').replace(/_/g, '/');
    const binary = window.atob(padded.padEnd(padded.length + ((4 - (padded.length % 4)) % 4), '='));
    const bytes = new Uint8Array(binary.length);

    for (let index = 0; index < binary.length; index += 1) {
        bytes[index] = binary.charCodeAt(index);
    }

    return bytes.buffer;
}

function encode(buffer) {
    const bytes = new Uint8Array(buffer);
    let binary = '';

    for (let index = 0; index < bytes.length; index += 1) {
        binary += String.fromCharCode(bytes[index]);
    }

    return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function decodeDescriptors(descriptors) {
    return (descriptors || []).map((descriptor) => ({ ...descriptor, id: decode(descriptor.id) }));
}
