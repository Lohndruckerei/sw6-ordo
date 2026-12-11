/**
 * Hinweis „Rechnungskauf gesperrt“ im Kopf der Akte (Vertrag 1.17, 5.10.2): reine Regeln ohne Shopware, damit sie
 * mit `node --test` prüfbar sind (tests/Arbeitsplatz/invoice-blocked.test.mjs). Nur Anzeige, Ordos Ablauf bleibt gleich.
 */

/** Sperre aus `ld_ordo_order.invoiceBlocked`, nur wenn `blocked` true ist, sonst null. */
export function activeBlock(value) {
    return value && value.blocked === true ? value : null;
}

/**
 * Ziel des Verweises „Bestellung <orderNumber>“ auf die Akte mit dem Sperr-Eintrag; null, wenn es keine gibt oder es
 * dieselbe Akte ist. Im Vollbild-Arbeitsplatz bleibt der Sprung im Arbeitsplatz (Route `ld.ordo.workspaceOrder`).
 */
export function blockLink(block, currentOrdoOrderId, route = null) {
    const id = block?.ordoOrderId;
    if (!id || String(id).toLowerCase() === String(currentOrdoOrderId || '').toLowerCase()) {
        return null;
    }
    const area = route?.params?.area;
    return area && String(route?.name || '').startsWith('ld.ordo.workspace')
        ? { name: 'ld.ordo.workspaceOrder', params: { area, id } }
        : { name: 'ld.ordo.detail', params: { id } };
}
