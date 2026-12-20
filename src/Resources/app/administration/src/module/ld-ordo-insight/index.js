import * as design from '../../ld-admin-design/workspace';

/**
 * Stationen Stufe 5 „Startseiten, Statistik, Akte im Rahmen“ (Vertrag 1.25, admin-api.md 5.16).
 * - `lo-contact-buttons`: Knöpfe „Mail“ (Outlook, mailto:) und „Anrufen“ (Starface, tel:), global registriert (auch für andere Plugins).
 * - `lo-statistics`: Chef-Statistik mit Nachkalkulation, Route `ld.ordo.statistics` (im Modul ld-ordo).
 * - `lo-widget-home` (ab 1.32): Startseite aus Widgets auf `ld.ordo.home` (`/ordo/start/:workspaceId?`).
 * - Akte im Arbeitsplatz-Rahmen (§11.4): Ordo meldet die Shopware-Bestellansicht beim Rahmen an; Ausblenden, Pfad und „In neuem Fenster
 *   öffnen“ liefert Admin-Design (ab 4.2). Mit älterer Vorlage fehlt die Funktion und die Akte öffnet wie bisher.
 */
Shopware.Component.register('lo-contact-buttons', () => import('./component/lo-contact-buttons'));
Shopware.Component.register('lo-my-tasks', () => import('./component/lo-my-tasks'));
Shopware.Component.register('lo-statistics', () => import('./page/lo-statistics'));
// Startseite aus Widgets (Vertrag 1.32, 5.20, §11.11): Seite der Route ld.ordo.home; ohne Admin-Design 4.6 die bisherige Startseite
Shopware.Component.register('lo-widget-home', () => import('./page/lo-widget-home'));

/** Reiter der Bestellansicht, die ein Arbeitsplatz-Benutzer sieht: Positionen/Übersicht, Details (Adressen), Belege. */
export const FILE_TABS = ['sw.order.detail.general', 'sw.order.detail.details', 'sw.order.detail.documents'];

/** „Bestellung 10023“ für den Pfad des Rahmens; lädt nur die Bestellnummer. */
function fileTitle(route) {
    const fallback = Shopware.Snippet.tc('ld-ordo-insight.file.titleShort');
    const id = route?.params?.id;
    if (!id) {
        return fallback;
    }
    const repository = Shopware.Service('repositoryFactory').create('order');

    return repository.get(id, Shopware.Context.api, new Shopware.Data.Criteria(1, 1))
        .then((order) => (order?.orderNumber
            ? Shopware.Snippet.tc('ld-ordo-insight.file.title', 0, { number: order.orderNumber })
            : fallback))
        .catch(() => fallback);
}

if (typeof design.registerFramedRoute === 'function') {
    design.registerFramedRoute({
        route: 'sw.order.detail',
        workspace: 'ld.ordo.workspace',
        keepTabs: FILE_TABS,
        // Bestellansicht lesen und bearbeiten (Kern-Rechte), dazu wie im Arbeitsplatz Mensura-Einsicht
        allowedForeign: ['order.viewer', 'order.editor', 'document.viewer', 'ld_mensura.purchase', 'ld_mensura.viewer'],
        newWindow: true,
        icon: 'regular-shopping-bag',
        label: 'ld-ordo-insight.file.titleShort',
        title: fileTitle,
    });
}
