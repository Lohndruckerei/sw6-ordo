# Vertrag Kern ↔ Arbeitsplatz (Ordo, Admin-API)

Hier beschreibt der **Kern**, was der **Arbeitsplatz** (Vollbild-Oberfläche unter `/ordo/:area`) nutzen darf:
Admin-Routen, Entities über die DAL, Kern-Komponenten und Konstanten. Änderungen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann umsetzen. Nur erweitern, nie brechen (DESIGN der Familie: ../INTEGRATION.md).

Stand: 2026-12-03 · **0.3**: Antworten der Lieferanten (LieferLotse 0.19.0) in `supplier-orders` und Aufgaben; **0.2**: Aufgabenliste 5.1 im Kern umgesetzt; sonst Ist-Stand nach Fahrplan-Schritt 6a (main 4a034a3).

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
| `POST /position/{positionId}/cancel-redirect/preview` | `ld_ordo.editor` | `{reason?}` | `{available, supplierOrderId, number, supplierId, supplierName, positions, remaining, complete, mode, manual, manualMessage, phone, portalUrl, path, manualText, interfaceName, mail}`; `available` = LieferLotse ab 0.18.0 vorhanden; `mode` `send`/`portal`/`phone`/`blocked` (nach `manualTask`/`manualRequired` des LieferLotse, Portal trotz `available: true` von Hand); `manual` = `mode` ≠ `send`, dann kein Senden; `phone` nur bei `phone`, `portalUrl`/`path`/`manualText` (Storno-Text zum Übernehmen) nur bei `portal`; `mail` = LieferLotse `previewCancel` (`recipients`, `cc`, `senderName`, `subject`, `html`, `text`), nur mit Grund und bei `send` | `lo-assignment-modal` (Z4) |
| `POST /position/{positionId}/cancel-redirect/send` | `ld_ordo.editor` | `{target, supplierId?, reason}` (`reason` Pflicht) | `{success, message, number, complete, mode, phone, portalUrl, path}`; `success` nur, wenn LieferLotse `cancel()` `success` meldet (dann umgeleitet), sonst Position unverändert und `mode`/`phone`/… aus den `details`; 400 mit Text, wenn nicht storno-fähig, Storno nicht verfügbar, gleicher Lieferant, von Hand zu stornieren (Portal/Telefon, mit Nummer) oder kein Grund | `lo-assignment-modal` (Z4) |
| `GET /order/{ordoOrderId}/supplier-orders` | `ld_ordo_order:read` | – | Gruppen je Lieferant, `internal` (offene interne Positionen, gehen an Opus, nie in eine Lieferantenbestellung; ab Z2), gespeicherte Bestellungen `orders[]`; je Bestellung `status` `sent`/`confirmed`/`failed`/`cancelled` (`confirmed` = Lieferant hat bestätigt, gilt sonst wie `sent`) und ab 0.3 `confirmedAt`, `confirmedDeliveryDate` (JJJJ-MM-TT, nur Anzeige; Termine Schritt 7), `supplierReference`, `replies[]` `{type: confirmation/shipment/error, at, reference, deliveryDate, carrier, trackingCodes[], lineItemIds[], errorCode, errorText, note, matchedBy}` (Antworten aus LieferLotse, älteste zuerst; `matchedBy` `number` bzw. `fallback` = über die letzte Bestellung des Lieferanten zugeordnet, dann beginnt `note` mit „Zugeordnet über letzte Bestellung des Lieferanten“). Sendungsnummern stehen nur hier und im Protokoll, nicht in `order_delivery` (Vectura) | Akte |
| `POST /order/{ordoOrderId}/supplier/{supplierId}/{preview\|send}` | `ld_ordo.editor` | `{positionIds?}` | Vorschau bzw. Ergebnis | Akte |
| `POST /order/{orderId}/ensure` | `ld_ordo_order:create` | – | `{id}` Akte anlegen, falls sie fehlt | Admin |
| `POST /order/{ordoOrderId}/note` | `ld_ordo_event:create` | `{text}` | 204 | Akte |
| `GET /order/{ordoOrderId}/archive` | `ld_ordo.archive` | – | `{completedAt, keep, keepReason, deletionActive, files[]}`; `files` wie `ArchiveProvider::forOrder` (`id, name, kind, version, sha256, size, source, createdAt, mimeType, lineItemId, positionLabel, accessCount, deletedAt, deletion`) plus `rule` (Text) und `dueAt` (löschbar ab; `null` = unbegrenzt oder Auftrag offen) (Archiv 8a) | `lo-archive-files` (Akte) |
| `POST /order/{ordoOrderId}/archive-keep` | `ld_ordo.archive` + `ld_ordo.editor` | `{keep: bool, reason?}` | 204; Protokoll `archive_keep_on`/`_off` | `lo-archive-files` |
| `GET /archive/{archiveFileId}/download` | `ld_ordo.archive` | – | Datei (Anhang, `Content-Type` = MIME); 410 `LD_ORDO__ARCHIVE_DELETED` nach dem Löschlauf, 404 bei fehlender Datei; jeder Abruf zählt und steht im Protokoll (`archive_read`) | Akte, Proba-/Opus-Akte |
| `GET /archive/due?limit=` | `ld_ordo.archive` | `limit` 1–1000 (Vorgabe 500) | `{active, rules: {default, kinds}, count, size, files[]}` – fällig beim nächsten Löschlauf (auch wenn er aus ist), je Datei `id, ordoOrderId, orderNumber, positionLabel, name, kind, version, size, completedAt, dueAt, months, rule` | Arbeitsplatz (Übersicht „fällig“, folgt) |

