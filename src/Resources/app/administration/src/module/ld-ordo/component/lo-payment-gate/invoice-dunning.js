/**
 * G-36 (Gesamttest 21.12., Vertrag 1.43, 5.26.2): Mahnstand der Rechnung auf der Zahlungskarte der Akte, aus
 * `GET …/payment` `invoiceDunning` (Pecunia `forOrders`, ab Zahlungsalltag 1.3). Reine Regeln ohne Shopware, damit sie
 * mit `node --test` prüfbar sind (tests/Arbeitsplatz/invoice-dunning.test.mjs). Texte liefern Snippet-Schlüssel mit Werten.
 */

/** Forderung noch offen (nicht bezahlt bzw. erledigt)? */
export function isOpen(dunning) {
    return !!dunning && dunning.closed !== true && dunning.state !== 'closed';
}

/** Läuft Mahnwesen an der offenen Rechnung (Stufe verschickt, Mahnsperre, Inkasso oder überfällig)? Dann nie „Zahlung geklärt“. */
export function isDunning(dunning) {
    return isOpen(dunning) && ((Number(dunning.level) || 0) > 0 || dunning.dunningBlocked === true || dunning.collection === true || dunning.overdue === true);
}

/** Status-Baustein (DESIGN.md 3): Inkasso bzw. Mahnung rot, Erinnerung/überfällig/Sperre gelb, offen ohne Mahnung grau, bezahlt grün. */
export function statusState(dunning) {
    if (!dunning) {
        return null;
    }
    if (!isOpen(dunning)) {
        return 'ok';
    }
    if (dunning.collection === true || dunning.kind === 'notice') {
        return 'error';
    }

    return isDunning(dunning) ? 'warn' : 'off';
}

/**
 * Kopfzeile der Karte als Snippet-Schlüssel (unter `ld-ordo.payment.invoice.`) mit Werten:
 * offen gemahnt „Rechnung 1016: 1. Mahnung“, Inkasso, offen ohne Mahnung, „bezahlt nach 1. Mahnung“ bzw. „bezahlt“.
 */
export function statusText(dunning) {
    const number = dunning.invoiceNumber || '–';
    const level = Number(dunning.level) || 0;
    if (!isOpen(dunning)) {
        return level > 0 && dunning.levelName ? { key: 'statusPaidAfter', values: { number, level: dunning.levelName } } : { key: 'statusPaid', values: { number } };
    }
    if (dunning.collection === true) {
        return { key: 'statusCollection', values: { number } };
    }
    if (level > 0 && dunning.levelName) {
        return { key: 'statusLevel', values: { number, level: dunning.levelName } };
    }

    return { key: dunning.overdue === true ? 'statusOverdue' : 'statusOpen', values: { number } };
}

/**
 * Zeilen der Karte (Begriff → Wert) als Snippet-Schlüssel mit Werten; Datum und Geld formatiert der Aufrufer über
 * `format` {day(value), money(value)}. Leere Angaben entfallen.
 */
export function rows(dunning, format) {
    const result = [];
    const level = Number(dunning.level) || 0;
    if (level > 0 && dunning.levelName) {
        result.push({ term: 'level', key: dunning.lastNoticeAt ? 'levelAt' : 'levelValue', values: { level: dunning.levelName, at: format.day(dunning.lastNoticeAt) } });
    } else if (isOpen(dunning)) {
        result.push({ term: 'level', key: 'levelNone', values: {} });
    }
    if (isOpen(dunning) && dunning.openAmount !== null && dunning.openAmount !== undefined) {
        result.push({ term: 'open', key: dunning.dueDate ? 'openDue' : 'openValue', values: { amount: format.money(dunning.openAmount), due: format.day(dunning.dueDate) } });
    }
    if ((Number(dunning.feeTotal) || 0) > 0) {
        result.push({ term: 'fees', key: 'feesValue', values: { amount: format.money(dunning.feeTotal) } });
    }
    if (dunning.dunningBlocked === true) {
        result.push({ term: 'blocked', key: dunning.blockReason ? 'blockedReason' : 'blockedValue', values: { reason: dunning.blockReason || '' } });
    } else if (isOpen(dunning) && dunning.nextDueDate) {
        result.push({ term: 'next', key: 'nextValue', values: { at: format.day(dunning.nextDueDate) } });
    }
    if (dunning.source === 'lexware') {
        result.push({ term: 'source', key: dunning.sourceDate ? 'sourceLexwareAt' : 'sourceLexware', values: { at: format.day(dunning.sourceDate) } });
    }

    return result;
}
