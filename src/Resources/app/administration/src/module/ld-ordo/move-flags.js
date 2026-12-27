/**
 * Kennzeichen an Positionen ab 1.52/1.53 (admin-api.md 5.34.4, 5.35.3), ohne Shopware-Abhängigkeit, damit sie sich mit `node --test`
 * prüfen lassen (tests/Arbeitsplatz/move-flags.test.mjs).
 */

/** Zustände einer Verschiebung, in denen der Empfänger das Kennzeichen „von …: Grund“ sieht. */
export const MOVE_OPEN_STATES = ['open', 'started'];

/**
 * Kennzeichen für `ldd-work-card flags`: „Weg verlassen“ und „Abweichung“ (`deviation` = `{count, open}` bzw. null).
 * `t(key, count)` liefert den Text (in der Komponente `$tc`).
 */
export function positionFlags(item, t) {
    const flags = [];
    if (item?.offPath) {
        flags.push({ key: 'offPath', label: t('ld-ordo.path.offPath', 1), color: 'c4', icon: 'regular-exclamation-triangle', title: t('ld-ordo.path.offPathHelp', 1) });
    }
    const deviation = item?.deviation;
    if (deviation && Number(deviation.count) > 0) {
        const count = Number(deviation.count);
        flags.push({ key: 'deviation', label: t(Number(deviation.open) > 0 ? 'ld-ordo.deviation.flagOpen' : 'ld-ordo.deviation.flag', count), color: 'c3',
            icon: 'regular-exclamation-triangle', title: t('ld-ordo.deviation.flagHelp', 1) });
    }

    return flags;
}

/**
 * `moveIn` (Form wie 5.34.4) aus einem Datensatz `ld_ordo_move` (DAL, lesen mit `ld_ordo_move:read`), für Listen, die Positionen
 * über die DAL laden (Bereichsliste). `canUndo`/`canReturn` sind hier nur Vorschläge für die Knöpfe; der Server prüft beim Klick.
 */
export function moveInFromEntity(move, { userId = null, chef = false, canReturn = false } = {}) {
    if (!move || !MOVE_OPEN_STATES.includes(move.state)) {
        return null;
    }

    return {
        moveId: move.id,
        fromWorkspaceName: move.fromWorkspaceName || null,
        fromStationName: move.fromStationName || null,
        // G19: wie der Server (MoveRules::moveIn), „fetch“ = Zu mir holen
        kind: move.kind === 'fetch' ? 'fetch' : 'move',
        userName: move.userName || null,
        reason: move.reasonLabel || null,
        text: move.text || null,
        at: move.createdAt || null,
        canUndo: move.state === 'open' && (chef || (!!userId && move.userId === userId)),
        canReturn: !!canReturn,
    };
}

/** Neueste offene Verschiebung je Position: `{ [positionId]: move }`. */
export function latestMoves(moves) {
    const result = {};
    (moves || []).forEach((move) => {
        if (!move?.positionId || !MOVE_OPEN_STATES.includes(move.state)) {
            return;
        }
        const known = result[move.positionId];
        if (!known || String(move.createdAt || '') > String(known.createdAt || '')) {
            result[move.positionId] = move;
        }
    });

    return result;
}

/** Kennzeichen `deviation` je Position aus Datensätzen `ld_ordo_deviation` (ohne zurückgezogene), wie der Server (5.35.3). */
export function deviationFlags(deviations) {
    const result = {};
    (deviations || []).forEach((deviation) => {
        if (!deviation?.positionId || deviation.state === 'withdrawn') {
            return;
        }
        const flag = result[deviation.positionId] || { count: 0, open: 0 };
        flag.count += 1;
        flag.open += deviation.state === 'open' ? 1 : 0;
        result[deviation.positionId] = flag;
    });

    return result;
}
