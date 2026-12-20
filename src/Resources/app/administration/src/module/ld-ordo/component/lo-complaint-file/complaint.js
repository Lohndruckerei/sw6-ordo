import { authHeaders } from '../../../../ld-admin-design/api.js';
import { formatDate as baseFormatDate, formatDateTime as baseFormatDateTime, formatMoney as baseFormatMoney } from '../../../../ld-admin-design/format.js';

/**
 * Reklamationen im Admin (Vertrag admin-api.md 1.10/1.12, 5.7): gemeinsame Helfer für Akte, Liste und Modale.
 * Alle Aufrufe gehen über die Admin-Routen /_action/ld-ordo/… (5.7.12); Rechte prüft der Server.
 */

const BASE = '/_action/ld-ordo';

/** Status (5.7.2) in der Reihenfolge des Ablaufs. */
export const COMPLAINT_STATES = [
    'submitted', 'supplier_notified', 'supplier_decided', 'in_review', 'waiting_for_customer', 'decided', 'executing', 'resolved',
];

/** Stabile Schlüssel (5.7.1); Anzeigenamen nur über Snippets, unbekannte wie `other`. */
export const PROBLEM_TYPES = ['transport_damage', 'print_error', 'wrong_item', 'wrong_quantity', 'wrong_config', 'other'];
export const PROPOSAL_TYPES = ['reproduction', 'price_reduction', 'credit_full'];
export const RESOLUTIONS = ['reproduction', 'price_reduction', 'credit_full', 'rejected'];
export const STAFF_CHANNELS = ['phone', 'mail', 'portal', 'storefront', 'other'];
export const SUPPLIER_RESULTS = ['accepted', 'partial', 'rejected'];

/** Aktionen mit Statuswechsel bzw. Ausführung in der Reihenfolge der Knöpfe (allowedActions kommt vom Server). */
export const ACTIONS = ['notify_supplier', 'supplier_decision', 'review', 'request_info', 'resume', 'decide', 'replacement', 'settle', 'resolve', 'reopen'];

/** Recht je Aktion (5.7.12); `decide` und `reopen` brauchen ld_ordo.complaint_decide. */
export const ACTION_PRIVILEGE = {
    decide: 'ld_ordo.complaint_decide',
    reopen: 'ld_ordo.complaint_decide',
};

/** Route je Aktion. */
export const ACTION_PATH = {
    notify_supplier: 'notify-supplier',
    supplier_decision: 'supplier-decision',
    review: 'review',
    request_info: 'request-info',
    resume: 'resume',
    decide: 'decide',
    replacement: 'replacement',
    settle: 'settle',
    resolve: 'resolve',
    reopen: 'reopen',
    update: 'update',
};

/** Statusbaustein (DESIGN.md 7.x `ldd-status`): warten auf uns = warn, entschieden/erledigt = ok, abgelehnt = off. */
/**
 * Vorbelegung des Entscheidungsdialogs aus dem Vorschlag des Kunden (Testtag 20.12. A4 „Nichts doppelt eintippen“): Art wie
 * vorgeschlagen; beim Preisnachlass der Wunsch als Prozent bzw. Bruttobetrag (so gibt ihn der Kunde an). Ohne Vorschlag leer.
 *
 * @param {{proposalType?: string|null, proposalAmount?: {net: number, gross: number}|null, proposalPercent?: number|null}} complaint
 * @returns {{resolution: string|null, amountKind: string, amount: number|null, percent: number|null}}
 */
export function decisionDefaults(complaint) {
    const type = RESOLUTIONS.includes(complaint?.proposalType) ? complaint.proposalType : null;
    const defaults = { resolution: type, amountKind: 'net', amount: null, percent: null };
    if (type !== 'price_reduction') {
        return defaults;
    }
    if (complaint.proposalPercent > 0) {
        return { ...defaults, amountKind: 'percent', percent: complaint.proposalPercent };
    }
    if (complaint.proposalAmount?.gross > 0) {
        return { ...defaults, amountKind: 'gross', amount: complaint.proposalAmount.gross };
    }
    if (complaint.proposalAmount?.net > 0) {
        return { ...defaults, amount: complaint.proposalAmount.net };
    }

    return defaults;
}

