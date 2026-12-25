/**
 * Rechte von Ordo. Rollen (Chef, Kundenservice, Datenprüfung, Produktion, Versand) werden in
 * Einstellungen → Benutzer & Rechte → Rollen aus diesen Rechten zusammengestellt (docs/KONZEPT.md, Abschnitt 7).
 * Weitere Rechte (je Arbeitsplatz, EK/Marge) kommen mit den jeweiligen Schritten.
 */
Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: null,
    key: 'ld_ordo',
    roles: {
        viewer: {
            privileges: [
                'ld_ordo_order:read',
                'ld_ordo_position:read',
                'ld_ordo_event:read',
                // Aufgabenliste (Vertrag 5.1): Aufgaben aller Bereiche lesen; schreiben nur der Kern
                'ld_ordo_task:read',
                // Statuskatalog und Stand je Position (Vertrag 5.2): lesen
                'ld_ordo_stage:read',
                'ld_ordo_stage_translation:read',
                'ld_ordo_stage_trigger:read',
                'order:read',
                'order_customer:read',
                'order_line_item:read',
                'currency:read',
                'state_machine:read',
                'state_machine_state:read',
                'state_machine_transition:read',
                // Zahlungsaufforderung in der Akte (Vertrag 1.8, 5.5): Belegtyp prüfen, Beleg öffnen/herunterladen
                'document:read',
                'document_type:read',
                // Reklamationen (Vertrag 1.10, 5.7.12): lesen; schreiben nur über die Routen
                'ld_ordo_complaint:read',
                'ld_ordo_complaint_position:read',
                'ld_ordo_complaint_comment:read',
                'ld_ordo_complaint_media:read',
                'ld_ordo_complaint_history:read',
                // Verschieben (Vertrag 1.52, 5.34.3/5.34.4): lesen; schreiben nur der Kern
                'ld_ordo_move:read',
                'ld_ordo_move_reason:read',
                // Abweichung von der Bestellung (Vertrag 1.53, 5.35.2): lesen; schreiben nur der Kern
                'ld_ordo_deviation:read',
            ],
            dependencies: [],
        },
        editor: {
            privileges: [
                'ld_ordo_order:create',
                'ld_ordo_order:update',
                'ld_ordo_position:create',
                'ld_ordo_position:update',
                'ld_ordo_event:create',
                'state_machine_history:create',
                // Lieferantenauswahl in der Akte (LieferLotse, falls installiert)
                'ld_supplier:read',
            ],
            dependencies: ['ld_ordo.viewer'],
        },
    },
});

/**
 * Arbeitsbereiche und Sonderrechte (Fahrplan Schritt 4). Muss mit Service/OrdoAcl.php übereinstimmen.
 * Chef und Kundenservice handeln in jedem Status (über ld_ordo.editor), Datenprüfung, Produktion und Versand
 * nur in ihrer Warteschlange – serverseitig geprüft. ld_ordo.purchase zeigt EK/Marge nur zusammen mit ld_mensura.purchase.
 */
