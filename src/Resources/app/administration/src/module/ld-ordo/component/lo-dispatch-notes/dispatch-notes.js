/** Absender als Zeilen (Firma, Name, Straße, PLZ Ort, Land), leere weggelassen (G-26). */
export function senderLines(sender) {
    if (!sender) {
        return [];
    }
    const place = [sender.zipcode, sender.city].filter(Boolean).join(' ');

    return [sender.company, sender.name, sender.street, place, sender.countryIso && sender.countryIso !== 'DE' ? sender.countryIso : null].filter(Boolean);
}