export function complaintStateKind(state, resolution = null) {
    if (state === 'resolved' || state === 'decided' || state === 'executing') {
        return resolution === 'rejected' ? 'off' : 'ok';
    }
    return 'warn';
}

/**
 * Text zu einem Schlüssel aus den eigenen Snippets (Sprache der Administration). Ein Label vom Server kommt in der
 * Sprache des Context (im Admin meist en) und dient nur als Rückfall für Schlüssel ohne eigenes Snippet.
 */
export function keyLabel(vm, group, key, fallback = null) {
    if (!key) {
        return '–';
    }
    const path = `ld-ordo.complaint.${group}.${key}`;
    return vm.$te(path) ? vm.$tc(path) : (fallback || key);
}

function http() {
    return Shopware.Application.getContainer('init').httpClient;
}

/** Header aus der Vorlage (DESIGN.md 7.26): Token, JSON, Sprache der Oberfläche; `extra` überschreibt (z. B. Content-Type beim Hochladen). */
function headers(extra = {}) {
    return authHeaders(extra);
}

export async function getComplaint(complaintId) {
    return (await http().get(`${BASE}/complaint/${complaintId}`, { headers: headers() })).data;
}

export async function getOptions(ordoOrderId, receivedAt = null) {
    const params = receivedAt ? { receivedAt } : {};
    return (await http().get(`${BASE}/order/${ordoOrderId}/complaint-options`, { headers: headers(), params })).data;
}

export async function createComplaint(ordoOrderId, payload) {
    return (await http().post(`${BASE}/order/${ordoOrderId}/complaint`, payload, { headers: headers() })).data;
}

export async function runAction(complaintId, action, payload = {}) {
    return (await http().post(`${BASE}/complaint/${complaintId}/${ACTION_PATH[action]}`, payload, { headers: headers() })).data;
}

export async function addComment(complaintId, payload) {
    return (await http().post(`${BASE}/complaint/${complaintId}/comment`, payload, { headers: headers() })).data;
}

export async function addMedia(complaintId, uploadIds) {
    return (await http().post(`${BASE}/complaint/${complaintId}/media`, { uploadIds }, { headers: headers() })).data;
}

/** Lieferantennamen je Position aus der Zuteilung der Akte (wie lo-order-file), ohne Code von LieferLotse. */
export async function supplierCandidates(ordoOrderId) {
    try {
        return (await http().get(`${BASE}/order/${ordoOrderId}/supplier-candidates`, { headers: headers() })).data?.positions || {};
    } catch {
        return {};
    }
}

/** Datei einer Reklamation als Blob (privat, nur über Ordos Route mit Anmeldung, 5.7.4). */
export async function mediaBlob(complaintId, mediaId) {
    const response = await http().get(`${BASE}/complaint/${complaintId}/media/${mediaId}`, {
        headers: headers(),
        params: { inline: 1 },
        responseType: 'blob',
    });
    return response.data;
}

/**
 * Datei in Stücken hochladen (5.7.4): anmelden → Stücke → abschließen. `onProgress(0…1)`.
 * Gibt `{uploadId, fileName, size, mimeType}` zurück; 413/415 kommen als Fehler mit Text des Servers.
 */
export async function uploadFile(file, onProgress = () => {}) {
    const start = (await http().post(`${BASE}/complaint/upload`, {
        fileName: file.name,
        size: file.size,
        mimeType: file.type || null,
    }, { headers: headers() })).data;
    const size = start.chunkSize || 5 * 1024 * 1024;
    const chunks = start.chunks || Math.max(1, Math.ceil(file.size / size));
    for (let index = 0; index < chunks; index += 1) {
        // eslint-disable-next-line no-await-in-loop
        await http().put(`${BASE}/complaint/upload/${start.uploadId}/chunk/${index}`, file.slice(index * size, (index + 1) * size), {
            headers: headers({ 'Content-Type': 'application/octet-stream' }),
        });
        onProgress((index + 1) / chunks);
    }
    return (await http().post(`${BASE}/complaint/upload/${start.uploadId}/complete`, {}, { headers: headers() })).data;
}

