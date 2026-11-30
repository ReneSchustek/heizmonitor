import { Controller } from '@hotwired/stimulus';

/**
 * Bereitet eine Seite für den schmalen Bildschirm vor.
 *
 * Tabellen bekommen an jeder Zelle den Namen ihrer Spalte; das Stylesheet stapelt sie damit unter
 * 40rem zu Karten. Ohne JavaScript bleibt es beim Scrollrahmen, und auch der ist bedienbar.
 * Zuklappbare Abschnitte mit Diagrammen schließen sich dort beim Laden, damit die Räume und
 * Zahlen nicht unter Grafik verschwinden.
 */
export default class extends Controller {
    connect() {
        this.element.querySelectorAll('.table-scroll:not([data-table-keep]) table').forEach((table) => this.label(table));

        if (window.matchMedia('(max-width: 40rem)').matches) {
            this.element.querySelectorAll('details[data-closed-on-small]').forEach((details) => {
                details.open = false;
            });
        }
    }

    label(table) {
        const names = [...table.querySelectorAll('thead th')].map((cell) => cell.textContent.trim());

        // Ohne Kopfzeile gäbe es nichts zu nennen; die Tabelle bleibt im Scrollrahmen.
        if (names.length === 0) {
            return;
        }

        table.querySelectorAll('tbody tr').forEach((row) => {
            [...row.cells].forEach((cell, index) => {
                cell.dataset.label = names[index] ?? '';
            });
        });
        table.classList.add('table--stacked');
    }
}
