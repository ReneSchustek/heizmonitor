import { Controller } from '@hotwired/stimulus';

/*
 * Prüft eine Verbindung, ohne die Seite neu zu laden.
 *
 * Das Ergebnis kommt fertig formuliert vom Server: Übersetzt wird in der Anwendung, nicht
 * im Browser — sonst gäbe es zwei Orte für dieselben Texte und einen davon vergisst man.
 */
export default class extends Controller {
    static values = {
        url: String,
        token: String,
        working: String,
        failed: String,
    };

    static targets = ['button', 'status', 'badge'];

    async run(event) {
        event.preventDefault();

        this.buttonTarget.disabled = true;
        this.statusTarget.textContent = this.workingValue;

        try {
            // Als Formularfeld und nicht als JSON: Die Formularmarke wird serverseitig
            // dort gesucht, wo sie auch bei jedem anderen Formular steht.
            const response = await fetch(this.urlValue, {
                method: 'POST',
                body: new URLSearchParams({ _token: this.tokenValue }),
            });

            const result = await response.json();
            this.statusTarget.textContent = result.message || this.failedValue;

            // Der Zustand steht als Marke daneben. Ohne diese Zeile bliebe dort „Gestört"
            // stehen, während die Meldung darunter von einer geglückten Prüfung berichtet.
            if (this.hasBadgeTarget && result.stateLabel) {
                this.badgeTarget.textContent = result.stateLabel;
                this.badgeTarget.classList.toggle('badge--warn', result.state === 'error');
            }
        } catch (error) {
            // Ein abgebrochener Aufruf ist kein Ergebnis: Die Zeile sagt, dass nichts
            // festgestellt wurde, statt eine geglückte Prüfung vorzutäuschen.
            this.statusTarget.textContent = this.failedValue;
        } finally {
            this.buttonTarget.disabled = false;
        }
    }
}