const WORK = ['ld_ordo_position:update', 'ld_ordo_event:create', 'state_machine_history:create'];

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'additional_permissions',
    parent: null,
    key: 'ld_ordo',
    roles: {
        chef: { privileges: [], dependencies: ['ld_ordo.viewer', 'ld_ordo.editor'] },
        service: { privileges: [], dependencies: ['ld_ordo.viewer', 'ld_ordo.editor'] },
        artwork: { privileges: WORK, dependencies: ['ld_ordo.viewer'] },
        production: { privileges: WORK, dependencies: ['ld_ordo.viewer'] },
        shipping: { privileges: WORK, dependencies: ['ld_ordo.viewer'] },
        purchase: { privileges: [], dependencies: ['ld_ordo.viewer', 'ld_mensura.purchase'] },
        // Einstellungen, ab 5.2 auch den Statuskatalog pflegen
        admin: {
            privileges: [
                'ld_ordo_stage:create', 'ld_ordo_stage:update', 'ld_ordo_stage:delete',
                'ld_ordo_stage_translation:create', 'ld_ordo_stage_translation:update', 'ld_ordo_stage_translation:delete',
                'ld_ordo_stage_trigger:create', 'ld_ordo_stage_trigger:update', 'ld_ordo_stage_trigger:delete',
                // Stationen und Arbeitsplätze einrichten (Vertrag 1.21 Entwurf, 5.12; ab Stufe 3 eigenes Recht ld_ordo.setup).
                // Schreiben nur über die Routen, die DAL liest nur.
                'ld_ordo_station:read', 'ld_ordo_workspace:read', 'ld_ordo_workspace_station:read', 'ld_ordo_workspace_role:read',
                'acl_role:read',
            ],
            dependencies: ['ld_ordo.viewer'],
        },
        // Einrichten (Vertrag 1.23, 5.14.3): Stationen, Arbeitsplätze, Rollen und ihre Rechte. Bündelt die Einrichte-Rechte der
        // Plugins (fehlt ein Plugin, entfällt sein Teil). Nie automatisch aus Arbeitsplätzen. Muss mit OrdoAcl::PRIVILEGES übereinstimmen.
        // Einrichtung ansehen (F3, Vertrag 1.46, 5.29, Admin-Design 7.46): nur lesen; jede Rolle mit Arbeitsplatz bekommt es automatisch.
        setup_view: {
            privileges: [
                'ld_ordo_station:read', 'ld_ordo_workspace:read', 'ld_ordo_workspace_station:read', 'ld_ordo_workspace_role:read',
                'ld_ordo_role:read', 'acl_role:read', 'acl_user_role:read', 'ld_ordo_move_rule:read',
            ],
            dependencies: ['ld_ordo.viewer'],
        },
        // G-F4 (Benutzer 22.12.): Einrichten bringt nur Ordos Alltag (Stationen, Arbeitsplätze, Rollen, Kalender, Textbausteine) und den
        // Statuskatalog (`ld_ordo.admin`). Die Einrichte-Rechte der anderen Plugins (Preise, Schnittstellen) hängen NICHT mehr daran.
        setup: {
            privileges: [
                'ld_ordo_station:read', 'ld_ordo_workspace:read', 'ld_ordo_workspace_station:read', 'ld_ordo_workspace_role:read',
                'ld_ordo_role:read', 'acl_role:read', 'acl_user_role:read', 'ld_ordo_move_rule:read',
            ],
            dependencies: ['ld_ordo.viewer', 'ld_ordo.setup_view', 'ld_ordo.admin'],
        },
        // Ordo Archiv (KONZEPT 8a): Druckdaten lesen und herunterladen, unabhängig vom Auftragsstand
        archive: { privileges: ['ld_ordo_archive_file:read'], dependencies: ['ld_ordo.viewer'] },
        // Stand je Position von Hand setzen, mit Grund (KONZEPT E25, Route POST /position/{id}/stage)
        stage: { privileges: [], dependencies: ['ld_ordo.viewer'] },
        // Zahlungstor E30: Zahlung freigeben, Freigabe zurücknehmen, als bezahlt markieren (Grund Pflicht, admin-api.md 5.3)
        payment_release: { privileges: [], dependencies: ['ld_ordo.viewer'] },
        // Reklamationen (Vertrag 1.10, 5.7.12): bearbeiten bzw. entscheiden (ohne Betragsgrenze)
        complaint: { privileges: [], dependencies: ['ld_ordo.viewer'] },
        complaint_decide: { privileges: [], dependencies: ['ld_ordo.viewer', 'ld_ordo.complaint'] },
        // Stufe 6 (5.17.4): Datenservice nachberechnen, nie automatisch
        charge: { privileges: [], dependencies: ['ld_ordo.viewer'] },
        // Verschieben (Vertrag 1.52, 5.34.9): ohne ld_ordo_position:update; der Server prüft zusätzlich die Quelle
        move: {
            privileges: ['ld_ordo_position:read', 'ld_ordo_move:read', 'ld_ordo_move:create', 'ld_ordo_move_reason:read', 'ld_ordo_event:create', 'ld_ordo_task:create'],
            dependencies: ['ld_ordo.viewer'],
        },
    },
});
