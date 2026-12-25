import './acl';
import './mixin/lo-edit';
import './ordo.scss';
// Stationen Stufe 2 (Vertrag 1.22, 5.13.10/5.13.11): Shopware-Bestellansicht als Akte
import './extension/sw-order-detail';
import * as design from '../../ld-admin-design/workspace';
import { mainMenuEntry } from '../../ld-admin-design/mainmenu';
import { registerWorkspace, workspaceRoutes, workspaces } from '../../ld-admin-design/workspace';
import { AREAS } from './constants';
// Welle 1 O3: Chefin startet im Leitstand
import './chef-start';
import { navAreas, navCriteria, navEntries, navNotices, navSummary } from './page/lo-workspace/nav';

// ldd-info-card und ldd-workspace-frame kommen aus ld-admin-design (DESIGN.md 7.9, 7.12)
Shopware.Component.register('lo-position-state', () => import('./component/lo-position-state'));
Shopware.Component.register('lo-deadline-status', () => import('./component/lo-deadline-status'));
Shopware.Component.register('lo-search', () => import('./component/lo-search'));
Shopware.Component.register('lo-search-hits', () => import('./component/lo-search-hits'));
Shopware.Component.register('lo-search-all', () => import('./component/lo-search-all'));
Shopware.Component.register('lo-customer-glance', () => import('./component/lo-customer-glance'));
// 1.41 W4: „Kunde auf einen Blick“ als eingeklappter Einschub der Akte (5.11.5, 5.24.3)
window.ldOrdoFileSlots = window.ldOrdoFileSlots || [];
window.ldOrdoFileSlots.push({
    key: 'customer', component: 'lo-customer-glance', privilege: 'ld_ordo_order:read', order: 100, open: false, label: 'ld-ordo.customerGlance.title',
});
Shopware.Component.register('lo-order-list', () => import('./page/lo-order-list'));
Shopware.Component.register('lo-order-detail', () => import('./page/lo-order-detail'));
Shopware.Component.register('lo-order-file', () => import('./component/lo-order-file'));
Shopware.Component.register('lo-order-file-actions', () => import('./component/lo-order-file-actions'));
Shopware.Component.register('lo-supplier-orders', () => import('./component/lo-supplier-orders'));
Shopware.Component.register('lo-archive-files', () => import('./component/lo-archive-files'));
Shopware.Component.register('lo-payment-gate', () => import('./component/lo-payment-gate'));
Shopware.Component.register('lo-dispatch-notes', () => import('./component/lo-dispatch-notes'));
Shopware.Component.register('lo-assignment-modal', () => import('./component/lo-assignment-modal'));
Shopware.Component.register('lo-transition-modal', () => import('./component/lo-transition-modal'));
Shopware.Component.register('lo-shipping-reset-modal', () => import('./component/lo-shipping-reset-modal'));
Shopware.Component.register('lo-supplier-reference-modal', () => import('./component/lo-supplier-reference-modal'));
Shopware.Component.register('lo-task-list', () => import('./component/lo-task-list'));
// Einstellungsseite des Plugins (config.xml, Karte „Bestellnummern – Stand“), Vertrag 1.9, 5.6
Shopware.Component.register('lo-order-number-year', () => import('./component/lo-order-number-year'));
Shopware.Component.register('lo-workspace', () => import('./page/lo-workspace'));
// Reklamationen (Vertrag 1.10/1.12, 5.7): Liste, Seite, Akte, Modale und Upload
Shopware.Component.register('lo-complaint-list', () => import('./page/lo-complaint-list'));
Shopware.Component.register('lo-complaint-detail', () => import('./page/lo-complaint-detail'));
Shopware.Component.register('lo-complaint-file', () => import('./component/lo-complaint-file'));
Shopware.Component.register('lo-complaint-action-modal', () => import('./component/lo-complaint-action-modal'));
Shopware.Component.register('lo-complaint-create-modal', () => import('./component/lo-complaint-create-modal'));
Shopware.Component.register('lo-complaint-uploader', () => import('./component/lo-complaint-uploader'));
Shopware.Component.register('lo-order-complaints', () => import('./component/lo-order-complaints'));
// Seitenleiste „Auftrag“ für die Akten von Proba, Opus und Vectura (Vertrag 1.20, 5.11; DESIGN.md 7.17): öffentlicher Baustein
Shopware.Component.register('lo-order-panel', () => import('./component/lo-order-panel'));
Shopware.Component.register('lo-order-dispatch', () => import('./component/lo-order-dispatch'));
Shopware.Component.register('lo-order-charges', () => import('./component/lo-order-charges'));
// Abweichung von der Bestellung je Position (Vertrag 1.53, 5.35): Hinweis, Nachberechnen, stillschweigend
Shopware.Component.register('lo-position-deviations', () => import('./component/lo-position-deviations'));
Shopware.Component.register('lo-order-returns', () => import('./component/lo-order-returns'));
// B2 (1.40): Mail-Übersicht in der Akte
Shopware.Component.register('lo-order-mails', () => import('./component/lo-order-mails'));
Shopware.Component.register('lo-partial-delivery-modal', () => import('./component/lo-partial-delivery-modal'));
// Stationen Stufe 2 (Vertrag 1.22, 5.13.10): Auftragsweg mit Knöpfen in der Seitenleiste und der Shopware-Bestellansicht
Shopware.Component.register('lo-order-path', () => import('./component/lo-order-path'));

