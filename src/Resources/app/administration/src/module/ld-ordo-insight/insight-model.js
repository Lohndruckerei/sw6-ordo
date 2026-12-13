/**
 * Reine Hilfen der Stufe-5-Oberfläche (Vertrag 1.25, 5.16): Beträge, Dauer, Anteile, Datumswerte, EK-Recht. Ohne Shopware testbar.
 */

/** EK-Recht wie der Server (`OrdoAcl::canSeePurchase`): Admin oder `ld_ordo.purchase` + `ld_mensura.purchase`. */
export function canSeePurchase(acl) {
    if (!acl) {
        return false;
    }
    if (typeof acl.isAdmin === 'function' && acl.isAdmin()) {
        return true;
    }

    return !!(acl.can('ld_ordo.purchase') && acl.can('ld_mensura.purchase'));
}

/** „1.234,50 €“; null → „–“. */
export function money(value, currency = 'EUR', locale = undefined) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '–';
    }

    return Number(value).toLocaleString(locale, { style: 'currency', currency: currency || 'EUR' });
}

/** Sekunden lesbar: „45 Min.“, „5,5 Std.“, „3,2 Tage“; null → „–“. */
export function duration(seconds, de = true) {
    if (seconds === null || seconds === undefined) {
        return '–';
    }
    const value = Number(seconds);
    const fmt = (number) => number.toLocaleString(de ? 'de-DE' : 'en-GB', { maximumFractionDigits: 1 });
    if (value < 3600) {
        return `${Math.max(0, Math.round(value / 60))} ${de ? 'Min.' : 'min'}`;
    }
    if (value < 2 * 86400) {
        return `${fmt(value / 3600)} ${de ? 'Std.' : 'h'}`;
    }

    return `${fmt(value / 86400)} ${de ? 'Tage' : 'days'}`;
}

/** Anteil 0–1 als „82 %“; null → „–“. */
export function percent(share) {
    return share === null || share === undefined ? '–' : `${Math.round(Number(share) * 100)} %`;
}

/** Größter Wert einer Liste (mindestens 0). */
export function maxOf(values) {
    return values.reduce((max, value) => Math.max(max, Number(value) || 0), 0);
}

/** JJJJ-MM-TT aus Date oder ISO-Text (Ortszeit des Browsers); leer → null. */
export function isoDay(value) {
    if (!value) {
        return null;
    }
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return value;
    }
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) {
        return null;
    }
    const pad = (number) => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