| `POST /task/{taskId}/done` | `ld_ordo_task:read` + Bereichsrecht der Aufgabe (`service` → `ld_ordo.service`, `artwork`, `production`, `shipping`, `chef`) oder `ld_ordo.editor` (sonst 403) | `{reason?}` | 204; 400, wenn schon erledigt; Protokoll `task_done` (5.1) | Arbeitsplatz (Aufgabenliste) |
| `POST /task/{taskId}/snooze` | wie `done` | `{until, reason}` (`until` ISO 8601 in der Zukunft, Grund Pflicht) | 204; setzt `snoozedUntil`, Aufgabe bleibt `open`; Protokoll `task_snoozed` | Arbeitsplatz |
| `POST /task/{taskId}/restart-approval-reminders` | `ld_ordo.editor` | `{reason?}` | 204; nur `approval_missing`: ruft lose Probas `ApprovalReminderService::restart(sourceRef)` und erledigt die Aufgabe; ohne Proba, ohne offenen Abzug oder andere Art 400 `LD_ORDO__INVALID` | Arbeitsplatz |

## 3. Entities (nur lesen)
- `ld_ordo_position`: `stateMachineState` (technicalName), `target` (`supplier`/`internal`), `supplierId`,
  `assignmentSource`, `holdReason`, `orderLineItem`, `ordoOrder.order.orderCustomer`, `ordoOrderId`.
- `ld_ordo_order`, `ld_ordo_event` (Protokoll), `state_machine_state` (Namen für `ld_ordo_position.state`).
  Protokolltypen der Lieferanten-Antworten (0.3, Automatik): `supplier_order_confirmed` (`payload` `number`, `supplier`,
  `reference`, `deliveryDate`), `supplier_order_shipped` (`carrier`, `trackingCodes`, `positions` = versendet, `alreadyShipped`
  = waren schon versendet, nur vermerkt, `partial`, `skipped`), `supplier_order_rejected` (`errorCode`, `errorText`; `message` = Fehlertext). Alle drei mit `matchedBy`
  (`fallback`: `message` beginnt mit „Zugeordnet über letzte Bestellung des Lieferanten“, `requestedNumber` = Nummer der Meldung).
  `ld_ordo_order.completedAt` (Abschluss: alle Positionen versendet, geliefert oder storniert; Beginn der
  Aufbewahrungsfrist), `archiveKeep`/`archiveKeepReason` („nicht löschen“) – ändern nur über `archive-keep`.
