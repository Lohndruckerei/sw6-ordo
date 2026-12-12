/**
 * Regeln der Seitenleiste „Auftrag“ (lo-order-panel, Vertrag 1.20, 5.11), ohne Shopware-Abhängigkeit, damit sie sich mit
 * `node --test` prüfen lassen (tests/Arbeitsplatz/panel.test.mjs).
 */
import { MOVE_PREFIX } from '../../constants.js';

export const ON_HOLD = 'on_hold';

/** Anzahl Notizen bzw. Protokolleinträge in der Seitenleiste. */
export const PANEL_LIMIT = 5;

/**
 * Status vor dem letzten Anhalten einer Position: `payload.from` des jüngsten `state_changed` mit `payload.to = on_hold`
 * (Events in beliebiger Reihenfolge, `createdAt` ISO 8601); null, wenn es keinen gibt.
 */
export function stateBeforeHold(events, positionId) {
    const holds = (events || [])
        .filter((event) => event?.type === 'state_changed' && event.positionId === positionId
            && event.payload?.to === ON_HOLD && event.payload?.from && event.payload.from !== ON_HOLD)
        .sort((a, b) => String(b.createdAt || '').localeCompare(String(a.createdAt || '')));

    return holds.length ? holds[0].payload.from : null;
}

/**
 * Wechsel für „Fortsetzen“: der vom Server angebotene Wechsel zurück in den Status vor dem Anhalten, zuerst eine normale
 * Aktion (z. B. `release`), sonst `move_<status>`; null, wenn es keinen gibt (dann Dialog „Weiterleiten“).
 */
export function resumeTransition(previous, transitions) {
    if (!previous) {
        return null;
    }
    const matching = (transitions || []).filter((transition) => transition.to === previous && transition.action !== 'cancel');

    return matching.find((transition) => !transition.action.startsWith(MOVE_PREFIX)) || matching[0] || null;
}

/** Kann die Position weitergeleitet werden (Rückfall für „Fortsetzen“)? */
export function hasMoves(transitions) {
    return (transitions || []).some((transition) => transition.action.startsWith(MOVE_PREFIX));
}

/**
 * Einträge für die Seitenleiste: neueste zuerst, `notes` = Typ `note`, `log` = alle anderen. Mit `positionId` nur Einträge
 * dieser Position und des Auftrags (ohne Position), sonst alle. Je höchstens `limit`.
 */
export function splitEvents(events, positionId = null, limit = PANEL_LIMIT) {
    const sorted = [...(events || [])]
        .filter((event) => !positionId || !event.positionId || event.positionId === positionId)
        .sort((a, b) => String(b.createdAt || '').localeCompare(String(a.createdAt || '')));

    return {
        notes: sorted.filter((event) => event.type === 'note').slice(0, limit),
        log: sorted.filter((event) => event.type !== 'note').slice(0, limit),
    };
}
