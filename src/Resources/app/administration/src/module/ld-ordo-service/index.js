/**
 * Stationen Stufe 6 „Kundenservice“ (Vertrag 1.26, admin-api.md 5.17): Angebote nachfassen, Textbausteine, Nachberechnung,
 * Retouren, Kundenanfragen. Routen hängen am Modul ld-ordo (ld.ordo.offers-open, ld.ordo.text-templates, …).
 */
Shopware.Component.register('lo-offers-open', () => import('./page/lo-offers-open'));
Shopware.Component.register('lo-text-templates', () => import('./page/lo-text-templates'));
Shopware.Component.register('lo-inquiries', () => import('./page/lo-inquiries'));
Shopware.Component.register('lo-returns', () => import('./page/lo-returns'));
// F16 (1.43.5): Station „Reklamationen“
Shopware.Component.register('lo-complaints-open', () => import('./page/lo-complaints-open'));
Shopware.Component.register('lo-return-detail', () => import('./component/lo-return-detail'));
Shopware.Component.register('lo-return-create', () => import('./component/lo-return-create'));