/**
 * Link auf Pecunias Regulierungsseite (5.7.7) – nur, wenn die Route registriert ist (Pecunia ab 0.8.0 installiert).
 * Lose Kopplung: nur die Admin-Adresse, kein Code von Pecunia.
 */
export function pecuniaSettlementHref(router, complaint) {
    const settlement = complaint?.settlement;
    if (!router || !settlement || !['pending', 'failed'].includes(settlement.refundState)) {
        return null;
    }
    try {
        const resolved = router.resolve({
            name: 'ld.pecunia.settlement',
            query: { state: settlement.refundState === 'failed' ? 'failed' : 'pending', complaint: complaint.number },
        });
        return resolved?.matched?.length ? resolved.href : null;
    } catch {
        return null;
    }
}

/**
 * Zeitpunkte der Admin-API ohne Zeitzone („2026-12-08 17:16:06.197“) sind UTC; ohne „Z“ läse der Browser sie als
 * Ortszeit (eine Stunde zu früh). Werte mit Zeitzone und reine Tage („2026-12-22“) bleiben, wie sie sind.
 */
export function utcValue(value) {
    const text = String(value).trim();
    const match = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)$/.exec(text);
    return match ? `${match[1]}T${match[2]}Z` : value;
}

/** Datum bzw. Datum mit Uhrzeit in Sprache und Zeitzone des Benutzers (Vorlage format.js, DESIGN.md 7.26). */
export function formatDate(value) {
    return value ? baseFormatDate(utcValue(value)) : '–';
}

export function formatDateTime(value) {
    return value ? baseFormatDateTime(utcValue(value)) : '–';
}

/** Betrag `{net, gross, currency}` (5.7.1) als „12,00 € netto · 14,28 € brutto“. */
export function formatMoney(vm, money) {
    if (!money || ((money.net ?? null) === null && (money.gross ?? null) === null)) {
        return '–';
    }
    const currency = money.currency || null;
    const format = (value) => baseFormatMoney(Number(value || 0), { currency });
    return vm.$tc('ld-ordo.complaint.money', 0, { net: format(money.net), gross: format(money.gross) });
}

/**
 * Muster für mt-datepicker (Prop `format`, date-fns). Ohne festes Muster liest das Feld Getipptes nach der Admin-Sprache
 * (en: „dd/MM/yyyy“), „08.12.2026“ landete dann auf einem falschen Tag. Eine Funktion geht nicht: Das Feld formatiert
 * beim Tippen mit date-fns `format(value, muster)`, das einen Text braucht. vue-datepicker kürzt die Stellen nach der
 * Eingabe: „08.12.2026“, „8.12.2026“ und „8.12.26“ passen; andere Schreibweisen („2026-12-08“) lassen das Feld leer.
 */
export const DATE_INPUT_FORMAT = 'dd.MM.yyyy';

/** Tag „JJJJ-MM-TT“ als Date um 12 Uhr Ortszeit (Vorbelegung des Datumsfelds); ungültige Tage ergeben null. */
export function parseDateInput(text) {
    const value = String(text || '').trim();
    let year;
    let month;
    let day;
    let match = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(value);
    if (match) {
        [, year, month, day] = match.map(Number);
    } else {
        match = /^(\d{1,2})[./-](\d{1,2})[./-](\d{2}|\d{4})$/.exec(value);
        if (!match) {
            return null;
        }
        [, day, month, year] = match.map(Number);
        if (year < 100) {
            year += 2000;
        }
    }
    // Mittag statt Mitternacht: rechnet das Feld in eine andere Zeitzone des Benutzers um, bleibt es derselbe Tag
    const date = new Date(year, month - 1, day, 12, 0, 0, 0);
    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) {
        return null;
    }
    return date;
}

