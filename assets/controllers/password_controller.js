import { Controller } from '@hotwired/stimulus';

/**
 * Passwortfeld der Anmeldung: Ein- und Ausblenden sowie Hinweis auf die Feststelltaste.
 *
 * Am Handy tippt man ein langes Passwort leicht falsch, ohne es zu merken; sichtbar
 * gemacht lässt es sich vor dem Absenden prüfen. Der Knopf erscheint erst, wenn dieser
 * Controller läuft. Ohne JavaScript bliebe er sonst stehen und täte nichts.
 */
export default class extends Controller {
    static targets = ['input', 'toggle', 'showIcon', 'hideIcon', 'capsLock'];

    connect() {
        this.toggleTarget.hidden = false;
    }

    toggle({ params: { showLabel, hideLabel } }) {
        const reveal = this.inputTarget.type === 'password';

        this.inputTarget.type = reveal ? 'text' : 'password';
        this.toggleTarget.setAttribute('aria-pressed', String(reveal));
        this.toggleTarget.setAttribute('aria-label', reveal ? hideLabel : showLabel);
        this.showIconTarget.hidden = reveal;
        this.hideIconTarget.hidden = !reveal;
        this.inputTarget.focus();
    }

    checkCapsLock(event) {
        // Nicht jede Taste meldet den Zustand; ohne Methode bleibt der Hinweis, wie er ist.
        if (typeof event.getModifierState === 'function') {
            this.capsLockTarget.hidden = !event.getModifierState('CapsLock');
        }
    }

    hideCapsLock() {
        this.capsLockTarget.hidden = true;
    }
}
