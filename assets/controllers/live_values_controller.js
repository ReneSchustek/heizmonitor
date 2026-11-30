import { Controller } from '@hotwired/stimulus';

/*
 * Holt die augenblicklichen Werte eines Geräts oder eines Raums und setzt sie in die Seite.
 *
 * Auf Abruf und nicht im Takt: Ein Hintergrundintervall befragt die Anlage auch dann, wenn
 * niemand hinsieht. Bei einem Thermostat, das ohnehin träge regelt, ist das Last ohne
 * Erkenntnis.
 *
 * Der Server liefert den fertigen Ausschnitt. Übersetzt und formatiert wird dort, wo die
 * Kataloge und die Zeitzone des Kontos liegen; hier wird nur eingesetzt.
 */
export default class extends Controller {
    static values = {
        url: String,
        working: String,
        failed: String,
    };

    static targets = ['button', 'output'];

    async load(event) {
        event.preventDefault();

        this.buttonTarget.disabled = true;
        this.outputTarget.textContent = this.workingValue;

        try {
            const response = await fetch(this.urlValue, { headers: { Accept: 'text/html' } });

            if (!response.ok) {
                throw new Error(response.status);
            }

            this.outputTarget.innerHTML = await response.text();
        } catch (error) {
            // Nichts geholt heißt nichts anzeigen: Ein stehen gebliebener Wert sähe aus
            // wie einer von jetzt.
            this.outputTarget.textContent = this.failedValue;
        } finally {
            this.buttonTarget.disabled = false;
        }
    }
}
