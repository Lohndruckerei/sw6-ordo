/**
 * Wohin führt `ld.ordo.detail` (Auftragsakte mit Shopware-Menü)? Befund Buchhaltung 22.12.: Arbeitsplatz-Benutzer (z. B. nur
 * Pecunia-Arbeitsplatz) wurden still auf ihre Startseite umgeleitet, weil die Route nicht zum Rahmen gehörte (DESIGN.md 7.46, E-1).
 *
 * - ohne Ordo-Leserecht (`ld_ordo.viewer`): Hinweiszeile statt Akte (`note`), nie die Shopware-Fehlerseite
 * - Arbeitsplatz-Benutzer oder Akten-Fenster: dieselbe Akte im Rahmen (`ld.ordo.workspaceOrder`), Abfrage bleibt erhalten
 * - sonst (Admin, Chef, volle Administration): die Seite mit Shopware-Menü (`page`)
 *
 * @param {{ canRead: boolean, workspaceOnly: boolean, fileWindow?: boolean, area?: string|null, id: string, query?: object }} input
 * @returns {{ kind: 'note' } | { kind: 'frame', to: object } | { kind: 'page' }}
 */
export function detailTarget({ canRead, workspaceOnly, fileWindow = false, area = null, id, query = {} }) {
    if (!canRead) {
        return { kind: 'note' };
    }
    if (workspaceOnly || fileWindow) {
        return { kind: 'frame', to: { name: 'ld.ordo.workspaceOrder', params: { area: area || 'service', id }, query: { ...query } } };
    }

    return { kind: 'page' };
}
