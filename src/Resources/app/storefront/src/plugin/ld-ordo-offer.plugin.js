import Plugin from 'src/plugin-system/plugin.class';
import {
    buildBody, createConfigurationStore, errorMessage, isEmailError, pdfUrl, resultText,
} from './ld-ordo-offer.helpers';

/**
 * Knopf „Angebot als PDF“ (Vertrag 5.9.2, KONZEPT E23) im Warenkorb und im Mensura-Konfigurator.
 * Angemeldete Kunden: ein Klick sendet das Angebot an die Kunden-Mail. Gäste: Klick öffnet das Mail-Feld.
 * Danach Rückmeldung „unterwegs“ mit PDF-Link bzw. die Fehlermeldung des Kerns (schon übersetzt).
 */
const configurations = createConfigurationStore();
document.addEventListener('ldMensura:configurationChange', (event) => {
    configurations.remember(event.detail);
});

export default class LdOrdoOfferPlugin extends Plugin {
    static options = {
        url: '',
        pdfUrl: '',
        source: 'cart',
        productId: null,
        guest: false,
        texts: {},
    };

    init() {
        this._start = this.el.querySelector('[data-ld-ordo-offer-start]');
        this._form = this.el.querySelector('[data-ld-ordo-offer-form]');
        this._email = this.el.querySelector('[data-ld-ordo-offer-email]');
        this._emailError = this.el.querySelector('[data-ld-ordo-offer-email-error]');
        this._submit = this.el.querySelector('[data-ld-ordo-offer-submit]');
        this._status = this.el.querySelector('[data-ld-ordo-offer-status]');
        this._busy = false;

        if (!this._start || !this._status) {
            return;
        }
        this._start.addEventListener('click', this._onStart.bind(this));
        if (this._form) {
            this._form.addEventListener('submit', this._onSubmit.bind(this));
        }
        if (this._email) {
            this._email.addEventListener('input', () => this._setEmailError(null));
        }
        if (this.options.source === 'configuration') {
            this._updateConfigurationState();
            // Der Modul-Hörer oben merkt sich die Konfiguration zuerst (gleiches Ziel, früher registriert).
            document.addEventListener('ldMensura:configurationChange', () => this._updateConfigurationState());
        }
    }

    _updateConfigurationState() {
        const ready = configurations.get(this.options.productId) !== null;
        this._start.disabled = !ready;
        if (ready) {
            this._start.removeAttribute('title');
        }
    }

    _onStart() {
        if (this._busy) {
            return;
        }
        if (!this.options.guest) {
            this._send(null);
            return;
        }
        if (!this._form) {
            return;
        }
        const open = this._form.hidden;
        this._form.hidden = !open;
        this._start.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open && this._email) {
            this._email.focus();
        }
    }

    _onSubmit(event) {
        event.preventDefault();
        if (this._busy) {
            return;
        }
        this._email.value = this._email.value.trim();
        if (!this._email.checkValidity()) {
            this._setEmailError(this.options.texts.emailInvalid);
            this._email.focus();
            return;
        }
        this._send(this._email.value);
    }

    async _send(email) {
        const body = buildBody({
            source: this.options.source,
            configuration: configurations.get(this.options.productId),
            email,
            guest: this.options.guest,
        });
        if (body === null) {
            this._updateConfigurationState();
            return;
        }

        this._setBusy(true);
        this._showStatus('info', this.options.texts.busy);
        let status = 0;
        let data = null;
        try {
            const response = await fetch(this.options.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });
            status = response.status;
            data = await response.json().catch(() => null);
        } catch (e) {
            status = 0;
        }
        this._setBusy(false);

        if (status === 200 && data && data.number) {
            this._showStatus(data.sent === false ? 'warning' : 'success', resultText(data, this.options.texts), pdfUrl(this.options.pdfUrl, data.deepLink));
            if (this._form) {
                this._form.hidden = true;
                this._start.setAttribute('aria-expanded', 'false');
            }
            return;
        }

        const message = errorMessage(data, this.options.texts.error);
        if (isEmailError(status, data, this.options.guest) && this._email) {
            this._clearStatus();
            this._setEmailError(message);
            this._email.focus();
            return;
        }
        this._showStatus('danger', message);
    }

    _setBusy(busy) {
        this._busy = busy;
        this.el.classList.toggle('is-loading', busy);
        this.el.setAttribute('aria-busy', busy ? 'true' : 'false');
        [this._start, this._submit, this._email].forEach((el) => {
            if (el) {
                el.disabled = busy;
            }
        });
        if (!busy && this.options.source === 'configuration') {
            this._updateConfigurationState();
        }
    }

    _setEmailError(message) {
        if (!this._email) {
            return;
        }
        this._email.classList.toggle('is-invalid', Boolean(message));
        this._email.setAttribute('aria-invalid', message ? 'true' : 'false');
        if (this._emailError) {
            this._emailError.textContent = message || '';
        }
    }

    _clearStatus() {
        this._status.replaceChildren();
    }

    _showStatus(type, text, link = null) {
        const alert = document.createElement('div');
        alert.className = `alert alert-${type} ld-ordo-offer-alert`;
        const content = document.createElement('div');
        content.className = 'alert-content';
        content.textContent = text;
        if (link) {
            const a = document.createElement('a');
            a.href = link;
            a.className = 'ld-ordo-offer-download';
            a.textContent = this.options.texts.download;
            content.append(' ', a);
        }
        alert.append(content);
        this._status.replaceChildren(alert);
    }
}
