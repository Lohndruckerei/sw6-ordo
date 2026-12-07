import Plugin from 'src/plugin-system/plugin.class';

/**
 * Reklamationsformular und Antwort (Ordo 5.7.13): Frist live anzeigen (Werktagsrechnung nur im Kern, Route
 * frontend.ld-ordo.complaint.deadline), Preisminderung ein-/ausblenden und vor dem Absenden prüfen
 * (Position gewählt, Fotos fertig hochgeladen). Die Browser-Prüfung (required, minlength) bleibt aktiv.
 */
export default class LdOrdoComplaintFormPlugin extends Plugin {
    static options = {
        deadlineUrl: '',
        minFiles: 1,
    };

    init() {
        this._problem = this.el.querySelector('[data-ld-ordo-complaint-problem]');
        this._received = this.el.querySelector('[data-ld-ordo-complaint-received]');
        this._deadline = this.el.querySelector('[data-ld-ordo-complaint-deadline]');
        this._proposalType = this.el.querySelector('[data-ld-ordo-complaint-proposal-type]');
        this._reduction = this.el.querySelector('[data-ld-ordo-complaint-reduction]');
        this._positionsError = this.el.querySelector('[data-ld-ordo-complaint-error="positions"]');
        this._submitting = false;

        if (this._problem && this._received && this._deadline && this.options.deadlineUrl) {
            this._problem.addEventListener('change', this._updateDeadline.bind(this));
            this._received.addEventListener('change', this._updateDeadline.bind(this));
            this._updateDeadline();
        }
        if (this._proposalType && this._reduction) {
            this._proposalType.addEventListener('change', () => {
                this._reduction.hidden = this._proposalType.value !== 'price_reduction';
            });
        }
        this.el.addEventListener('submit', this._onSubmit.bind(this));
    }

    _onSubmit(event) {
        if (this._submitting) {
            event.preventDefault();
            return;
        }
        let valid = true;

        const positions = this.el.querySelectorAll('[data-ld-ordo-complaint-position]');
        if (positions.length > 0) {
            const chosen = Array.from(positions).some((box) => box.checked);
            if (this._positionsError) {
                this._positionsError.hidden = chosen;
            }
            valid = valid && chosen;
        }

        const uploadEl = this.el.querySelector('[data-ld-ordo-complaint-upload]');
        const upload = uploadEl ? window.PluginManager.getPluginInstanceFromElement(uploadEl, 'LdOrdoComplaintUpload') : null;
        if (upload && !upload.validate()) {
            valid = false;
        }

        if (!valid) {
            event.preventDefault();
            const firstError = this.el.querySelector('.invalid-feedback:not([hidden])');
            if (firstError) {
                firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return;
        }

        this._submitting = true;
        const button = this.el.querySelector('[data-ld-ordo-complaint-submit]');
        if (button) {
            button.disabled = true;
        }
    }

    async _updateDeadline() {
        const problemType = this._problem.value;
        const receivedAt = this._received.value;
        if (!problemType || !/^\d{4}-\d{2}-\d{2}$/.test(receivedAt)) {
            this._deadline.hidden = true;
            return;
        }
        const url = `${this.options.deadlineUrl}?problemType=${encodeURIComponent(problemType)}&receivedAt=${encodeURIComponent(receivedAt)}`;
        try {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) {
                this._deadline.hidden = true;
                return;
            }
            const data = await response.json();
            this._showDeadline(data);
        } catch (e) {
            this._deadline.hidden = true;
        }
    }

    _showDeadline(data) {
        const el = this._deadline;
        el.classList.remove('alert', 'alert-warning', 'alert-light');
        if (!data || !data.until) {
            el.textContent = el.dataset.textNone || '';
            el.classList.add('alert', 'alert-light');
        } else {
            const date = new Date(`${data.until}T12:00:00`).toLocaleDateString(document.documentElement.lang || undefined);
            el.textContent = (data.late ? el.dataset.textLate : el.dataset.textUntil || '').replace('%date%', date);
            el.classList.add('alert', data.late ? 'alert-warning' : 'alert-light');
        }
        el.hidden = false;
    }
}
