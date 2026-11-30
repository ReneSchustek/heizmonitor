import { Controller } from '@hotwired/stimulus';

/*
 * Die Zahl der gewählten Einträge einer zugeklappten Auswahl.
 *
 * Zugeklappt ist eine Wahl sonst unsichtbar — wer ein Gerät angekreuzt und die Liste
 * wieder geschlossen hat, sieht an der Zahl, dass es mitgeht.
 *
 * Ohne JavaScript steht die Zahl vom Laden der Seite da; die Auswahl selbst funktioniert
 * unverändert.
 */
export default class extends Controller {
    static values = { text: String };

    static targets = ['count'];

    update() {
        const chosen = this.element.querySelectorAll('input:checked').length;
        this.countTarget.textContent = this.textValue.replace('%count%', String(chosen));
    }
}
