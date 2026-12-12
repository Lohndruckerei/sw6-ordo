import './acl';
import './mixin/lo-edit';
import './ordo.scss';
import { registerWorkspace, workspaceRoutes, workspaces } from '../../ld-admin-design/workspace';
import { AREAS } from './constants';
import { visibleAreas } from './page/lo-workspace/areas';
import { dueFilter, dueLimit, isoToday } from './page/lo-workspace/queue';

// ldd-info-card und ldd-workspace-frame kommen aus ld-admin-design (DESIGN.md 7.9, 7.12)
Shopware.Component.register('lo-position-state', () => import('./component/lo-position-state'));
Shopware.Component.register('lo-order-list', () => import('./page/lo-order-list'));
Shopware.Component.register('lo-order-detail', () => import('./page/lo-order-detail'));
Shopware.Component.register('lo-order-file', () => import('./component/lo-order-file'));
Shopware.Component.register('lo-supplier-orders', () => import('./component/lo-supplier-orders'));
Shopware.Component.register('lo-archive-files', () => import('./component/lo-archive-files'));
Shopware.Component.register('lo-payment-gate', () => import('./component/lo-payment-gate'));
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
            meta: { parentPath: 'ld.ordo.list', privilege: 'ld_ordo.viewer' },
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
    },

    navigation: [
        {
            id: 'ld-ordo',
            label: 'ld-ordo.general.mainMenuItem',
            color: COLOR,
            icon: 'regular-clipboard',
            path: 'ld.ordo.list',
            privilege: 'ld_ordo.viewer',
            position: 15,
        },
    ],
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
    // Einsprung aus anderen Arbeitsplätzen (Ü1): Die Liste behält die Abfrage und leitet selbst ins Vollbild weiter
    routes: ['ld.ordo.list'],
    title: 'ld-ordo.workspace.title',
    icon: 'regular-clipboard',
    adminRoute: 'ld.ordo.list',
    order: 10,
    count: countWorkspace,
});

/**
 * Zähler in der linken Leiste „Arbeitsplätze“ (Admin-Design 2.2.0, DESIGN.md 7.12): Positionen der sichtbaren Bereiche
 * des Benutzers, die heute fällig sind (wie der Standardfilter der Warteschlange, B4), `warn` bei Überfälligem.
 * Zwei leichte Abfragen, nur Gesamtzahlen (limit 1); läuft beim Öffnen und alle 60 s.
 */
async function countWorkspace() {
    const acl = Shopware.Service('acl');
    if (!acl?.can('ld_ordo_position:read')) {
        return null;
    }
    const own = Object.keys(AREAS).filter((name) => acl.can(AREAS[name].privilege));
    const areas = visibleAreas(own, workspaces());
    const names = areas.length ? areas : ['service'];
    const states = [...new Set(names.flatMap((name) => AREAS[name].states))];
    const { Criteria } = Shopware.Data;
    const repository = Shopware.Service('repositoryFactory').create('ld_ordo_position');
    const today = new Date();
    const build = (filter) => {
        const criteria = new Criteria(1, 1);
        criteria.addFilter(Criteria.equalsAny('stateMachineState.technicalName', states));
        criteria.addFilter(filter);
        criteria.setTotalCountMode(1);
        return criteria;
    };
    const [due, overdue] = await Promise.all([
        repository.search(build(dueFilter(Criteria, dueLimit(today))), Shopware.Context.api),
        repository.search(build(dueFilter(Criteria, isoToday(today), { undated: false })), Shopware.Context.api),
    ]);
    return { count: due.total, warn: overdue.total > 0 };
}
