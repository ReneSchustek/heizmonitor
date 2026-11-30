import { Controller } from '@hotwired/stimulus';

/*
 * Holt den Stand einer laufenden Steueraktion nach — und hört auf, sobald sie beendet ist.
 *
 * Kein Dauerlauf: Eine Aktion über eine Handvoll Geräte ist nach Sekunden durch. Ein
 * Intervall, das darüber hinaus weiterläuft, erzeugt Last ohne Erkenntnis.
 *
 * Der Server liefert den fertigen Ausschnitt. Übersetzt und formatiert wird dort, wo die
 * Kataloge und die Zeitzone des Kontos liegen.
 */
export default class extends Controller {
    static values = {
        url: String,
        done: String,
    };

    static targets = ['output'];

    /** Alle zwei Sekunden nachsehen — schnell genug für den Eindruck, langsam genug für die Anlage. */
    static INTERVAL = 2000;

    /** Nach fünf Minuten ist etwas anderes im Argen; dann hilft Nachsehen nicht mehr. */
    static LIMIT = 150;

    connect() {
        if (this.doneValue) {
            return;
        }

        this.tries = 0;
        this.timer = window.setInterval(() => this.load(), this.constructor.INTERVAL);
    }

    disconnect() {
        this.stop();
    }

    async load() {
        this.tries += 1;

        if (this.tries > this.constructor.LIMIT) {
            this.stop();

            return;
        }

        try {
            const response = await fetch(this.urlValue, { headers: { Accept: 'text/html' } });

            if (!response.ok) {
                throw new Error(response.status);
            }

            this.outputTarget.innerHTML = await response.text();

            // Beendet heißt beendet: Der Zustand steht am Ausschnitt selbst.
            if (this.outputTarget.querySelector('[data-state]')?.dataset.state !== 'running') {
                this.stop();
            }
        } catch (error) {
            // Nichts geholt heißt nichts ändern: Der zuletzt gezeigte Stand bleibt stehen.
            this.stop();
        }
    }

    stop() {
        if (this.timer) {
            window.clearInterval(this.timer);
            this.timer = null;
        }
    }
}
