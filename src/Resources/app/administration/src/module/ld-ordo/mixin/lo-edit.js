/**
 * „Nur ansehen“ im Ordo-Arbeitsplatz (Admin-Design 2.3.0, DESIGN.md 7.12; Vertrag 1.20, 5.11.4): `loCanEdit` ist false,
 * wenn der Rahmen `ldd-workspace-frame` meldet, dass der Benutzer nur ansehen darf (ohne `editPrivilege`). Dann blenden
 * die Komponenten alle Aktionen aus (Knöpfe, Dialoge, Menüs); Lesen, Suchen und die Akte bleiben. Außerhalb des Rahmens
 * (Admin-Seiten) immer true, dort regeln die Rechte allein. Der Server prüft unabhängig davon weiter.
 */
Shopware.Mixin.register('lo-edit', {
    inject: { lddWorkspace: { from: 'lddWorkspace', default: null } },

    computed: {
        loCanEdit() {
            return !this.lddWorkspace || this.lddWorkspace.canEdit !== false;
        },
    },
});
