# Vertrag Kern ↔ Arbeitsplatz (Ordo, Admin-API)

Hier beschreibt der **Kern**, was der **Arbeitsplatz** (Vollbild-Oberfläche unter `/ordo/:area`) nutzen darf:
Admin-Routen, Entities über die DAL, Kern-Komponenten und Konstanten. Änderungen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann umsetzen. Nur erweitern, nie brechen (DESIGN der Familie: ../INTEGRATION.md).

Stand: 2026-12-01 · **0.1**: beschreibt den Ist-Stand nach Fahrplan-Schritt 6a (main 4a034a3).

## 1. Grundsätze
- Jede Status- und Datenänderung an Aufträgen läuft über die Admin-Routen unten (Protokoll mit Benutzer und Grund),
  **nie** per DAL-`save` aus dem Arbeitsplatz. Lesen über die DAL ist erlaubt.
- Rechte prüft der Server (`_acl` der Route bzw. Entity-Rechte). Der Arbeitsplatz blendet nur aus.
- EK/Marge nie im Arbeitsplatz, außer über einen eigens dafür vorgesehenen Kern-Weg mit `ld_ordo.purchase`.
- Fehlerantwort aller Routen: HTTP 400 `{"errors":[{"code":"LD_ORDO__INVALID","detail":"<Text für den Benutzer>"}]}`,
  unbekannte ID → 404.

## 2. Admin-Routen (Präfix `/api/_action/ld-ordo`)

| Methode, Pfad | Recht | Anfrage | Antwort | genutzt von |
|---|---|---|---|---|
| `GET /position/{positionId}/transitions` | `ld_ordo_position:read` | – | `{transitions: [{action, to}]}` erlaubte Wechsel im aktuellen Status (`to` = technischer Zielstatus) | Arbeitsplatz, Akte |
| `POST /position/{positionId}/transition/{action}` | `ld_ordo_position:update` | `{reason?}` (Pflicht bei `hold` und `move_*`) | `{stateId}` | `lo-transition-modal` |
| `POST /position/{positionId}/assign` | `ld_ordo.editor` | `{target, supplierId?, reason}` (`reason` Pflicht ab Z3) | 204; 400 mit Text bei gesperrter Position (`locked`, Umleiten nur mit Storno) oder fehlendem Grund | `lo-assignment-modal` (Akte) |
| `GET /order/{ordoOrderId}/supplier-candidates` | `ld_ordo_position:read` | – | `cancelAvailable` (Storno-Dienst im LieferLotse vorhanden, ab Z4); je Position-ID: `cancelable`, `supplierOrderId`, `supplierOrderNumber`, `supplierOrderSupplier` (ab Z4), `target`, `source`, `supplierId`, `supplierName`, `internal`, `redirected`, `locked`, `changeable` (= nicht `locked`), `standardSupplierId`/`-Name` (E20), `suggested` (Mensura), `materialId`, `candidateSource` (`material`/`resolver`/`none`), `purchaseTotal` (nur mit EK-Recht), `candidates[]` `{supplierId, name, number, active, internal, standard, mensura, materialDefault, priority}` – Standard zuerst, dann Lieferanten des Materials bzw. SupplierResolver, INTERN zuletzt (ab Z3) | Akte |
| `POST /position/{positionId}/cancel-redirect/preview` | `ld_ordo.editor` | `{reason?}` | `{available, supplierOrderId, number, supplierId, supplierName, positions, remaining, complete, manual, manualMessage, mail}`; `mail` = LieferLotse `previewCancel` (nur mit Grund und Dienst); `manual` = von Hand stornieren (Portal bzw. `available: false`), dann kein Senden | `lo-assignment-modal` (Z4) |
| `POST /position/{positionId}/cancel-redirect/send` | `ld_ordo.editor` | `{target, supplierId?, reason}` (`reason` Pflicht) | `{success, message, number, complete}`; 400 mit Text, wenn nicht storno-fähig, Storno nicht verfügbar, gleicher Lieferant, von Hand zu stornieren (Portal) oder kein Grund | `lo-assignment-modal` (Z4) |
| `GET /order/{ordoOrderId}/supplier-orders` | `ld_ordo_order:read` | – | Gruppen je Lieferant, `internal` (offene interne Positionen, gehen an Opus, nie in eine Lieferantenbestellung; ab Z2), gespeicherte Bestellungen | Akte |
| `POST /order/{ordoOrderId}/supplier/{supplierId}/{preview\|send}` | `ld_ordo.editor` | `{positionIds?}` | Vorschau bzw. Ergebnis | Akte |
| `POST /order/{orderId}/ensure` | `ld_ordo_order:create` | – | `{id}` Akte anlegen, falls sie fehlt | Admin |
| `POST /order/{ordoOrderId}/note` | `ld_ordo_event:create` | `{text}` | 204 | Akte |

## 3. Entities (nur lesen)
- `ld_ordo_position`: `stateMachineState` (technicalName), `target` (`supplier`/`internal`), `supplierId`,
  `assignmentSource`, `holdReason`, `orderLineItem`, `ordoOrder.order.orderCustomer`, `ordoOrderId`.
- `ld_ordo_order`, `ld_ordo_event` (Protokoll), `state_machine_state` (Namen für `ld_ordo_position.state`).
- Zähler je Status: Aggregation `terms` auf `stateMachineState.technicalName` (wie heute in `lo-workspace`).

## 4. Kern-Komponenten und Konstanten (nutzen, nicht ändern)
| Was | Zweck |
|---|---|
| `lo-order-file` (Prop `ordo-order-id`, Event `loaded`) | die Akte, auch im Arbeitsplatz eingebettet |
| `lo-transition-modal` (Props `position`, `transitions`, `action`, `state-names`; Events `close`, `done`) | Statuswechsel mit Grund |
| `lo-position-state` (Prop `state`) | Status-Chip |
| `constants.js`: `AREAS` (Bereich → Recht, Icon, Status), `COMPLETE` (Status → „Abschließen“-Aktion), `designState` | Bereiche und Schritte des Arbeitsplatzes; Änderungen daran sind Kern-Sache (Rechte, Status-Maschine) |
| Rahmen, Guard, Erklärkarte | aus ld-admin-design (`lo-workspace-frame`, `workspace.js`, `lo-info-card`, DESIGN.md 7.12) |

## 5. Offen (Wünsche des Arbeitsplatzes hier eintragen)
| Thema | Bedarf | Kern-Schritt |
|---|---|---|
| Aufgabenliste | Aufgaben je Rolle (z. B. Proba `reminders_exhausted`, Ziel offen, Lieferantenbestellung fehlgeschlagen), erledigen/zurückstellen; Abgleich mit Probas Anzeige (INTEGRATION.md) | noch nicht geplant |
| Termine und Ampel | Liefertermin je Position, Ampel nach Termin | Fahrplan Schritt 7 (Vectura) |
| Versand-Sicht | Sendungen, Labels | Fahrplan Schritt 9 |
| Lieferscheine in der Akte | Absender, Kommission, Kundenlieferschein und neutralen Lieferschein anzeigen; Warnung vor dem Senden, wenn einer fehlt; Aktion „Kundenlieferschein hochladen/ersetzen“ (PDF ≤ 10 MB, privat, protokolliert) – INTEGRATION.md „Lieferscheine“ | Kern, noch nicht geplant |
