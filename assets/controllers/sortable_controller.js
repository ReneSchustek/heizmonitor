import { Controller } from '@hotwired/stimulus';

/*
 * Sortieren durch Ziehen.
 *
 * Die Reihenfolge wird sofort gespeichert, sobald das Ziehen endet — wer sortiert, hat
 * entschieden, und eine Schaltfläche „Reihenfolge speichern" wäre ein zweiter Schritt für
 * eine Handlung, die bereits abgeschlossen aussieht.
 *
 * Ohne JavaScript bleibt die Liste eine gewöhnliche Liste in der gespeicherten
 * Reihenfolge. Sie ist dann nicht sortierbar, aber vollständig lesbar.
 */
export default class extends Controller {
    static values = {
        url: String,
        token: String,
        parameter: String,
        failed: String,
    };

    static targets = ['item', 'status'];

    connect() {
        this.dragged = null;
        this.itemTargets.forEach((item) => item.setAttribute('draggable', 'true'));
    }

    start(event) {
        this.dragged = event.currentTarget;
        this.dragged.classList.add('room--dragging');
        event.dataTransfer.effectAllowed = 'move';
    }

    over(event) {
        event.preventDefault();

        const target = event.currentTarget;

        if (!this.dragged || target === this.dragged) {
            return;
        }

        /*
         * Vor oder hinter das Ziel, je nachdem, wo der Zeiger steht. Ohne diese
         * Unterscheidung springt das gezogene Element beim Überfahren der unteren Hälfte
         * an die falsche Stelle.
         */
        const box = target.getBoundingClientRect();
        const after = event.clientY > box.top + box.height / 2;

        target.parentNode.insertBefore(this.dragged, after ? target.nextSibling : target);
    }

    async end() {
        if (!this.dragged) {
            return;
        }

        this.dragged.classList.remove('room--dragging');
        this.dragged = null;

        await this.persist();
    }

    async persist() {
        const body = new FormData();
        body.append('_token', this.tokenValue);

        this.itemTargets.forEach((item) => body.append(this.parameterValue, item.dataset.id));

        try {
            const response = await fetch(this.urlValue, { method: 'POST', body });

            if (!response.ok) {
                throw new Error(`Der Server hat mit ${response.status} geantwortet.`);
            }

            this.report('');
        } catch {
            this.report(this.failedValue);
        }
    }

    report(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }
}
