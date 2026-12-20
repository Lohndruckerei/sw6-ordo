/**
 * Liefertermin-Ampel (W3, Vertrag 1.41, admin-api.md 5.24.2): Hilfen ohne Shopware, geprüft mit tests/Arbeitsplatz/deadline.test.mjs.
 * Der Server rechnet `deadline` {state, basis, dueDate, finishDate, bufferDays, transitDays}; hier nur Auswahl und Darstellung.
 */

/** Ampel → Zustand von `ldd-status` (Farben nur aus den Status-Tokens). */
export const DEADLINE_STATUS = { green: 'ok', yellow: 'warn', red: 'err' };

const RANK = { red: 0, yellow: 1, green: 2 };

/** Schlechteste Ampel aus einer Liste (rot vor gelb vor grün); bei Gleichstand der frühere Termin. */
export function worstDeadline(list) {
    return (Array.isArray(list) ? list : [])
        .filter((deadline) => deadline && RANK[deadline.state] !== undefined)
        .sort((a, b) => RANK[a.state] - RANK[b.state] || String(a.dueDate).localeCompare(String(b.dueDate)))[0] || null;
}

/** IDs in Päckchen zu höchstens `size` (Server nimmt 200 je Anfrage). */
export function chunks(ids, size = 200) {
    const unique = [...new Set((ids || []).filter(Boolean))];
    const result = [];
    for (let i = 0; i < unique.length; i += size) {
        result.push(unique.slice(i, i + size));
    }
    return result;
}

/** `GET /deadlines` für beliebig viele Positionen; Fehler ergeben eine leere Antwort (die Ampel ist nur Zusatz). */
export async function fetchDeadlines(httpClient, headers, positionIds) {
    const result = {};
    for (const ids of chunks(positionIds)) {
        try {
            // eslint-disable-next-line no-await-in-loop
            const { data } = await httpClient.get('/_action/ld-ordo/deadlines', { headers, params: { positionIds: ids.join(',') } });
            Object.assign(result, data?.deadlines || {});
        } catch {
            // ohne Ampel weiter
        }
    }
    return result;
}

/** Datum JJJJ-MM-TT → TT.MM. (kurz, für Tooltips). */
export function shortDay(day) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(day || ''));
    return match ? `${match[3]}.${match[2]}.` : '';
}
