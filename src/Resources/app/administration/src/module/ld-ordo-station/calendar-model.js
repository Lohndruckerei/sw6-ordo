/**
 * Arbeitstage-Kalender in der Einrichtung (Vertrag 1.29, admin-api.md 5.19): Monatsraster und Einordnung der Tage, ohne Shopware testbar
 * (tests/Kern/calendar-model.test.mjs). Die Regeln selbst rechnet nur der Server; hier wird nur angezeigt, was `calendar/setup` liefert.
 */
export const TYPES = ['work', 'production', 'shipping', 'delivery', 'orders'];
export const KINDS = ['closed', 'no_production', 'no_shipping', 'no_delivery', 'no_orders'];
export const CARRIER_KINDS = ['no_shipping', 'no_delivery'];

/**
 * Art eines Tages für die Anzeige: `holiday` (gesetzlicher Feiertag), `closed` (arbeitsfrei durch Eintrag), `partial` (einzelne Arten frei,
 * z. B. versandfrei), `weekend`, `open`.
 */
export function dayState(day) {
    if (!day) {
        return 'open';
    }
    if (day.holiday) {
        return 'holiday';
    }
    const off = day.off || {};
    const anyOff = TYPES.some((type) => off[type]);
    if ((day.entries || []).some((entry) => (entry.kinds || []).includes('closed'))) {
        return 'closed';
    }
    if ((day.entries || []).length && anyOff) {
        return 'partial';
    }
    if (day.weekend) {
        return 'weekend';
    }
    return anyOff ? 'partial' : 'open';
}

/** Monate eines Jahres als Wochenzeilen (Mo–So) mit KW; Tage aus `days` (Antwort `calendar/setup`), Lücken als null. */
export function buildMonths(year, days) {
    const byDate = new Map((days || []).map((day) => [day.date, day]));
    const pad = (number) => String(number).padStart(2, '0');
    const months = [];
    for (let month = 1; month <= 12; month += 1) {
        const count = new Date(Date.UTC(year, month, 0)).getUTCDate();
        const firstWeekday = ((new Date(Date.UTC(year, month - 1, 1)).getUTCDay() + 6) % 7) + 1; // 1 = Montag
        const weeks = [];
        let week = { number: null, days: Array(firstWeekday - 1).fill(null) };
        for (let dayNumber = 1; dayNumber <= count; dayNumber += 1) {
            const date = `${year}-${pad(month)}-${pad(dayNumber)}`;
            const day = byDate.get(date) || { date, weekday: ((firstWeekday - 1 + dayNumber - 1) % 7) + 1, off: {}, entries: [] };
            week.number = week.number ?? day.week ?? null;
            week.days.push({ ...day, number: dayNumber, state: dayState(day) });
            if (week.days.length === 7) {
                weeks.push(week);
                week = { number: null, days: [] };
            }
        }
        if (week.days.length) {
            weeks.push({ ...week, days: week.days.concat(Array(7 - week.days.length).fill(null)) });
        }
        months.push({ month, weeks });
    }
    return months;
}

/** Freie Tage eines Jahres für die Liste unter dem Kalender: Feiertage und Tage mit Einträgen (ohne reine Wochenenden). */
export function freeDays(days) {
    return (days || []).filter((day) => day.holiday || (day.entries || []).length);
}

/** Leeres Formular für einen Eintrag (optional ab einem Tag). */
export function emptyEntry(date = null) {
    return { id: null, name: '', from: date, to: date, yearly: false, kinds: ['closed'], carrier: null, note: '' };
}

/** Arten umschalten: `closed` steht allein; ohne Versand-/Lieferfrei kein Dienstleister. */
export function toggleKind(entry, kind, checked) {
    let kinds = checked ? [...new Set([...(entry.kinds || []), kind])] : (entry.kinds || []).filter((item) => item !== kind);
    if (checked && kind === 'closed') {
        kinds = ['closed'];
    } else if (checked) {
        kinds = kinds.filter((item) => item !== 'closed');
    }
    const carrier = kinds.some((item) => CARRIER_KINDS.includes(item)) && kinds.every((item) => CARRIER_KINDS.includes(item)) ? entry.carrier : null;
    return { ...entry, kinds, carrier };
}

/** Einträge, die ein Jahr betreffen (jährliche immer), nach Datum. */
export function entriesOfYear(entries, year) {
    return (entries || [])
        .filter((entry) => entry.yearly || (entry.from <= `${year}-12-31` && entry.to >= `${year}-01-01`))
        .sort((a, b) => (a.yearly === b.yearly ? a.from.localeCompare(b.from) : (a.yearly ? 1 : -1)));
}
