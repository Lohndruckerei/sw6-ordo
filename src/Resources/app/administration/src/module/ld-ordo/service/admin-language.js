/**
 * Welle 1 O8: Stände und Kundentexte in der Sprache des angemeldeten Mitarbeiters statt der Systemsprache (auf LD-DEV Englisch).
 * `languageContext()` liefert Shopware.Context.api mit der Sprach-ID zur Admin-Sprache (z. B. de-DE); ohne Treffer bleibt der Kontext.
 */
let cache = null;

export function languageContext() {
    const locale = Shopware.Store.get('session')?.currentLocale || null;
    const api = Shopware.Context.api;
    if (!locale) {
        return Promise.resolve(api);
    }
    if (!cache || cache.locale !== locale) {
        const criteria = new Shopware.Data.Criteria(1, 1);
        criteria.addFilter(Shopware.Data.Criteria.equals('locale.code', locale));
        cache = {
            locale,
            promise: Shopware.Service('repositoryFactory').create('language').searchIds(criteria)
                .then((result) => result?.data?.[0] || null)
                .catch(() => null),
        };
    }

    return cache.promise.then((languageId) => (languageId && languageId !== api.languageId ? { ...api, languageId } : api));
}