function isoDay(date) {
    const pad = (number) => String(number).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Tag „JJJJ-MM-TT“ aus einem Datum, Zeitpunkt (UTC ohne Zone wie utcValue) oder Tagestext; sonst null. */
export function localDay(value) {
    if (!value) {
        return null;
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(String(value))) {
        return String(value);
    }
    const date = value instanceof Date ? value : new Date(utcValue(value));
    return Number.isNaN(date.getTime()) ? null : isoDay(date);
}

/**
 * `days` Arbeitstage nach `date`. `offDays` = Set freier Tage „JJJJ-MM-TT“ aus dem Arbeitstage-Kalender (Vertrag 1.29, 5.19,
 * `loadOffDays`); ohne ihn Mo–Fr.
 */
export function addWorkingDays(date, days, offDays = null) {
    const result = new Date(date.getFullYear(), date.getMonth(), date.getDate(), 12);
    let left = days;
    while (left > 0) {
        result.setDate(result.getDate() + 1);
        const off = offDays ? offDays.has(isoDay(result)) : result.getDay() === 0 || result.getDay() === 6;
        if (!off) {
            left -= 1;
        }
    }
    return result;
}

/**
 * Freie Tage einer Art (`production`, `work`, …) aus dem Arbeitstage-Kalender (`GET /calendar/days`, Vertrag 1.29, 5.19.4) für die
 * nächsten `span` Tage ab heute als Set „JJJJ-MM-TT“; ohne Antwort null (dann gilt Mo–Fr).
 */
export async function loadOffDays(type = 'production', span = 120, today = new Date()) {
    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 12);
    const end = new Date(start.getTime());
    end.setDate(end.getDate() + span);
    try {
        const response = await http().get(`${BASE}/calendar/days`, { headers: headers(), params: { from: isoDay(start), to: isoDay(end) } });
        return new Set((response.data?.days || []).filter((day) => day.off?.[type]).map((day) => day.date));
    } catch {
        return null;
    }
}

/**
 * Vorschlag für den Termin der Neuproduktion (decide, `dueDate`): heute plus die ursprüngliche Laufzeit
 * (Originaltermin minus Bestelldatum, längste der Positionen), mindestens 3 Produktionstage (`offDays` aus dem Kalender, sonst Mo–Fr). Ohne Termin übernimmt Opus den
 * Originaltermin; liegt der in der Vergangenheit, wäre der Ersatz sofort überfällig, dann ist das Feld Pflicht.
 * `sources` = [{due, ordered}] je Position („JJJJ-MM-TT“). Gibt null, wenn keine Position einen Termin hat.
 */
export function replacementDueSuggestion(sources, today = new Date(), offDays = null) {
    const known = sources.filter((source) => source.due);
    if (!known.length) {
        return null;
    }
    const day = 24 * 60 * 60 * 1000;
    const noon = (iso) => new Date(`${iso}T12:00:00`);
    const runtime = Math.max(0, ...known.map((source) => (source.ordered
        ? Math.round((noon(source.due) - noon(source.ordered)) / day)
        : 0)));
    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 12);
    const byRuntime = new Date(start.getTime());
    byRuntime.setDate(byRuntime.getDate() + runtime);
    const minimum = addWorkingDays(start, 3, offDays);
    const originalDue = known.map((source) => source.due).sort()[0];
    return {
        date: isoDay(byRuntime > minimum ? byRuntime : minimum),
        originalDue,
        runtime,
        past: originalDue < isoDay(start),
    };
}

/**
 * Datum aus dem Datumsfeld als „YYYY-MM-DD“ in deutscher Ortszeit (das Feld liefert je nach Version Mitternacht in UTC
 * oder in Ortszeit; beides ergibt so den gewählten Tag).
 */
export function dateOnly(value) {
    if (!value) {
        return null;
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(String(value))) {
        return String(value);
    }
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return null;
    }
    const pad = (number) => String(number).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
