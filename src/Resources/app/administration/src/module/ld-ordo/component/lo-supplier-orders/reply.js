/**
 * Regeln für „Antwort erfassen“ (Vertrag 1.38, 5.22), ohne Shopware testbar.
 * G-10 (Gesamttest 21.12.): Paketdienst bei der Versandmeldung Pflicht (Server prüft auch); beim Testlieferanten (Sandbox,
 * Lieferantennummer `SANDBOX`) Sendungsnummern nur mit `TEST-`; V-6 (Volltest 2): sonst Speichern gesperrt.
 * G-17: Auftragsnummer des Lieferanten mit der schon bekannten (z. B. aus der Auftragsbestätigung, `CD-GT-1`) vorbelegen.
 */
export const SANDBOX_SUPPLIER_NUMBER = 'SANDBOX';
export const SANDBOX_TRACKING_PREFIX = 'TEST-';

export function isSandbox(order) {
    return order?.payload?.supplierNumber === SANDBOX_SUPPLIER_NUMBER;
}

/** Sendungsnummern aus dem Text (Komma, Leerzeichen, Zeilen) wie der Server. */
export function trackingCodes(text) {
    return [...new Set(String(text || '').split(/[\s,;]+/).map((code) => code.trim()).filter(Boolean))];
}

/** Sendungsnummern, die beim Testlieferanten nicht mit `TEST-` beginnen (sonst leer). */
export function nonSandboxCodes(order, text) {
    return isSandbox(order) ? trackingCodes(text).filter((code) => !code.startsWith(SANDBOX_TRACKING_PREFIX)) : [];
}

/** Vorbelegung der Lieferanten-Auftragsnummer: an der Lieferantenbestellung, sonst die einer Antwort. */
export function knownReference(order) {
    if (order?.supplierReference) {
        return String(order.supplierReference);
    }
    const reply = (order?.replies || []).find((entry) => entry?.reference || entry?.supplierReference);

    return reply ? String(reply.reference || reply.supplierReference) : '';
}

export function replyValid(reply) {
    if (!reply) {
        return false;
    }
    if (reply.kind === 'problem') {
        return String(reply.errorText || '').trim() !== '';
    }
    if (reply.kind === 'delivery_date') {
        return !!reply.deliveryDate;
    }
    if (reply.kind === 'shipment') {
        return String(reply.carrier || '').trim() !== '';
    }

    return true;
}