- `ld_ordo_archive_file` (Recht `ld_ordo_archive_file:read` über `ld_ordo.archive`): Archiveinträge, Bestellung und
  Position lose per `orderId`/`orderLineItemId`. Dateien nur über die Download-Route, nie über Pfade.
- `ld_ordo_task` (Recht `ld_ordo_task:read` in `ld_ordo.viewer`, also jede Ordo-Rolle; schreibt nur der Kern, 5.1):
  Felder wie 5.1, dazu Assoziationen `ordoOrder` und `position`. Offene Aufgaben: `status = open` und (`snoozedUntil`
  leer oder ≤ jetzt); Zähler je Bereich per Aggregation `terms` auf `area`.
- Zähler je Status: Aggregation `terms` auf `stateMachineState.technicalName` (wie heute in `lo-workspace`).

## 4. Kern-Komponenten und Konstanten (nutzen, nicht ändern)
| Was | Zweck |
|---|---|
| `lo-order-file` (Prop `ordo-order-id`, Event `loaded`) | die Akte, auch im Arbeitsplatz eingebettet |
| `lo-transition-modal` (Props `position`, `transitions`, `action`, `state-names`; Events `close`, `done`) | Statuswechsel mit Grund |
| `lo-position-state` (Prop `state`) | Status-Chip |
| `lo-archive-files` (Prop `ordo-order-id`) | Archiv der Akte (in `lo-order-file` mit `ld_ordo.archive`) |
| `constants.js`: `AREAS` (Bereich → Recht, Icon, Status), `COMPLETE` (Status → „Abschließen“-Aktion), `designState` | Bereiche und Schritte des Arbeitsplatzes; Änderungen daran sind Kern-Sache (Rechte, Status-Maschine) |
| Rahmen, Guard, Erklärkarte | aus ld-admin-design (`lo-workspace-frame`, `workspace.js`, `lo-info-card`, DESIGN.md 7.12) |

## 5. Offen (Wünsche des Arbeitsplatzes hier eintragen)
| Thema | Bedarf | Kern-Schritt |
|---|---|---|
| Aufgabenliste | Aufgaben je Bereich anlegen, erledigen, zurückstellen (5.1) | Kern umgesetzt (kern/aufgabenliste, Routen in 2); Arbeitsplatz-UI offen (arbeitsplatz/aufgabenliste) |
| Termine und Ampel | Liefertermin je Position, Ampel nach Termin | Fahrplan Schritt 7 (Vectura) |
| Versand-Sicht | Sendungen, Labels | Fahrplan Schritt 9 |
| Lieferscheine in der Akte | Absender, Kommission, Kundenlieferschein und neutralen Lieferschein anzeigen; Warnung vor dem Senden, wenn einer fehlt; Aktion „Kundenlieferschein hochladen/ersetzen“ (PDF ≤ 10 MB, privat, protokolliert) – INTEGRATION.md „Lieferscheine“ | Kern, noch nicht geplant |

### 5.1 Aufgabenliste (Entwurf Arbeitsplatz 2026-12-01, vom Benutzer freigegeben 2026-12-03, im Kern umgesetzt)

Ziel (KONZEPT 1 und 7 „Aufgabenliste statt Menüs“, E7, E18): Was ein Mensch tun muss, steht als **Aufgabe** im
Arbeitsplatz des zuständigen Bereichs, nicht nur als Status in der Warteschlange. Der Kern legt Aufgaben an und schließt
sie. Der Arbeitsplatz zeigt sie an und ruft die Routen auf.

**Entity `ld_ordo_task` (Arbeitsplatz nur lesen)**

