/**
 * Scanner im Vollbild-Arbeitsplatz (Ü3): Ein Barcode- oder QR-Leser tippt wie eine Tastatur sehr schnell und sendet
 * am Ende Enter. Steht der Cursor in der Suchleiste, reicht das Formular. Steht er nirgends (Klick in die Liste, Akte
 * offen), erkennt `createScanReader` die schnelle Folge und gibt sie als Suchbegriff weiter – ohne vorher in das Feld
 * zu klicken. Tippen von Hand (langsamer) und Eingaben in andere Felder bleiben unberührt.
 * Reine Funktionen ohne Shopware, geprüft mit tests/Arbeitsplatz/scan.test.mjs.
 */

/** Höchster Abstand zwischen zwei Zeichen eines Scans (ms); Menschen tippen deutlich langsamer. */
export const SCAN_GAP_MS = 60;

/** Mindestlänge eines Scans; kürzere Folgen (z. B. Tastenkürzel) gelten als Tippen. */
export const SCAN_MIN_LENGTH = 4;

/**
 * Suchbegriff aus Scan oder Eingabe säubern: Steuerzeichen und Ränder weg, mehrfache Leerzeichen zu einem.
 * „ß“ wird zu „-“: Ein Leser mit US-Tastenbelegung an einem deutschen PC tippt den Bindestrich als „ß“
 * („269453ß1“ → „269453-1“). In Bestell- und Lieferantennummern kommt „ß“ nicht vor.
 */
export function normalizeTerm(value) {
    return String(value ?? '')
        // eslint-disable-next-line no-control-regex
        .replace(/[\u0000-\u001f\u007f]+/g, ' ')
        .replace(/ß/g, '-')
        .replace(/\s+/g, ' ')
        .trim();
}

/** 32 Hex-Zeichen: eine ID (z. B. QR-Code vom Opus-Laufzettel = Job-ID), keine Bestellnummer. */
export function isId(term) {
    return /^[0-9a-f]{32}$/i.test(String(term ?? '').trim());
}

/** Ziel ist ein Eingabefeld (Text, Auswahl, editierbarer Bereich): dort tippt der Mensch, der Leser bleibt außen vor. */
export function isEditable(target) {
    if (!target || typeof target !== 'object') {
        return false;
    }
    if (target.isContentEditable) {
        return true;
    }
    const tag = String(target.tagName || '').toLowerCase();
    if (tag === 'textarea' || tag === 'select') {
        return true;
    }
    if (tag !== 'input') {
        return false;
    }
    const type = String(target.type || 'text').toLowerCase();
    return !['button', 'checkbox', 'radio', 'submit', 'reset', 'file', 'image', 'range', 'color'].includes(type);
}

/**
 * Leser für keydown-Ereignisse. `onScan(term)` kommt, wenn mindestens `minLength` Zeichen mit höchstens `gap` ms
 * Abstand und danach Enter eintreffen. Gibt `handle(event)` zurück; `true` heißt: Enter gehörte zum Scan
 * (der Aufrufer verhindert dann die Standardaktion, z. B. einen Klick auf den fokussierten Knopf).
 * `now` ist für Tests austauschbar.
 */
export function createScanReader({ onScan, gap = SCAN_GAP_MS, minLength = SCAN_MIN_LENGTH, now = () => Date.now() } = {}) {
    let buffer = '';
    let last = 0;

    const reset = () => {
        buffer = '';
        last = 0;
    };

    return {
        reset,
        handle(event) {
            if (!event || event.ctrlKey || event.altKey || event.metaKey || isEditable(event.target)) {
                reset();
                return false;
            }
            const time = now();
            const key = event.key;
            if (key === 'Enter') {
                const fast = buffer.length >= minLength && time - last <= gap * 3;
                const term = normalizeTerm(buffer);
                reset();
                if (fast && term.length >= minLength) {
                    onScan?.(term);
                    return true;
                }
                return false;
            }
            if (typeof key !== 'string' || key.length !== 1) {
                // Umschalt, Tab usw. gehören nicht zum Text; Umschalt kommt bei Großbuchstaben mitten im Scan
                if (key !== 'Shift') {
                    reset();
                }
                return false;
            }
            buffer = buffer && time - last <= gap ? buffer + key : key;
            last = time;
            return false;
        },
    };
}
