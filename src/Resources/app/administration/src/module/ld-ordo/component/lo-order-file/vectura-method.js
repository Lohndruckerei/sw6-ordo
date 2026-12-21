/**
 * Versandart umgestellt (Benutzer 21.12.: „Die Änderung muss in der Übersicht oder Akte erscheinen“): Vectura schreibt jede Umstellung
 * in `order.customFields.ld_vectura_method_log` (Vectura-Vertrag sendungen.md 8.4, letzte 20). Ordo liest das Feld nur und zeigt jeden
 * Eintrag im Protokoll der Akte wie ein eigenes Ereignis (Typ `vectura_method_changed`); ohne Vectura bleibt die Liste leer.
 */
export const METHOD_LOG_FIELD = 'ld_vectura_method_log';
export const METHOD_EVENT_TYPE = 'vectura_method_changed';

const num = (value) => (typeof value === 'number' && Number.isFinite(value) ? value : null);
const text = (value) => (typeof value === 'string' && value.trim() !== '' ? value.trim() : null);

/** Einträge des Feldes als Protokoll-Ereignisse (gleiche Form wie `ld_ordo_event`). */
export function methodEvents(order) {
    const log = order?.customFields?.[METHOD_LOG_FIELD];
    if (!Array.isArray(log)) {
        return [];
    }

    return log
        .filter((entry) => entry && typeof entry === 'object' && text(entry.at) && !Number.isNaN(Date.parse(entry.at)))
        .map((entry, index) => ({
            id: `vectura-method-${index}-${entry.at}`,
            createdAt: entry.at,
            type: METHOD_EVENT_TYPE,
            positionId: null,
            userName: text(entry.userName),
            message: null,
            payload: {
                plugin: 'vectura',
                from: text(entry.fromName),
                to: text(entry.toName),
                shippingBefore: num(entry.shippingBefore),
                shippingAfter: num(entry.shippingAfter),
            },
        }));
}

/** Ordos Ereignisse und Vecturas Umstellungen zusammen, neueste zuerst. */
export function withMethodEvents(events, order) {
    return [...(events || []), ...methodEvents(order)].sort((a, b) => (a.createdAt < b.createdAt ? 1 : -1));
}