| Feld | Inhalt |
|---|---|
| `type` | Art, siehe Tabelle unten (technischer Name, Snippet `ld-ordo.workspace.tasks.types.<type>` im Arbeitsplatz) |
| `area` | zuständiger Bereich wie in `AREAS` (`service`, `artwork`, …); Chef sieht alle |
| `ordoOrderId`, `positionId?` | Auftrag, ggf. Position (IDs lose wie überall) |
| `source`, `sourceRef?` | Herkunft (`ordo`, `proba`) und deren ID (z. B. `artworkId`, `supplierOrderId`) |
| `status` | `open`, `done` (erledigt von Hand oder automatisch) |
| `snoozedUntil?` | zurückgestellt bis; danach wieder fällig |
| `dueAt?` | fällig ab (für die Sortierung; später Termin/Ampel) |
| `data` | JSON mit Zusatzangaben je Art (z. B. `reminderNumber`, Fehlertext der Lieferantenbestellung) |
| `doneAt?`, `doneByUserId?`, `doneReason?` | wer/Automatik, wann, Grund |
| `createdAt` | angelegt |

- Höchstens **eine offene Aufgabe je `type` + `positionId` (bzw. `sourceRef`)**; ein erneutes Ereignis legt keine zweite an.
- **Automatisch erledigt**, sobald der Anlass wegfällt (Daten sind da, Ziel gesetzt, Bestellung erneut gesendet,
  Position storniert), protokolliert als „Automatik“.
- Jede Anlage, Erledigung und Zurückstellung kommt ins Auftragsprotokoll (`ld_ordo_event`).

**Arten (erste Stufe)**

| `type` | Anlass | Bereich | erledigt automatisch, wenn |
|---|---|---|---|
| `artwork_missing` | `proba.artwork.reminders_exhausted` (INTEGRATION.md, E7) | `service` | Proba-Status nicht mehr `missing`/`external_pending` |
| `approval_missing` | `proba.artwork.approval_reminders_exhausted` | `service` | Freigabe erteilt bzw. kein offener Abzug mehr |
| `target_open` | Position ohne Lieferant nach der Zuteilung (E18/E20) | `service` | Ziel gesetzt |
| `supplier_order_failed` | `ld_ordo_supplier_order` mit Status `failed`; ab 0.3 auch Fehler/Ablehnung des Lieferanten (`data.source = supplier_reply`, `errorCode`, `errorText`) | `service` | Bestellung dieses Lieferanten später `sent`, bestätigt oder versendet |

Später z. B. Zahlungserinnerungen (E7, Schritt 6b/7), Termin überschritten (Schritt 7).

**Admin-Routen (Präfix `/api/_action/ld-ordo`)**

| Methode, Pfad | Recht | Anfrage | Antwort |
|---|---|---|---|
| `POST /task/{taskId}/done` | Bereichsrecht der Aufgabe, zugewiesene Station (später) oder `ld_ordo.editor` | `{reason?}` | 204 |
| `POST /task/{taskId}/snooze` | wie oben | `{until, reason}` (`until` in der Zukunft, Grund Pflicht) | 204 |
| `POST /task/{taskId}/restart-approval-reminders` | `ld_ordo.editor` | `{reason?}` | 204; ruft lose Probas `ApprovalReminderService::restart`, erledigt die Aufgabe; ohne Proba oder ohne offenen Abzug 400 `LD_ORDO__INVALID` |

Lesen über die DAL: offene Aufgaben `status = open` und (`snoozedUntil` leer oder ≤ jetzt), je Bereich (alle Bereiche
lesbar, siehe Entscheidung 2); Zähler je Bereich per Aggregation `terms` auf `area` (für `count`/`warn` der Reiter im Rahmen). Rechte:
`ld_ordo_task:read` für alle Ordo-Rollen; die Entity schreibt nur der Kern.

**Entscheidungen des Benutzers (2026-12-01)**
1. **Eine Stelle je Aufgabe:** Sobald Ordo-Aufgaben laufen, steht die *Aufgabe* „Kunden kontaktieren“ (fehlende
   Druckdaten, fehlende Freigabe) **nur in Ordo**. Proba behält seine Druckdaten-Listen und Zähler als Stand, nicht als
   Aufgabe. Mit Proba abstimmen (INTEGRATION.md, Abschnitt „Erinnerungen und Aufgaben“).