const COLOR = '#0B6E79';

/**
 * Eigener Hauptmenüpunkt „Ordo“ (Leitstand).
 *
 * Shopware lässt Plugin-Module (type: 'plugin') nicht auf die erste Menüebene; deshalb type 'core'
 * wie bei Mensura. Weitere Arbeitsplätze (Kundenservice, Datenprüfung, Produktion, Versand, Chef) folgen
 * laut docs/KONZEPT.md (Fahrplan Schritt 4: Vollbild-Arbeitsplatz).
 */
Shopware.Module.register('ld-ordo', {
    type: 'core',
    name: 'ld-ordo',
    title: 'ld-ordo.general.mainMenuItem',
    description: 'ld-ordo.general.description',
    color: COLOR,
    icon: 'regular-clipboard',

    routes: {
        list: {
            component: 'lo-order-list',
            path: 'list',
            meta: { privilege: 'ld_ordo.viewer' },
        },
        detail: {
            component: 'lo-order-detail',
            path: 'detail/:id',
            props: { default: (route) => ({ ordoOrderId: route.params.id }) },
            // Befund Buchhaltung 22.12. (7.46, E-1): ohne meta.privilege (sonst „Zugriff verweigert“); die Seite prüft ld_ordo.viewer
            // selbst und zeigt ohne Recht eine Hinweiszeile, Arbeitsplatz-Benutzer bekommen die Akte im Rahmen (workspaceOrder)
            meta: { parentPath: 'ld.ordo.list' },
        },
        complaints: {
            component: 'lo-complaint-list',
            path: 'complaints',
            meta: { parentPath: 'ld.ordo.list', privilege: 'ld_ordo.viewer' },
        },
        complaint: {
            component: 'lo-complaint-detail',
            path: 'complaint/:id',
            props: { default: (route) => ({ complaintId: route.params.id }) },
            meta: { parentPath: 'ld.ordo.complaints', privilege: 'ld_ordo.viewer' },
        },
        // Vollbild-Arbeitsplatz (DESIGN.md 7.12): ld.ordo.workspace (/ordo/:area?) und ld.ordo.workspaceOrder
        // (/ordo/:area/akte/:id), beide als coreRoute ohne Shopware-Menü
        ...workspaceRoutes({
            component: 'lo-workspace',
            path: '/ordo',
            privilege: 'ld_ordo.viewer',
            fileName: 'workspaceOrder',
            fileProp: 'ordoOrderId',
        }),
        // Startseiten der Stationen (Vertrag 1.21, A1 c): ld.ordo.home (/ordo/start/:workspaceId?), ohne Recht (die Arbeitsplätze filtert
        // der Server). Ab 1.32 (5.20) Widget-Startseite lo-widget-home; ohne Admin-Design 4.6 zeigt sie ldd-workspace-home. Nur mit Admin-Design 4.0.
        ...(typeof design.workspaceHomeRoutes === 'function' ? design.workspaceHomeRoutes({ path: '/ordo/start', component: 'lo-widget-home' }) : {}),
        // Chef-Statistik mit Nachkalkulation (Vertrag 1.25, 5.16.5/5.16.6): ld.ordo.statistics, Station `ordo.statistics`
        statistics: {
            component: 'lo-statistics',
            path: '/ordo/statistik',
            coreRoute: true,
            meta: { privilege: 'ld_ordo.chef' },
        },
        // Stationen Stufe 6 (Vertrag 1.26, 5.17): eigene Seiten der Stationen ordo.offers_open, ordo.inquiries, ordo.returns, Textbausteine
        'offers-open': {
            component: 'lo-offers-open',
            path: '/ordo/angebote',
            coreRoute: true,
            meta: { privilege: 'ld_ordo.viewer' },
        },
        returns: {
            component: 'lo-returns',
            path: '/ordo/retouren',
            coreRoute: true,
            meta: { privilege: 'ld_ordo.complaint' },
        },
        // F16 (Vertrag 1.43.5): Station `ordo.complaints`, offene Reklamationen im Rahmen; Ansehen mit ld_ordo.viewer
        'complaints-open': {
            component: 'lo-complaints-open',
            path: '/ordo/reklamationen',
            coreRoute: true,
            meta: { privilege: 'ld_ordo.viewer' },
        },
        inquiries: {
            component: 'lo-inquiries',
            path: '/ordo/anfragen',
            coreRoute: true,
            meta: { privilege: 'ld_ordo.viewer' },
        },
        'text-templates': {
            component: 'lo-text-templates',
            path: '/ordo/textbausteine',
            coreRoute: true,
            // F3: ohne meta.privilege (sonst „Zugriff verweigert“); die Seite prüft ld_ordo.setup_view bzw. ld_ordo.setup selbst
            meta: {},
        },
    },

    // 4.14 (DESIGN.md 7.44): ein Hauptpunkt „Lohndruckerei“; Ordo hängt nur seine Einrichtung ein, „Arbeitsplatz“ kommt aus der Vorlage
    // F3 (abgestimmt mit Ordo Kern): sichtbar mit `ld_ordo.setup_view` (Ansehen); ändern weiter nur mit `ld_ordo.setup`
    navigation: [mainMenuEntry({ path: 'ld.ordo.station.setup', privilege: 'ld_ordo.setup_view', icon: 'regular-clipboard', color: COLOR })],
});

