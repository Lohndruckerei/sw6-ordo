/**
 * Regeln der Abweichung von der Bestellung in der Akte (Vertrag 1.53, admin-api.md 5.35), ohne Shopware-Abhängigkeit, damit sie sich mit
 * `node --test` prüfen lassen (tests/Arbeitsplatz/deviation-model.test.mjs). Der Server prüft dieselben Regeln (DeviationRules).
 */

export const DECISIONS = ['notice', 'surcharge', 'silent'];

/** Text in der Sprache des Benutzers aus `{de-DE, en-GB}` (oder einem fertigen Text). */
export function textOf(value, locale = 'de-DE') {
    if (!value) {
        return '';
    }
    if (typeof value === 'string') {
        return value;
    }

    return value[locale] || value['de-DE'] || value['en-GB'] || Object.values(value)[0] || '';
}

/**
 * Warum sich die Entscheidung nicht (mehr) ändern lässt, wie `DeviationRules::decideBlocked`: `withdrawn` (hinfällig), `surcharge`
 * (nachberechnet, zurück nur über Gutschrift), `invoice` (entschieden und Rechnung schon erstellt); sonst null.
 */
export function deviationLock(deviation, invoiceExists) {
    if (!deviation || deviation.state === 'withdrawn') {
        return 'withdrawn';
    }
    if (deviation.decision === 'surcharge') {
        return 'surcharge';
    }
    if (deviation.state === 'decided' && invoiceExists) {
        return 'invoice';
    }

    return null;
}

/** Status-Baustein der Entscheidung: noch offen (wirkt wie Hinweis) gelb, entschieden grün, hinfällig grau. */
export function decisionState(deviation) {
    if (!deviation || deviation.state === 'withdrawn') {
        return { state: 'off', key: 'withdrawn' };
    }
    if (deviation.state === 'open' || !deviation.decision) {
        return { state: 'warn', key: 'open' };
    }

    return { state: 'ok', key: deviation.decision };
}

/** Abweichungen einer Position bzw. eine einzelne (Aufgabe `deviation`), zurückgezogene nie. */
export function deviationsFor(list, { positionId = null, deviationId = null } = {}) {
    return (list || []).filter((deviation) => deviation.state !== 'withdrawn'
        && (!deviationId || deviation.id === deviationId)
        && (!positionId || deviation.positionId === positionId));
}

/** Nur geänderten Kundentext mitschicken (sonst bleibt die Vorgabe des Servers und `textEdited` falsch). */
export function decideBody(deviation, decision, text, reason) {
    const body = { decision };
    const trimmed = String(text ?? '').trim();
    if (trimmed && trimmed !== deviation.customerText) {
        body.customerText = trimmed.slice(0, 500);
    }
    const note = String(reason ?? '').trim();
    if (note) {
        body.reason = note.slice(0, 1000);
    }

    return body;
}