2. **Erledigen:** Datenprüfung, Produktion und Versand erledigen Aufgaben ihres Bereichs selbst, außerdem Aufgaben der
   Stationen, die ihnen zugewiesen sind (Stationen kommen mit Opus, Fahrplan 8; dafür später `stationId?` an der
   Aufgabe). Chef und Kundenservice (`ld_ordo.editor`) erledigen alle Aufgaben.
   **Einsicht:** Alle Ordo-Mitarbeiter dürfen bei Bedarf die Arbeitsplätze der anderen Bereiche **ansehen** (z. B.
   Versand und Datenprüfung: wo steht die Produktion gerade). Handeln nur dort, wo ihr Recht reicht; der Arbeitsplatz
   zeigt fremde Bereiche als „nur ansehen“. Ordo-Mitarbeiter mit `ld_ordo.editor` sehen **alle Stationen** und dürfen sie
   nach Rechtevergabe auch beeinflussen (z. B. kurzfristiger Stopp, Umleitung auf eine andere Maschine; Stationen und
   Maschinen sind Opus-Sache, Weg über Ordo bzw. Opus in INTEGRATION.md festlegen).
3. **Von Hand angelegte Aufgaben** (z. B. aus der Akte „Rückruf am …“): nicht zwingend, **nicht geplant**; erst wenn im
   Betrieb Bedarf entsteht.

**Bedarf an den Kern daraus**
- Lesen von Positionen, Aufgaben und Zählern aller Bereiche für **jede** Ordo-Rolle (`ld_ordo_position:read`,
  `ld_ordo_task:read`, `state_machine_state:read` in allen Rollenvorschlägen); Handeln weiter nur nach
  `OrdoAcl::mayHandle` bzw. den Rechten der Routen oben.
- Im Arbeitsplatz: Reiter aller Bereiche sichtbar, eigene Bereiche zuerst, fremde mit Hinweis „nur ansehen“ und ohne
  Aktionsknöpfe (Umsetzung Arbeitsplatz, keine Änderung an `AREAS`).

**Präzisierungen des Kerns (2026-12-03, an Ordo-Entwicklung gemeldet)**
- Eindeutigkeit: höchstens eine offene Aufgabe je `type` + Schlüssel – Schlüssel ist die Position, bei
  `supplier_order_failed` Auftrag + Lieferant (`positionId` leer). In der Datenbank gesichert (eindeutige Spalte `open_key`,
  nur bei `open` gefüllt). Zurückgestellte Aufgaben zählen als offen; ein erneutes Ereignis legt keine zweite an.
- `artwork_missing`/`approval_missing`: `source = proba`, `sourceRef` = Probas `artworkId`, `data` {`artworkId`, `status`,
  `reminderNumber`, `maxReminders`}. Angelegt nur, wenn der Proba-Status im Ereignis noch zum Anlass passt; erledigt
  automatisch nach jedem `proba.artwork.*`-Ereignis, wenn `ArtworkStatusProvider` einen anderen Status meldet (bzw. keinen
  Eintrag mehr). Ohne Proba gibt es diese Aufgaben nicht.
- `target_open`: nach jeder automatischen Zuteilung für Positionen ohne Ziel (nicht abgeschlossen/storniert); erledigt bei
  `ordo.position.target_changed` mit Ziel.
- `supplier_order_failed`: `sourceRef` = ID der fehlgeschlagenen `ld_ordo_supplier_order` (leer, wenn schon das automatische
  Senden scheitert), `data` {`supplierId`, `supplier`, `number`, `message`, `automatic?`}. Erledigt, wenn eine Bestellung an
  diesen Lieferanten gesendet ist oder keine offene, unbestellte Position dieses Lieferanten mehr übrig ist (storniert,
  umgeleitet).
- Position storniert → alle offenen Aufgaben der Position erledigt (Automatik).
- Protokoll (`ld_ordo_event`): `task_created`, `task_done` (`payload.automatic`), `task_snoozed` (`payload.until`), jeweils
  mit `taskId`, `type`; Automatik ohne Benutzer. Texte der Arten für die Akte: Snippet `ld-ordo.tasks.types.<type>` (Kern).
- Alle vier Arten der ersten Stufe haben den Bereich `service`. Unbekannte Aufgabe → 404.
