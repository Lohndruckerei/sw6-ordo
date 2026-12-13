/**
 * Sperre der Statusfelder in der Shopware-Bestellansicht (Vertrag 1.22, 5.13.11): Den Bestell- und Lieferstatus führt Ordo,
 * solange die Einstellung `ordoControlsOrderState` an ist (Vorgabe) und es zur Bestellung eine Ordo-Akte gibt.
 * Reine Regeln ohne Shopware (tests/Arbeitsplatz/order-path.test.mjs).
 */
export const LOCKED_TYPES = ['order', 'order_delivery'];

/** Gesperrt? `setting` = Wert der Einstellung (null/undefined = Vorgabe an), `hasFile` = Ordo-Akte vorhanden, `unlocked` = von Hand freigegeben. */
export function isLocked(stateType, setting, hasFile, unlocked = false) {
    return LOCKED_TYPES.includes(stateType) && setting !== false && !!hasFile && !unlocked;
}
