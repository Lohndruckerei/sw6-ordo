import { workspaces } from '../../ld-admin-design/workspace';

/**
 * Welle 1 O3 (Vertrag 1.27, 5.18): Die Chefin (`ld_ordo.chef`, kein Shop-Admin) startet nach der Anmeldung im Leitstand im
 * Arbeitsplatz-Rahmen (`ld.ordo.home`) statt im Shopware-Dashboard. `fullBackend` bleibt true (KONZEPT-STATIONEN §11.4): Über
 * „Zur Administration“ im Benutzermenü des Rahmens kommt sie jederzeit in die volle Shopware-Ansicht; das Dashboard danach bleibt
 * erreichbar (nur einmal je Anmeldung umgeleitet). Ohne eingerichtete Arbeitsplätze passiert nichts.
 */
const HOME = 'ld.ordo.home';
const DASHBOARD = 'sw.dashboard.index';

function routerInstance() {
    const root = Shopware.Application.getApplicationRoot?.();

    return root ? (root.config?.globalProperties?.$router || null) : null;
}

function flagKey() {
    const user = Shopware.Store.get('session')?.currentUser;
    const token = Shopware.Service('loginService')?.getToken?.() || '';

    return user?.id ? `ldOrdoChefStart:${user.id}:${token.slice(-12)}` : null;
}

function readFlag(key) {
    try {
        return window.sessionStorage.getItem(key) === '1';
    } catch {
        return false;
    }
}

function writeFlag(key) {
    try {
        window.sessionStorage.setItem(key, '1');
    } catch {
        // ohne Speicher: höchstens erneut umleiten
    }
}

let busy = false;

function check(router) {
    if (busy || router.currentRoute?.value?.name !== DASHBOARD) {
        return;
    }
    const acl = Shopware.Service('acl');
    const key = flagKey();
    if (!key || !acl || acl.isAdmin?.() || !acl.can('ld_ordo.chef') || readFlag(key) || !router.hasRoute?.(HOME)) {
        return;
    }
    const registry = workspaces();
    if (!registry?.loadStations) {
        return;
    }
    busy = true;
    registry.loadStations()
        .then((data) => {
            writeFlag(key);
            if (data?.configured && (data.workspaces || []).length && router.currentRoute?.value?.name === DASHBOARD) {
                router.replace({ name: HOME });
            }
        })
        .catch(() => {})
        .finally(() => {
            busy = false;
        });
}

function install(attempt = 0) {
    const router = routerInstance();
    if (!router) {
        if (attempt < 400) {
            window.setTimeout(() => install(attempt + 1), 50);
        }
        return;
    }
    // Shopware leitet nach der Anmeldung aufs Dashboard, bevor Benutzer und Rechte geladen sind: nach Seitenwechseln und Änderungen der
    // Sitzung erneut prüfen
    router.afterEach(() => window.setTimeout(() => check(router), 0));
    Shopware.Store.get('session').$subscribe(() => check(router));
    check(router);
}

install();
