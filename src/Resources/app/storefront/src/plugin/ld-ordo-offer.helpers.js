/**
 * Reine Hilfen für den Knopf „Angebot als PDF“ (Vertrag 5.9.2), ohne DOM, damit sie mit node --test prüfbar sind
 * (tests/Frontend/offer.test.mjs).
 */

const CODE = /([0-9a-f]{32})\/?$/i;
const PLACEHOLDER_CODE = '00000000000000000000000000000000';

/** Platzhalter `%name%` im Snippet ersetzen (Werte als Text, kein HTML). */
export function format(text, values = {}) {
    return String(text ?? '').replace(/%(\w+)%/g, (match, key) => (key in values && values[key] !== null && values[key] !== undefined ? String(values[key]) : match));
}

/**
 * Body für POST /ld-ordo/offer: Warenkorb oder eine Mensura-Konfiguration; Mail nur für Gäste.
 * Gibt null zurück, wenn beim Konfigurator noch keine Konfiguration vorliegt.
 */
export function buildBody({ source, configuration = null, email = null, guest = false }) {
    const body = { source: source === 'configuration' ? 'configuration' : 'cart' };
    if (body.source === 'configuration') {
        if (!configuration || typeof configuration !== 'object') {
            return null;
        }
        body.configuration = configuration;
    }
    if (guest) {
        body.email = String(email ?? '').trim();
    }

    return body;
}

/** Link zum PDF auf dieser Domain (nicht die Domain aus deepLink, die kann eine andere des Verkaufskanals sein). */
export function pdfUrl(template, deepLink) {
    const match = CODE.exec(String(deepLink ?? ''));
    if (!match || !template || !template.includes(PLACEHOLDER_CODE)) {
        return null;
    }

    return template.replace(PLACEHOLDER_CODE, match[1].toLowerCase());
}

/** Fehlermeldung aus der Antwort (`errors[0].detail` ist schon in der Sprache der Sitzung), sonst der Rückfalltext. */
export function errorMessage(body, fallback) {
    const detail = body && Array.isArray(body.errors) && body.errors[0] ? body.errors[0].detail : null;

    return typeof detail === 'string' && detail.trim() !== '' ? detail : fallback;
}

/** Gehört der Fehler zur Mail-Eingabe (Gast ohne oder mit ungültiger Mail)? Dann am Feld anzeigen. */
export function isEmailError(status, body, guest) {
    if (!guest || status !== 400) {
        return false;
    }
    const error = body && Array.isArray(body.errors) ? body.errors[0] : null;
    const details = error && error.meta && Array.isArray(error.meta.details) ? error.meta.details : [];

    // Leerer Warenkorb/ungültige Konfiguration kommen ebenfalls als 400; die Mail-Fehler haben keine Details
    // und nennen die E-Mail-Adresse.
    return details.length === 0 && /e-?mail/i.test(String(error && error.detail));
}

/** Rückmeldung nach dem Erstellen: unterwegs (Mail gesendet) oder erstellt, aber Mail nicht gesendet. */
export function resultText(offer, texts) {
    const values = { number: offer && offer.number, email: offer && offer.email };

    return offer && offer.sent === false ? format(texts.notSent, values) : format(texts.success, values);
}

/** Letzte Konfiguration je Produkt aus ldMensura:configurationChange (auch wenn sie vor dem Knopf kam). */
export function createConfigurationStore() {
    const latest = new Map();

    return {
        remember(detail) {
            if (detail && detail.productId && detail.configuration) {
                latest.set(String(detail.productId).toLowerCase(), detail.configuration);
            }
        },
        get(productId) {
            return productId ? latest.get(String(productId).toLowerCase()) ?? null : null;
        },
    };
}
