import { Controller } from '@hotwired/stimulus';

/*
 * Die Schnellaktionen auf der Startseite.
 *
 * Der Weg wird kürzer, nicht unsicherer: Ein Klick holt die Vorschau, erst die Bestätigung
 * darin führt aus. Beides kommt fertig vom Server — übersetzt und formatiert wird dort, wo
 * die Kataloge und die Zeitzone des Kontos liegen.
 *
 * Die Überlagerung ist ein `dialog`. Damit bringt der Browser die Tastaturbedienung mit:
 * Der Fokus bleibt darin, Esc schließt, und danach steht er wieder auf der Schaltfläche,
 * die sie geöffnet hat. Eine nachgebaute Fokusfalle wäre mehr Code und weniger verlässlich.
 *
 * Ohne Auswahl sind alle Zimmer gemeint. Die Leiste sagt das vorher — und sie sagt es neu,
 * sobald jemand ein Kästchen anfasst.
 */
export default class extends Controller {
    static values = {
        previewUrl: String,
        tilesUrl: String,
        vacationUrl: String,
        token: String,
        all: String,
        selected: String,
        working: String,
        failed: String,
    };

    static targets = ['room', 'scope', 'dialog', 'output', 'vacation'];

    /** Der Platzhalter, an dessen Stelle die Zahl der gewählten Zimmer tritt. */
    static PLACEHOLDER = '__zahl__';

    connect() {
        this.count();
    }

    selectAll() {
        this.roomTargets.forEach((room) => { room.checked = true; });
        this.count();
    }

    selectNone() {
        this.roomTargets.forEach((room) => { room.checked = false; });
        this.count();
    }

    /*
     * Hält die Leiste im Bild: Ohne Auswahl steht dort die Gesamtzahl, sonst die gewählte.
     * Der Urlaub bekommt dieselbe Auswahl mit auf den Weg.
     */
    count() {
        const chosen = this.chosen();

        if (this.hasScopeTarget) {
            this.scopeTarget.textContent = chosen.length === 0
                ? this.allValue
                : this.selectedValue.replace(this.constructor.PLACEHOLDER, String(chosen.length));
        }

        if (this.hasVacationTarget) {
            const query = chosen.map((id) => `zimmer%5B%5D=${encodeURIComponent(id)}`).join('&');
            this.vacationTarget.href = query === '' ? this.vacationUrlValue : `${this.vacationUrlValue}?${query}`;
        }
    }

    async preview(event) {
        const body = this.selection();
        const button = event.currentTarget;

        if (button.dataset.schritt) {
            body.append('schritt', button.dataset.schritt);
        }

        if (button.dataset.profil) {
            body.append('profil', button.dataset.profil);
        }

        this.open();
        await this.show(this.previewUrlValue, body);
    }

    /*
     * Die bestätigte Vorschau: Gesendet wird genau das Formular aus der Überlagerung —
     * mit den Werten, die dort standen.
     */
    async execute(event) {
        event.preventDefault();

        const form = event.currentTarget;
        await this.show(form.action, new FormData(form));
        await this.refreshTiles();
    }

    close() {
        if (this.hasDialogTarget) {
            this.dialogTarget.close();
        }
    }

    async done() {
        this.close();
        await this.refreshTiles();
    }

    open() {
        if (this.hasDialogTarget && !this.dialogTarget.open) {
            this.dialogTarget.showModal();
        }
    }

    async show(url, body) {
        this.outputTarget.textContent = this.workingValue;

        try {
            const response = await fetch(url, { method: 'POST', body, headers: { Accept: 'text/html' } });

            if (!response.ok) {
                throw new Error(`Der Server hat mit ${response.status} geantwortet.`);
            }

            this.outputTarget.innerHTML = await response.text();
        } catch {
            // Nichts geholt heißt nichts behaupten: Die Überlagerung sagt, dass es nicht
            // geklappt hat, statt eine Vorschau von vorhin stehen zu lassen.
            this.outputTarget.textContent = this.failedValue;
        }
    }

    /*
     * Nur die Kacheln nachladen, nicht die Seite: Der Rest der Startseite hat sich nicht
     * geändert, und ein Neuladen verlöre die Auswahl.
     */
    async refreshTiles() {
        const output = this.element.querySelector('[data-live-values-target="output"]');

        if (!output) {
            return;
        }

        try {
            const response = await fetch(this.tilesUrlValue, { headers: { Accept: 'text/html' } });

            if (response.ok) {
                output.innerHTML = await response.text();
                this.count();
            }
        } catch {
            // Der zuletzt gezeigte Stand bleibt stehen. Er ist alt, aber nicht erfunden.
        }
    }

    selection() {
        const body = new FormData();
        body.append('_token', this.tokenValue);
        this.chosen().forEach((id) => body.append('zimmer[]', id));

        return body;
    }

    chosen() {
        return this.roomTargets.filter((room) => room.checked).map((room) => room.value);
    }
}