// Gemeinsamer Workspace-Guard und Umschalter (DESIGN.md 7.12): Mitarbeiter mit ausschließlich Arbeitsplatz-Rechten
// (KONZEPT 7) landen auf dem Arbeitsplatz; ld_mensura.* ist Voraussetzung für ld_ordo.purchase.
registerWorkspace({
    route: 'ld.ordo.workspace',
    fileRoute: 'ld.ordo.workspaceOrder',
    privilege: 'ld_ordo.viewer',
    // Nur ansehen (Admin-Design 2.3.0, Vertrag 1.20, 5.11.4): bearbeiten darf, wer Positionen ändern darf; das Recht steckt in
    // ld_ordo.editor (Leitstand, Kundenservice) und den Bereichsrechten artwork, production, shipping. ld_ordo.viewer allein = ansehen.
    editPrivilege: 'ld_ordo_position:update',
    privilegePrefix: 'ld_ordo.',
    allowedForeign: ['ld_mensura.purchase', 'ld_mensura.viewer'],
    // Einsprung aus anderen Arbeitsplätzen (Ü1): Die Liste behält die Abfrage und leitet selbst ins Vollbild weiter;
    // ld.ordo.station.queue = Listen der Ordo-Stationen (Welle 1 O1: fehlte, der Wächter schickte Arbeitsplatz-Rollen auf /ordo/start)
    // ld.ordo.detail (Befund Buchhaltung 22.12.): Akte-Links aus jedem Arbeitsplatz; die Seite leitet in die Akte im Rahmen weiter
    routes: ['ld.ordo.list', 'ld.ordo.detail', 'ld.ordo.station.queue', 'ld.ordo.station.setup', 'ld.ordo.home', 'ld.ordo.statistics', 'ld.ordo.offers-open', 'ld.ordo.inquiries', 'ld.ordo.returns', 'ld.ordo.complaints-open', 'ld.ordo.text-templates'],
    title: 'ld-ordo.workspace.title',
    icon: 'regular-clipboard',
    adminRoute: 'ld.ordo.list',
    order: 10,
    // Linke Leiste (Admin-Design 3.0.0, DESIGN.md 7.18): Einträge = Bereiche (ohne die von Fach-Arbeitsplätzen ersetzten),
    // Zähler je Eintrag und Summe aus EINER Abfrage, Hinweise für Streifen und Glocke
    entries: () => [...navEntries(ownAreas(), AREAS), ...setupEntries()],
    counts: () => loadNav().then((nav) => nav?.summary.entries || null),
    count: () => loadNav().then((nav) => nav?.summary.total || null),
    notices: () => loadNav().then((nav) => nav?.notices || []),
});

