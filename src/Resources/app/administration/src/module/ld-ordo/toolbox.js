/**
 * Werkzeugkasten „Position bewegen“ (Vertrag 1.53.7, admin-api.md 5.34.15; Admin-Design 4.25, DESIGN.md 7.53): `moveButton` und
 * `returnButton` je Position vom Server an `ldd-station-actions`, `ldd-work-card` und `ldd-position-tools` durchreichen.
 * Ohne die Felder (älterer Server) bleibt es beim alten Knopf „Verschieben“ nach Recht bzw. `canMove`.
 * Ohne Shopware-Abhängigkeit, damit es sich mit `node --test` prüfen lässt (tests/Arbeitsplatz/toolbox.test.mjs).
 */

/** Liefert der Server den Werkzeugkasten für diese Zeile (Position, Listenzeile, Aufgabe)? */
export function hasToolbox(row) {
    return !!row && !!row.moveButton && typeof row.moveButton === 'object';
}

/**
 * Props für den Kasten einer Position: `{ move, moveButton, returnButton }`. Mit den Feldern des Servers immer mit `move` (Plätze fest,
 * was nicht geht, ist grau mit Grund); ohne sie `fallback` (alte Regel, z. B. Recht und `canMove`), dann nur `move` oder nichts.
 *
 * @param {object|null} row Zeile mit `moveButton`/`returnButton` (Listenzeile, `positions[id]` aus actions, DAL-Entity)
 * @param {{ positionId: string, label?: string, workspaceId?: string|null, fallback?: boolean }} options
 */
export function boxProps(row, { positionId, label = '', workspaceId = null, fallback = false } = {}) {
    if (!positionId) {
        return { move: null, moveButton: null, returnButton: null };
    }
    const box = hasToolbox(row);
    const move = box || fallback
        ? { positionIds: [positionId], labels: { [positionId]: label || '' }, ...(workspaceId ? { workspaceId } : {}) }
        : null;

    return {
        move,
        moveButton: box ? row.moveButton : null,
        returnButton: box ? (row.returnButton || null) : null,
    };
}

/** Darf die Sammelleiste „Verschieben“ zeigen? Alte Regel (`fallback`) oder mindestens eine Zeile, die sich bewegen lässt. */
export function bulkMovable(rows, fallback = false) {
    return fallback || (rows || []).some((row) => hasToolbox(row) && row.moveButton.mode !== 'none');
}

/**
 * Kästen aus geladenen `ld_ordo_position` (DAL, Laufzeitfelder des ToolboxSubscribers) nach Positions-ID und nach Shopware-Bestellposition:
 * `{ byPosition: { [id]: { positionId, moveButton, returnButton } }, byLineItem: { [orderLineItemId]: … } }`. Zeilen ohne Kasten fehlen.
 */
export function toolboxIndex(positions) {
    const byPosition = {};
    const byLineItem = {};
    [...(positions || [])].forEach((position) => {
        if (!position?.id || !hasToolbox(position)) {
            return;
        }
        const entry = { positionId: position.id, moveButton: position.moveButton, returnButton: position.returnButton || null };
        byPosition[position.id] = entry;
        if (position.orderLineItemId) {
            byLineItem[position.orderLineItemId] = entry;
        }
    });

    return { byPosition, byLineItem };
}

/**
 * Eine DAL-Anfrage für eine ganze Liste (`ld_ordo_position` nach ID oder Bestellposition); der Server setzt `moveButton`/`returnButton`
 * bei dieser Route selbst. Ohne Leserecht oder bei Fehlern leer, die Liste bleibt dann ohne Kasten.
 *
 * @param {object} repositoryFactory Shopware-Dienst
 * @param {Function} Criteria `Shopware.Data.Criteria`
 * @param {{ positionIds?: string[], lineItemIds?: string[] }} ids
 */
export async function loadToolboxes(repositoryFactory, Criteria, { positionIds = [], lineItemIds = [] } = {}) {
    const ids = [...new Set(positionIds.filter(Boolean))];
    const lineItems = [...new Set(lineItemIds.filter(Boolean))];
    if (!ids.length && !lineItems.length) {
        return toolboxIndex([]);
    }
    const criteria = new Criteria(1, Math.min(500, ids.length + lineItems.length));
    const filters = [];
    if (ids.length) {
        filters.push(Criteria.equalsAny('id', ids));
    }
    if (lineItems.length) {
        filters.push(Criteria.equalsAny('orderLineItemId', lineItems));
    }
    criteria.addFilter(filters.length > 1 ? Criteria.multi('OR', filters) : filters[0]);
    try {
        return toolboxIndex(await repositoryFactory.create('ld_ordo_position').search(criteria));
    } catch {
        return toolboxIndex([]);
    }
}
