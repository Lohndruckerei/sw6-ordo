/**
 * G-35 (Gesamttest 21.12., Vertrag 1.43, 5.26.1): Ersatz und Geld im Dialog „Entscheiden“ der Retoure. Reine Regeln ohne
 * Shopware, damit sie mit `node --test` prüfbar sind (tests/Arbeitsplatz/return-double-settlement.test.mjs).
 */

const REFUNDS = ['refund_full', 'refund_partial'];

/** Erstattung über Pecunia? */
export function isRefund(resolution) {
    return REFUNDS.includes(resolution);
}

/** Vorschlag je Position mit Ersatz: Retourenmenge minus Ersetztes (`suggested` aus `replacementConflicts`). */
export function suggestedQuantities(conflicts) {
    return Object.fromEntries((conflicts || []).map((c) => [c.orderLineItemId, Number(c.suggested) || 0]));
}

/** Gewählte Menge je Position, begrenzt auf 0 bis Retourenmenge. */
function chosen(conflict, quantities) {
    const value = Number(quantities?.[conflict.orderLineItemId]);
    if (!Number.isFinite(value)) {
        return Number(conflict.returned) || 0;
    }

    return Math.min(Math.max(0, Math.round(value)), Number(conflict.returned) || 0);
}

/** Positionen, bei denen trotz Ersatz noch erstattet würde (gewählte Menge über dem Vorschlag). */
export function overlaps(resolution, conflicts, quantities) {
    if (!isRefund(resolution)) {
        return [];
    }

    return (conflicts || []).filter((c) => chosen(c, quantities) > (Number(c.suggested) || 0));
}

/** Warnung zeigen: Erstattung gewählt und es läuft Ersatz. */
export function showWarning(resolution, conflicts) {
    return isRefund(resolution) && (conflicts || []).length > 0;
}

/** Bestätigung nötig: mindestens eine Position würde ersetzt und erstattet. */
export function needsConfirmation(resolution, conflicts, quantities) {
    return overlaps(resolution, conflicts, quantities).length > 0;
}

/**
 * Felder für `POST /return/{id}/decide`: `refundQuantities` nur für Positionen mit Ersatz, `confirmDoubleSettlement` nur bei
 * Überschneidung und gesetztem Häkchen. Ohne Ersatz bzw. ohne Erstattung leer.
 */
export function decidePayload(resolution, conflicts, quantities, confirmed) {
    if (!showWarning(resolution, conflicts)) {
        return {};
    }
    const payload = { refundQuantities: Object.fromEntries(conflicts.map((c) => [c.orderLineItemId, chosen(c, quantities)])) };
    if (needsConfirmation(resolution, conflicts, quantities) && confirmed === true) {
        payload.confirmDoubleSettlement = true;
    }

    return payload;
}

/** Alles Erstattbare ist ersetzt (alle Positionen der Retoure haben Ersatz und Menge 0) → „Nichts erstatten“ vorschlagen. */
export function nothingLeft(positions, conflicts, quantities) {
    const byId = Object.fromEntries((conflicts || []).map((c) => [c.orderLineItemId, c]));

    return (positions || []).length > 0 && positions.every((p) => byId[p.orderLineItemId] && chosen(byId[p.orderLineItemId], quantities) === 0);
}