/**
 * Einrichtung der Stationen, Arbeitsplätze und Rollen (Vertrag 1.21, 5.12; 1.23, 5.14.3) unter „Einrichtung“ des Ordo-Arbeitsplatzes;
 * Recht `ld_ordo.setup` (Übergang `ld_ordo.admin` entfällt, Welle 1 O10).
 */
function setupEntries() {
    const acl = Shopware.Service('acl');

    // F3: Einträge sichtbar mit Ansehen-Recht (`ld_ordo.setup_view`, Ordo Kern) oder `ld_ordo.setup`
    return acl?.can('ld_ordo.setup_view') || acl?.can('ld_ordo.setup')
        ? [
            // 4.19 (7.48): „Stationen und Rollen“ selbst kommt aus mainMenuEntry; ein Unter-Eintrag auf dieselbe Seite entfällt
            // Stufe 6 (Vertrag 1.26, 5.17.3): Textbausteine für den Knopf „Mail“
            { name: 'text-templates', label: 'ld-ordo-service.templates.title', icon: 'regular-envelope', setup: true, to: { name: 'ld.ordo.text-templates' } },
        ]
        : [];
}

/** Bereiche des Benutzers in der Leiste (eigene Rechte, A1). */
function ownAreas() {
    const acl = Shopware.Service('acl');

    return navAreas(AREAS, (key) => !!acl?.can(key), workspaces());
}

// Leiste, Summe und Hinweise fragen kurz nacheinander: eine Abfrage teilen (gilt 5 s); registry.refresh() verwirft sie sofort
let navCache = null;
workspaces()?.onRefresh?.(() => {
    navCache = null;
});

function loadNav() {
    if (!navCache || Date.now() - navCache.at > 5000) {
        navCache = { at: Date.now(), promise: fetchNav().catch(() => null) };
    }

    return navCache.promise;
}

/**
 * Zähler (alle offenen je Bereich, Warnton bei Überfälligem; A3/L1) und Hinweise: eine Suche über
 * ld_ordo_position mit limit 1 und Filter-Aggregationen, dazu bei Leitstand/Kundenservice eine Zählung neuer Reklamationen.
 */
async function fetchNav() {
    const acl = Shopware.Service('acl');
    if (!acl?.can('ld_ordo_position:read')) {
        return null;
    }
    const names = ownAreas();
    // A3/L1: auch ersetzte Bereiche zählen (z. B. Versandvorbereitung), sie stehen als Station „Liste“ in Arbeitsplätzen
    const counted = [...new Set([...names, ...Object.keys(AREAS).filter((name) => acl.can(AREAS[name].privilege))])];
    if (!counted.length) {
        return null;
    }
    const { Criteria } = Shopware.Data;
    const factory = Shopware.Service('repositoryFactory');
    const criteria = navCriteria(Criteria, counted, AREAS, new Date());
    criteria.setTotalCountMode(0);
    const officeArea = names.includes('chef') || names.includes('service');
    const [result, newComplaints] = await Promise.all([
        factory.create('ld_ordo_position').search(criteria, Shopware.Context.api),
        officeArea && acl.can('ld_ordo_complaint:read') ? countNewComplaints(factory) : 0,
    ]);
    const summary = navSummary(result.aggregations, counted);
    const registry = workspaces();
    const tc = (key) => (Shopware.Snippet?.tc ? Shopware.Snippet.tc(key) : key);

    return {
        summary,
        notices: navNotices(summary, {
            names,
            newComplaints,
            tc,
            to: (area) => ({ name: 'ld.ordo.workspace', params: area ? { area } : {} }),
            // Die Reklamationsliste liegt in der Administration; reine Arbeitsplatz-Benutzer kommen dort nicht hin
            complaintsTo: registry?.isWorkspaceOnly?.() ? null : { name: 'ld.ordo.complaints' },
        }),
    };
}

/** Neue, noch nicht angesehene Reklamationen (Status „eingereicht“); nur die Zahl. */
async function countNewComplaints(factory) {
    const { Criteria } = Shopware.Data;
    const criteria = new Criteria(1, 1);
    criteria.addFilter(Criteria.equals('state', 'submitted'));
    criteria.setTotalCountMode(1);
    const result = await factory.create('ld_ordo_complaint').search(criteria, Shopware.Context.api);

    return result.total || 0;
}
