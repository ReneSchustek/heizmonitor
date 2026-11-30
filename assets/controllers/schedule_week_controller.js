import { Controller } from '@hotwired/stimulus';

/*
 * Umschaltpunkte in der Wochenansicht durch Ziehen verschieben.
 *
 * Gezogen wird nur senkrecht: Der Tag bleibt, wo er ist. Ein Punkt mit dem Muster „Mo–Fr"
 * steht in fünf Spalten; ihn in eine sechste zu ziehen müsste das Muster auftrennen, und
 * aus einer Zeile würden ungefragt zwei.
 *
 * Gerastert wird auf Viertelstunden. Ein Zeitplan auf die Minute genau zu ziehen
 * verspricht eine Genauigkeit, die niemand mit der Maus trifft.
 *
 * Nach dem Speichern wird die Seite neu geladen: Derselbe Eintrag steht in mehreren
 * Spalten, und nur die eine gezogene zu verschieben zeigte einen Plan, den es nicht gibt.
 *
 * Ohne JavaScript bleibt die Zeichnung eine lesbare Zeichnung. Die Uhrzeiten werden dann
 * im Formular geändert, wo sie ohnehin stehen.
 */
export default class extends Controller {
    static values = {
        token: String,
        failed: String,
    };

    static targets = ['canvas', 'point', 'status'];

    /* Eine Einheit der Zeichnung entspricht drei Minuten: 480 Einheiten auf 1440 Minuten. */
    static MINUTES_PER_UNIT = 3;

    static STEP = 15;

    connect() {
        this.dragged = null;
        this.move = this.moveTo.bind(this);
        this.drop = this.dropHere.bind(this);
    }

    disconnect() {
        this.release();
    }

    start(event) {
        if (!this.hasCanvasTarget) {
            return;
        }

        event.preventDefault();

        this.dragged = event.currentTarget;
        this.origin = this.pointIn(event);
        this.minute = Number(this.dragged.dataset.minute);
        this.dragged.classList.add('schedule-week__point--dragging');

        window.addEventListener('pointermove', this.move);
        window.addEventListener('pointerup', this.drop, { once: true });
    }

    moveTo(event) {
        if (!this.dragged) {
            return;
        }

        const offset = this.pointIn(event) - this.origin;
        this.dragged.setAttribute('transform', `translate(0 ${offset})`);
    }

    async dropHere(event) {
        if (!this.dragged) {
            return;
        }

        const point = this.dragged;
        const offset = this.pointIn(event) - this.origin;
        const minutes = this.minute + offset * this.constructor.MINUTES_PER_UNIT;

        this.release();
        point.classList.remove('schedule-week__point--dragging');

        const target = this.snap(minutes);

        if (target === this.minute) {
            point.removeAttribute('transform');

            return;
        }

        await this.persist(point, target);
    }

    async persist(point, minute) {
        const body = new FormData();
        body.append('_token', this.tokenValue);
        body.append('zeit', this.asTime(minute));

        try {
            const response = await fetch(point.dataset.url, { method: 'POST', body });

            if (!response.ok) {
                throw new Error(`Der Server hat mit ${response.status} geantwortet.`);
            }

            window.location.reload();
        } catch {
            point.removeAttribute('transform');
            this.report(this.failedValue);
        }
    }

    /* Der Zeigerort in den Einheiten der Zeichnung — unabhängig davon, wie breit sie steht. */
    pointIn(event) {
        const matrix = this.canvasTarget.getScreenCTM();

        if (!matrix) {
            return 0;
        }

        const place = this.canvasTarget.createSVGPoint();
        place.x = event.clientX;
        place.y = event.clientY;

        return place.matrixTransform(matrix.inverse()).y;
    }

    snap(minutes) {
        const step = this.constructor.STEP;
        const snapped = Math.round(minutes / step) * step;

        return Math.min(Math.max(snapped, 0), 24 * 60 - step);
    }

    asTime(minute) {
        const hours = Math.floor(minute / 60);

        return `${String(hours).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
    }

    release() {
        window.removeEventListener('pointermove', this.move);
        window.removeEventListener('pointerup', this.drop);
        this.dragged = null;
    }

    report(message) {
        if (this.hasStatusTarget) {
            this.statusTarget.textContent = message;
        }
    }
}
