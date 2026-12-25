# Ordo – Schnittstellen zu den anderen Plugins

Grundsatz: lose Kopplung. IDs ohne Fremdschlüssel, Aufrufe nur, wenn das andere Plugin aktiv ist
(Service per `has()` bzw. Klassenname prüfen), Daten bevorzugt über Events. Jedes Plugin bleibt allein
lauffähig. Änderungen hier und im jeweiligen Plugin-Dokument gemeinsam pflegen.

## Mensura (vorhanden)

| Was | Wo | Nutzung in Ordo |
|---|---|---|
| Konfiguration je Position | Payload `ldMensura` (schema, calculation, material, format, area, weight, motifs, options[group/value], delivery, reference, sku, configuration) – `LineItemFactory` | Anzeige, Routing in Opus, Prüf-Sollwerte in Proba |
| Liefertermin je Position | Payload `ldDeliveryDate` | Termin (über LieferLotse `DeliveryDateResolver`) |
| Schnappschuss | `ld_mensura_order_line_item` (Extension `orderLineItem.extensions.ldMensura`): `supplierId` (Vorschlag), `supplierProductNumber`, `purchaseTotal` (EK), `saleTotal` (VK), `breakdown` | Lieferantenvorschlag, Marge |
| EK-Schutz | Recht `ld_mensura.purchase`, `PurchaseFieldGuard` | Ordo zeigt EK/Marge nur mit diesem Recht; eigenes Recht `ld_ordo.purchase` setzt es voraus |
| Reserviert | `ldMensura.artwork` | Verknüpfung zu Proba |

**Umgesetzt (Schritt 5):** `AssignmentService` liest Lieferantenvorschlag und EK direkt aus `ld_mensura_order_line_item`
(nur wenn die Tabelle existiert); EK nur mit `ld_ordo.purchase` + `ld_mensura.purchase`.

Mensura löst derzeit **keine eigenen Events** aus; Neuberechnung bei Auftragsänderung über die
Mensura-Store/Admin-API bzw. einen noch zu vereinbarenden Service (bei Mensura anfragen, nicht kopieren).

## LieferLotse (vorhanden)

| Was | Nutzung |
|---|---|
| `SupplierResolver::resolveOrder()` | Kandidaten je Position |
| `SupplierOrderBuilder::build($order, $supplierId, $ctx, $lineItemIds)` | Lieferantenbestellung bauen |
| `SupplierOrderService::send()` | übertragen; Ergebnis speichert **Ordo** in `ld_ordo_supplier_order` (LieferLotse speichert nichts) |
| `SupplierOrderRequestedEvent::veto()` | Ordo verhindert Senden, solange das Freigabe-Tor zu ist |
| Flow `lieferlotse.supplier_order.sent/failed` | Status der Lieferantenbestellung |
| `SupplierMessageReceivedEvent` (LieferLotse 0.19.0, README „Eingang auswerten“, main 445377d) | **Umgesetzt (kern/lieferanten-antworten, 2026-12-03):** `SupplierReplySubscriber` hört nur auf den Klassennamen als String, `SupplierReplyService` übernimmt: `confirmation` → Lieferantenbestellung `confirmed` mit `confirmedDeliveryDate` (nur gespeichert, Termine Schritt 7) und `supplierReference`; `shipment` → betroffene Positionen „Versendet“ (Übergang `ship` aus „Beim Lieferanten bestellt“/„Versandbereit“), Spediteur und Sendungsnummern im Protokoll, Teillieferung über `items[].position` (Nummer in der gesendeten Bestellung) bzw. Produktnummer, kleinere Menge = Teilmenge ohne Statuswechsel; `error` → Aufgabe `supplier_order_failed` mit Fehlertext, erledigt bei Bestätigung oder Versand (bis 1.29; ab 1.30, Welle 5: eigene Aufgabe `supplier_question` „Rückfrage des Lieferanten“ je Nachricht, nur von Hand erledigt). Protokoll `supplier_order_confirmed`/`_shipped`/`_rejected` (Automatik). Zuordnung über den Ersatzweg (letzte aktive Bestellung des Lieferanten, Nummer fehlt/passt nicht) steht als „Zugeordnet über letzte Bestellung des Lieferanten“ im Protokoll und in `replies[].note`. Schon versendete Positionen: nur Protokoll. Sendungsnummern nur in Ordo – `order_delivery.trackingCodes` und Sendungen fasst Ordo nicht an (Vectura; Übergabe später mit Vectura). Jede `messageId` nur einmal (`ld_ordo_supplier_reply`), unbekannte Nummern nur ins Log. Die Flow-Events `.confirmed`/`.shipping_confirmed`/`.rejected` nutzt Ordo nicht (gleicher Inhalt). |
| **Umgesetzt (Schritt 5)** | `AssignmentService` (Kandidaten über `SupplierResolver`), `SupplierOrderManager` (bauen, Zähler-Nummer bei Folgebestellung, senden, speichern), `SupplierOrderSubscriber` (Veto bei geschlossenem Tor, auch für Bestellungen aus LieferLotse selbst). Services per `on-invalid="null"`, ohne LieferLotse zeigt die Akte einen Hinweis. Ergebnis kommt direkt aus `send()` (TransportResult), nicht über die Flow-Events. |
| Lieferanten-Artikelnummer je Position (LieferLotse 0.16.0, 556a317) | `SupplierOrderBuilder`: Code der Produktzuordnung, sonst `ld_supplier_material.supplier_material_code` des gewählten Lieferanten (Material aus `ld_mensura_order_line_item.material_id`); Mensura überschreibt im `SupplierOrderBuiltEvent` mit seiner Nummer aus dem Schnappschuss (`breakdown.supplierProductNumbers`), falls vorhanden. Ordo ändert nichts |
| Nummern (LieferLotse 0.21.0, Runde 24, Ordo-Vertrag 1.9, 5.6, KONZEPT E35) | **„Best.-Nr. - Pos.“:** `positionReference` bildet LieferLotse selbst nach derselben Regel wie Ordos Dienst `PositionNumber` (Pos. = `order_line_item.position` der obersten Bestellposition, Live-Version; Schreibweise „269453 - 1“; ohne Pos. nur die Bestellnummer) – Ordo übergibt beim Bauen weiter nur `lineItemIds`. **Auftragsnummer des Lieferanten je Position:** `SupplierReplyRules::normalize` liest `items[].supplierReference` (max. 128, sonst `null`); `SupplierReferenceService` setzt sie an der Position (Zuordnung wie Mengen über `items[].position` bzw. Produktnummer), sonst `reference` der Meldung für Positionen dieser Lieferantenbestellung ohne Nummer – bei Bestätigung und Versandmeldung, nicht bei Fehlern. Von Hand gesetzte Nummern bleiben. Zuordnung der items zuerst über `items[].orderLineItemId` (LieferLotse löst sie aus der zurückgeschickten `items[].positionReference` auf; erkannt werden „269453 - 1“, „269453-1“, „269453 – 1“), dann `position` bzw. Produktnummer. Ohne 0.21.0 fehlen die Felder, dann gilt nur `reference`. **Abgestimmt** mit LieferLotse-Entwicklung, LieferLotse 0.21.0 auf main 314220a (2026-12-06); LieferLotse bietet `PositionReference::forLineItem()`/`resolveLineItemId()`/`parse()`, Ordo nutzt sie nicht (lose Kopplung). Offen für F29: Ersatzbestellungen `REKLA_…` ordnet der Eingang heute nicht zu. |
| Mail-Typ `ld_supplier_order_cancel` | Storno beim Umleiten; Ordo befüllt den Grund |
| Zweck `artwork_out`, `ld_supplier_artwork` | freigegebene Druckdaten (aus Proba) senden |

## Vectura (in Entwicklung, bisher nur Konzept)

| Geplant in Vectura | Nutzung in Ordo |
|---|---|
| `ScheduleService` / `POST /api/_action/ld-vectura/schedule/{orderId}/{confirm\|hold\|resume\|reschedule}`, Recht `ld_vectura.schedule`, Events `vectura.schedule.confirmed/changed` | Terminbestätigung und -verschiebung |
| `ShipmentService`, Entity `ld_vectura_shipment`, Event `vectura.shipment.created`, Mail-Typ `lv_shipment_notice` | Versandarbeitsplatz, Versandmitteilung an Kunden |
| Versandmitteilungen aus Lieferanten-Dateien (Comdatek-XML, Mail) | Status „versendet“ der Lieferantenbestellung |
| GLS-Labels (ShipIT) – im Vectura-Konzept dem Workflow zugewiesen | Abstimmen: Label-Erzeugung als Service in Vectura, Bedienung im Ordo-Versandarbeitsplatz |
| `order.customFields.ld_delivery_date` | Gesamttermin |

**Lücke:** Ein **Lieferschein** ist in keinem Plugin geplant → Shopware-Dokument „Lieferschein“ nutzen,
von Ordo/Versandarbeitsplatz ausgelöst.

**Sendungen (abgestimmt 2026-12-03, KONZEPT E25/E27):** Vertrag `sw6-vectura/docs/contract/sendungen.md` (schema 1,
main 08b0247; umgesetzt in Vectura 0.5.0, main 0c49279). **Umgesetzt in Ordo (kern/vectura-sendungen, 2026-12-03):**
`SupplierReplyService::handOver` nach Ordos eigener Übernahme (Status, Sendungsnummern), Dienst lose per
`on-invalid="null"`; Warnungen → Protokoll `vectura_shipment_warnings`, `ShipmentException` → `vectura_shipment_failed` und
Aufgabe `shipment_handover_failed` (Kundenservice); Ergebnis als `replies[].handover` (Admin-API 0.6).
**Vectura-Vertrag 1.1 carrierName, Entwurf 08.12.2026** (Vectura main 0eac232, sendungen.md 1.1): Ordo schickt den
Spediteur-Text der Versandmeldung (`carrier`) zusätzlich als `carrierName` mit – getrimmt, höchstens 100 Zeichen, leer → null,
immer wenn gemeldet, auch neben einem erkannten `carrierKey` (`SupplierReplyRules::handoverInput`).
**Sendungen je Position (kern/sendungen-je-position, 2026-12-04, Admin-API 0.8, mit LieferLotse 0.20.2 und Vectura
abgestimmt):** LieferLotse liefert `items[].trackingCodes[]` (immer eine Liste, leer ohne eigene Nummer; `trackingCodes[]`
der Meldung = alle Nummern). `SupplierReplyRules::shipmentGroups`: (1) keine Position mit eigenen Nummern → ein Aufruf
`ordo:<replyId>` mit allen Nummern wie bisher; (2) sonst Positionen mit gleicher Nummernliste (Reihenfolge egal) = eine
Sendung `ordo:<replyId>:<n>`, n = 1, 2, … in der Reihenfolge der items (mehrere Pakete einer Position = eine Sendung);
(3) Positionen ohne eigene Nummer = weitere Sendung (letztes n) mit den Nummern der Meldung ohne alle
`items[].trackingCodes`, bleibt nichts, ohne Nummer; (4) n stabil je Meldung. Warnungen und Fehler je Sendung; die Aufgabe
`shipment_handover_failed` erledigt sich erst, wenn alle Sendungen der Meldung übergeben sind. Protokoll
`supplier_order_shipped` mit `shipmentIds`, allen `trackingUrls` und `lineItemTracking` (Nummern je Position, daraus die
Sendungsnummern am Stand). Doppelte Versandbestätigungen erkennt Vectura selbst (Vectura-Frage 6). **Wiederholungen (kern/vectura-wiederholung, 2026-12-04, Vectura contract/versandmail-sendung 68b026a, sendungen.md 5.3):** Stecken alle Nummern schon in einer Sendung der Bestellung, antwortet Vectura mit der vorhandenen Sendung, `created = false` und der Warnung `duplicate_tracking` {shipmentId, externalId, trackingCodes[], addedLineItems[{orderLineItemId, quantity}]}; fehlende Positionen trägt Vectura still nach. Ordo wertet das als übergeben (`handover.status` registered, keine Aufgabe, `shipment_handover_failed` erledigt) und schreibt `vectura_shipment_warnings` mit „Wiederholte Versandmeldung: Sendung schon vorhanden (Sendungsnummer …), keine neue Sendung und keine Mail.“, bei `addedLineItems` dazu „n Positionen ergänzt.“ `notifyCustomer` setzt Ordo nicht (Vorgabe true bei `supplier`). Ordo übergibt Versandmeldungen der Lieferanten mit
`ShipmentService::registerExternal` (externalId `ordo:<supplierReplyId>[:<n>]`, quantity optional, trackingCodes
auch leer; Mehrmenge nur als `warnings[]`). Ordo hört auf `ShipmentStatusEvent` (`ld_vectura.shipment.*`,
mit eventId, actor, externalId). Vectura schema 1 hat nur noch `shipped` und `cancelled` (Vectura main 3be7516;
bei `cancelled` sind `reasonCode`, `reason` und `customerActionRequired` Pflicht). Im Statuskatalog löst nur `shipped`
„Versendet“ aus, mit Sendungsnummern. „Verpackung“ (intern) kommt von der Opus-Station Verpacken
(`opus.step.started` [`packing_started`], Vorschlag). Für `packed`, `in_transit`, `delivered`, `exception` und `cancelled`
gibt es keine Auslöser (Entscheidung Vectura f1, 2026-12-03: der genaue Zustellstatus fließt nicht ein); die Namen
bleiben bekannt, damit der Betrieb sie selbst anlegen kann. Die Aufgabe bei `exception` kommt später. Ereignisse mit `externalId` `ordo:…` stammen aus der eigenen Übergabe: `StageEvents::read` wertet sie nicht aus (kein
zweiter Statuseintrag, kein zweiter Stand; `shipmentId`/`trackingUrls` kommen aus der Antwort von `registerExternal`). Nachziehen: `ShipmentStatusProvider::forOrder`. Nur wenn `container->has(...)`.

## Nachbestellung (Q49)

Proba Q49 (Proba main 7838d9f, Admin-API 0.10): Bei einer Nachbestellung aus dem Partnerportal übernimmt Proba die zuletzt
freigegebene Druckdatenversion und meldet `proba.artwork.reused` (`getArtwork()`: id, orderId, lineItemId, versionId,
versionNumber, fileName, `reuse` {sourceOrderId, sourceOrderNumber, sourceLineItemId, sourceArtworkId, sourceVersionId,
sourceVersionNumber, sameTarget, changed[]}, portalEventId, actorType, actor, occurredAt). **Umgesetzt in Ordo
(kern/nachbestellung, 2026-12-03, Migration 1795000900):** `ReorderSubscriber` hört nur nach den Namen auf
`proba.artwork.reused` und `ld_partnerportal.reorder.placed`. `ReorderService` speichert das Kennzeichen
`ld_ordo_position.reorder` (`artworkReused` true bzw. false ohne Datenübernahme) und `ld_ordo_order.isReorder`, dazu
Protokoll `reorder_marked`. Gleiche `artworkId` + `versionId` zweimal ändert nichts. Regeln in `ReorderRules`, Vertrag
admin-api.md 0.7. Chip und Filter in Akte und Auftragsliste baut der Arbeitsplatz. Den Stand „Nachbestellung“ setzt
weiter der Statuskatalog (`ld_partnerportal.reorder.placed` → `order_reorder`).

## Proba (Schritt 6a: Druckdaten-Hälfte des Freigabe-Tors)

| Was | Nutzung in Ordo |
|---|---|
| `Lohndruckerei\Proba\Service\ArtworkStatusProvider::forLineItem($lineItemId, $ctx)` | einzige Quelle für den Druckdaten-Stand; Service per `on-invalid="null"`, ohne Proba bleibt alles von Hand |
| Ereignisse `proba.artwork.*` (Name als String, `getArtwork()['lineItemId']`) | nur Auslöser: Ordo liest danach den aktuellen Status neu, die Art des Ereignisses ist egal. So reichen auch Ereignisse, die nur bei Kundenmail kommen (`rejected`, `question`) |

Abbildung Proba-Status → Ordo-Positionsstatus (nur vor dem Freigabe-Tor, nie aus „Angehalten“ heraus, als „Automatik“
protokolliert mit Proba-Status als Grund):

| Proba | Ordo |
|---|---|
| `missing`, `external_pending` | `awaiting_artwork` Daten fehlen |
| `in_work`, `checking`, `manual_review` | `artwork_check` In Datenprüfung |
| `customer_action` | `artwork_rejected` Neue Daten nötig |
| `question` | `awaiting_info` Warten auf Infos |
| `awaiting_approval` | `awaiting_approval` Warten auf Kundenfreigabe |
| `approved`, `released` | Druckdaten in Ordnung → Zahlung prüfen: bezahlt/autorisiert (bei Zahlarten ohne Zahlungseingang, E29: nicht gescheitert/storniert/erstattet) → `released`, sonst `awaiting_payment` |
| `exchange_requested` | keine Änderung (Datentausch nach dem Tor regelt Proba/Opus) |

- **Tor öffnet bei `approved`** (druckfertig), nicht erst bei `released`: Proba-`released` ist die Übergabe an
  Produktion/Lieferant, die erst nach dem Ordo-Tor kommt. Wohin die Position geht, entscheidet Ordo.
- Zahlungs-Hälfte: Status und Zahlart der letzten `order_transaction` (Live-Version, neueste zuerst). Erfüllt bei `paid`
  oder `authorized`.
- **Zahlarten ohne Zahlungseingang am Tor (KONZEPT E29, Branch `kern/zahlarten-tor`, 2026-12-04; Migration 1795001100):**
  Einstellung `LdOrdo.config.gateDeferredPaymentMethods` (Karte „Freigabe-Tor“, Mehrfachauswahl von Zahlart-IDs). Für diese
  Zahlarten ist die Zahlungs-Hälfte erfüllt, sobald es eine Zahlung gibt, die nicht `failed`, `cancelled`, `refunded`,
  `refunded_partially` oder `chargeback` (Rücklastschrift) ist; alle anderen warten weiter auf `paid`/`authorized`.
  Vorgabe Rechnung (`payment_invoicepayment`), Lastschrift (`payment_debitpayment`) und seit E30 Nachnahme
  (`payment_cashpayment`, Migration 1795001300): die Migration trägt deren IDs ein, wenn die Einstellung noch nie
  gespeichert wurde; 1795001300 ergänzt Nachnahme nur, wenn die Einstellung noch genau die alte Vorgabe (Rechnung +
  Lastschrift) ist; fehlt der Eintrag ganz, gilt dieselbe Vorgabe nach technischem Namen. Seit 2026-12-06 gehört auch
  „Rechnung 30 Tage“ aus Pecunia (`ld_pecunia_invoice_30`, nur als String, keine Abhängigkeit) zur Vorgabe; 1795001700
  ergänzt ihre ID, wenn es sie gibt und die Einstellung noch genau Rechnung + Lastschrift + Nachnahme ist. Ohne Pecunia beim
  Update nichts – dann ergänzt der Betrieb sie in der Einstellung (Hilfetext).
- **Pecunia – Zahlungsaufforderung** (F26, KONZEPT E31, admin-api.md 1.8, 5.5): Ordo erzeugt den Pecunia-Beleg
  `ld_pecunia_payment_request` über Shopwares `DocumentGenerator` (technischer Name als String, keine Pecunia-Klasse,
  `DocumentGenerator` und `FlowPayloadUpdater` mit `on-invalid="null"`) und hängt ihn per `documentTypeIds` an die
  Ordo-Zahlungsmails. Fehlt der Belegtyp, lässt Ordo still aus (Log). Inhalt, „Zahlbar bis“ und GiroCode sind Pecunias Sache.
- **Pecunia – Mahnwesen** (Pecunia 0.9.0 Baustein 10, admin-api.md 1.17, 5.10; Branch `kern/mahnungen`): `DunningSubscriber`
  hört nur nach den Namen auf `pecunia.dunning.sent`, `pecunia.dunning.collection`, `pecunia.customer.invoice_blocked` und
  `…invoice_unblocked` und liest `getValues()` (keine Pecunia-Klasse). `DunningLogService` trägt je Ereignis einen
  Automatik-Eintrag ins Protokoll der Akte zur `orderId` (`dunning_sent`, `dunning_collection`, `invoice_blocked`,
  `invoice_unblocked`), doppelte über `payload.key` (`dunningId` + Stufe bzw. `blockId`) nicht; ohne Akte nichts.
  `ld_ordo_order.invoiceBlocked` ist ein Runtime-Feld aus dem letzten Sperr-Eintrag aller Akten desselben Kunden
  (`order_customer.customer_id`), mit `orderNumber` der sperrenden Bestellung. Ordo greift nicht in Pecunias Ablauf ein.
  **Im Hintergrund (F30 a, Runde 26):** Die Automatik (nach Bestelleingang, bei geändertem Betrag) erzeugt den Beleg nicht mehr
  im Request, sondern über die Shopware-Nachrichtenwarteschlange (`PaymentRequestMessage`, `AsyncMessageInterface`, Transport
  `async`, Handler `PaymentRequestHandler`; Bus `messenger.default_bus` mit `on-invalid="null"`, ohne Bus sofort). Idempotent:
  Sperre je Bestellung (`GET_LOCK`), Schlüssel `payment_request:<orderId>:<Anlass>[:<Cent>:<Währung>]` in
  `paymentRequest.key` und im Protokoll; eine doppelt zugestellte Nachricht erzeugt weder Beleg noch Mail. Nach Bestelleingang
  geht danach **einmal** die Mail „Ordo: Zahlungsinformation“ (`ordo.payment.info_requested`, `automatic` true) mit dem Beleg
  an den Kunden, Protokoll `payment_info_sent` mit `key` und `documentId`. Die Bestellbestätigung kann den Beleg nicht mehr
  über „Dokumente anhängen“ bekommen (er entsteht erst Sekunden später). Bei geändertem Betrag nur neuer Beleg, keine Mail.
  Leer gespeichert = keine Zahlart. Protokollgrund z. B. „Proba: Druckdaten „approved“ (sync); Rechnung: Zahlung bei
  Fälligkeit (Zahlung „open“) – Freigabe-Tor offen“ (Name der Zahlart in der Systemsprache). Positionen in „Warten auf
  Zahlung“ gehen mit `ordo:order:sync --artwork` oder beim nächsten Proba-Ereignis weiter.
- Neuprüfung bei Zahlungseingang (Zahlung kommt nach „Warten auf Zahlung“) und Sperre nach einer später gescheiterten
  Zahlung: mit dem Zahlungstor E30 (unten).
- **Zahlungstor bei Vorkasse (KONZEPT E30, Entwurf 2026-12-05, Vertrag admin-api.md 1.1 Abschnitt 5.3, abgestimmt mit
  sw6-proba main 637dd2e, Admin-API 0.12, INTEGRATION.md 5., Fixture `fixtures/admin/artwork-payment-hold.json`):**
  Ordo entscheidet je Bestellung, ob die Zahlung geklärt ist (`paid`/`authorized`, Zahlart aus E29, Freigabe von Hand,
  „als bezahlt markiert“). Proba holt den Lesedienst `ordo.payment_clearance` (öffentliche Service-ID, nur mit
  `container->has()`) in `createForOrder` und setzt `paymentHold`, solange `cleared` false ist: keine Tiefenprüfung, Position
  nur im Eingang, Schnellprüfung und Upload laufen weiter. Ordo meldet Wechsel per Namen: `ordo.order.payment_cleared` →
  Proba löscht das Kennzeichen und plant die Tiefenprüfung; `ordo.order.payment_withdrawn` → Proba hält nur Positionen ohne
  begonnene Prüfung wieder an. Werte in `getValues()['payment']` {orderId, eventId, occurredAt, cleared, reason, actor}, je
  Wechsel einmal (`eventId`). Ohne Ordo gilt bei Proba alles als geklärt; ohne Proba ändert Ordos Tor nichts automatisch.
  Ordo setzt nicht geklärte Positionen mit Proba-Eintrag vor dem Tor auf „Warten auf Zahlung“ und zeigt den Stand
  „Wartet auf Zahlung“ selbst; Proba hat dafür keinen eigenen Status.
  **Umgesetzt im Kern (Branch `kern/zahlungstor`, 2026-12-05; Migration 1795001200):** `PaymentClearance` (Lesedienst,
  Regel `decide()`), `PaymentGateService` (Freigabe, Rücknahme, als bezahlt markieren, Ereignisse), `PaymentTransitionSubscriber`
  (Shopware `StateMachineTransitionEvent` für `order_transaction`, vorher/nachher), Routen in `PaymentController`, Recht
  `ld_ordo.payment_release`, Stand `order_awaiting_payment`. `ArtworkSync` fragt jetzt `PaymentClearance` statt selbst die
  Zahlung zu lesen; nach jedem Wechsel des Zahlungstors gleicht Ordo die Bestellung sofort ab (das war die offene
  Neuprüfung bei Zahlungseingang aus 6b).
  **Verhaltensänderungen gegenüber E29:** (1) Eine Bestellung ohne Zahlung gilt als geklärt (bisher „Warten auf Zahlung“;
  im Zweifel nicht blockieren). (2) Bei nicht geklärter Zahlung gehen Positionen mit Proba-Eintrag auch dann auf „Warten
  auf Zahlung“, wenn die Druckdaten noch nicht fertig sind (bisher nur bei `approved`). (3) Alle Zahlarten
  außerhalb der E29-Einstellung warten jetzt vor der Prüfung auf die Zahlung; wer das nicht will, nimmt die Zahlart in die
  Einstellung auf. Nachnahme (`payment_cashpayment`, Zahlung erst bei Lieferung) gehört deshalb seit Migration 1795001300
  zur Vorgabe (Entscheidung 2026-12-05); eine schon geänderte Einstellung bleibt, wie sie ist.
- **Zahlungserinnerungen bei Vorkasse (KONZEPT E32, Vertrag admin-api.md 1.2 Abschnitt 5.4, Branch
  `kern/zahlungserinnerung`, 2026-12-05; Migration 1795001400):** nur Ordo und Shopware, Proba ist nicht beteiligt. Für
  Bestellungen, deren Zahlung am Tor nicht geklärt ist, löst der geplante Task `ld_ordo.payment_reminder` (stündlich)
  `ordo.payment.reminder_due` aus: Stufe 1 nach `paymentReminderDays1` Tagen (Vorgabe 3), Stufe 2 (letzte, fragt
  „Möchten Sie Ihre Bestellung stornieren?“) nach `paymentReminderDays2` (Vorgabe 7) und frühestens deren Abstand nach
  Stufe 1; Automatik an/aus mit `paymentReminderActive` (Vorgabe an). Nur Bestellungen ab `paymentReminderFrom` (die
  Migration setzt den Zeitpunkt ihres Laufs, damit alte offene Bestellungen nach dem Update keine Mails auslösen). Stufe
  an `ld_ordo_order.payment_reminder_level`/`_at`, jede einmal; keine Erinnerung nach Zahlung, Freigabe von Hand,
  Stornierung. Versand über die mitgelieferten, aktiven Flows „Ordo: Zahlungserinnerung an den Kunden“ und
  „Ordo: Zahlungsinformation an den Kunden“ mit den Mail-Vorlagen `ld_ordo_payment_reminder` bzw. `ld_ordo_payment_info`
  (de/en, Text im Flow Builder bzw. unter E-Mail-Vorlagen anpassbar; Zahlart-Beschreibung der Shopware-Zahlart, z. B.
  Bankverbindung, steht mit in der Mail). Ereignis und Mail laufen im Kontext der Bestellung (`languageIdChain`
  [Sprache der Bestellung, Systemsprache], Währung, Regeln; Ereignis `LanguageAware`), auch aus dem Task und von Hand:
  Vorlage und Zahlart-Beschreibung kommen in der Sprache des Kunden (Shoptest 2026-12-05: vorher englisch). Von Hand (Recht `ld_ordo.payment_release`): `POST …/payment/remind` und
  `…/payment/resend-info` (`ordo.payment.info_requested`); „Erinnerung senden“ zählt als nächste Stufe, nach Stufe 2 geht
  die letzte erneut raus (`repeat`, ohne neue Stufe und ohne weitere Aufgabe). Erreicht eine Erinnerung Stufe 2, einmal
  die Aufgabe `payment_open` „Zahlung klären“ (erledigt sich bei geklärter Zahlung oder Stornierung der Bestellung); ohne
  Erinnerungen keine Aufgabe, bei ausgeschalteter Automatik nur nach der zweiten von Hand. Protokoll `payment_reminder_sent`, `payment_info_sent`.
  Keine automatische Stornierung. Knöpfe in der Akte: Arbeitsplatz.
- Position ohne Proba-Eintrag: keine Automatik, Freigabe von Hand wie bisher.
- Fehler in Ordo brechen Proba nie ab (nur Log).

**`proba.artwork.status_changed`** (mit Proba abgestimmt 2026-11-30, in Proba umgesetzt: sw6-proba `main` e26727a;
in Ordo abgehört seit f4a829b): Klasse `Lohndruckerei\Proba\Core\Event\Flow\ArtworkStatusChangedEvent`, Flow-Ereignis mit
Bestellung. Kommt bei **jedem** echten Statuswechsel einer Position (auch `checking`, `manual_review`, manuelles
`approved`, `released` und der erste Status beim Bestellabschluss), nicht bei reinen Notizen; ausgelöst nach dem
Speichern aus `ArtworkWorkflowService::setStatus()`. Inhalt `getArtwork()`: `id`, `lineItemId`, `lineItemLabel`,
`orderId`, `status`, `previousStatus` (null beim Anlegen), `reason`, `actor` (Benutzer-ID oder `system`) und `actorType`
(`user`/`customer`/`system`). Kommt zusätzlich zu den bisherigen Ereignissen, Reihenfolge nicht garantiert – Ordo liest
deshalb immer neu über `ArtworkStatusProvider`. `ordo:order:sync --artwork` bleibt der Abgleich nach Störungen.

### Erinnerungen und Aufgaben für den Kundenservice (Proba-Vertrag 7779d02, in Proba umgesetzt: sw6-proba `main` a0fe7b0)

| Proba-Ereignis | Ordo |
|---|---|
| `proba.artwork.reminders_exhausted` (fehlende Druckdaten, nach der letzten Erinnerung) | Aufgabe „Kunden wegen fehlender Druckdaten kontaktieren“ (E7) |
| `proba.artwork.approval_reminded` (`reminderNumber`, `maxReminders` 3, `approvalUrl`, `approvalExpiresAt`, `message`; werktags täglich) | nur Protokoll in der Akte |
| `proba.artwork.approval_reminders_exhausted` (nach der dritten Erinnerung) | Aufgabe „Kunden wegen Druckfreigabe kontaktieren“; Knopf „Erinnerungen neu starten“ ruft lose `Lohndruckerei\Proba\Service\Workflow\ApprovalReminderService::restart(string $artworkId, ?string $reason, Context $context)` (public; ohne offenen Abzug `WorkflowException` 409 `PROBA__APPROVAL_NOT_OPEN`) |
| `proba.artwork.approval_expired` (Link abgelaufen, einmalig; Status bleibt `awaiting_approval`) | nur Neulesen und Protokoll |

**In Ordo umgesetzt (Kern, 2026-12-03, Branch kern/aufgabenliste):** Aufgaben `artwork_missing` und `approval_missing`
aus den beiden `…reminders_exhausted`-Ereignissen, automatisch erledigt nach dem Proba-Stand, „Erinnerungen neu starten“ über
`POST /task/{taskId}/restart-approval-reminders` (docs/contract/admin-api.md 5.1). Die Anzeige im Arbeitsplatz folgt.
**Offen:** Bis die Arbeitsplatz-Aufgabenliste läuft, zeigt **Proba**
diese Fälle (auch `reminders_exhausted` bei fehlenden Daten) in Listen und Zählern seines Arbeitsplatzes (Benutzer,
2026-11-30). Kommt die Ordo-Aufgabenliste, wird mit Proba abgestimmt, dass jeder Fall nur an einer Stelle als Aufgabe
erscheint.

## Proba Stufe 5: Ziel, Umleitung, Archiv (vereinbart 2026-11-30)

Vertrag in Proba freigegeben: sw6-proba `main` 0823824, docs/contract/uebergabe.md **1.0** (Ordo-Teil wie hier
beschrieben). KONZEPT E20, E21, 8a. Umsetzung in Schritten „Ziel zuerst“ (Z1–Z4, Branch `kern/ziel-umleitung`).

**Testregel (mit Proba abgestimmt, vom Benutzer gewünscht, 2026-12-03, Branch kern/testziel):** Endet die Kunden-Mail
der Bestellung (`order_customer.email`) auf `@example.com` oder `@example.test` (Groß-/Kleinschreibung egal; keine
Bestellnummern, keine Tags), ist jede Position eine **Testposition**. Bei der Zuteilung gilt dann vor der Reihenfolge
von E20 immer: Ziel `internal` mit „INTERN“, `assignment_source = manual`, Grund „Testposition“ – mit Protokoll
`assigned` und `ordo.position.target_changed` wie gewohnt. `PositionTargetProvider::forLineItem` liefert internal/INTERN,
Proba übernimmt das unverändert. Umleiten von Hand bleibt möglich (Pflichtgrund wie Z3).

**In Ordo umgesetzt (Z1, 2026-12-02):** Zuteilung in der Reihenfolge von E20 (`AssignmentService::standards()`/`choose()`,
`MaterialSupplierProvider` per `on-invalid="null"`, `ld_supplier_material` nur gelesen, wenn vorhanden), interner
Lieferant → `target = internal` mit dessen `supplierId` (bei Ziel intern von Hand: „INTERN“ bzw. erster aktiver
interner Lieferant), `PositionTargetProvider` (public, Service-ID = Klassenname) und Ereignis
`ordo.position.target_changed` (auch im Flow Builder). Schon zugeteilte Positionen bleiben unverändert. Festlegungen
des Benutzers (2026-12-02): `source` bleibt `mensura`/`lieferlotse`/`manual`; `locked` = Status nicht mehr in
`AssignmentService::CHANGEABLE` (vor der Freigabe und `released`); `redirected` = `manual` und anderer Lieferant als
der Standard nach E20 (gibt es keinen Standard, gilt jede Wahl von Hand als umgeleitet); bei Ziel intern wird die
`supplierId` des internen Lieferanten gespeichert (ohne LieferLotse bleibt sie leer). `forOrder()` liefert nur
Positionen mit festgelegtem Ziel (fehlende = offen). Ereignis-Nutzdaten zusätzlich `target`, `previousTarget`,
`source`; `reason` = `automatic` bei der Zuteilung, sonst Grund des Mitarbeiters bzw. `manual`; `actor` = Benutzername
bzw. `system`. Ausgelöst nur bei tatsächlicher Änderung (Protokoll schreibt jede Zuteilung), mit Namen dispatcht
(lose hören: `ordo.position.target_changed`, Werte in `getValues()['target']`). Offen: Z4 (Umleiten nach der Bestellung mit
Storno).

**In Ordo umgesetzt (Z2, 2026-12-02):** Interne Positionen (Ziel `internal` oder Lieferant mit `ld_supplier.internal`,
auch alte Zuteilungen mit Ziel `supplier`) kommen in keine Lieferantenbestellung: `SupplierOrderManager::plan()` bildet
für sie keine Gruppe, sondern listet sie unter `internal` (Akte: „Intern, geht an Opus“), `preview`/`send` lehnen einen
internen Lieferanten vorab ab (der LieferLotse bekommt nichts, also kein failure mehr), `autoSend` übergeht sie. Ohne
LieferLotse gilt nur das Ziel `internal` als intern, sonst alles wie bisher.

**In Ordo umgesetzt (Z3, 2026-12-02):** Umleiten in der Akte (`lo-assignment-modal`), solange die Position nicht
`locked` ist; der Server prüft das ebenfalls (`POST /position/{id}/assign`), der Grund ist Pflicht. Auswahl
(`GET /order/{id}/supplier-candidates`, `AssignmentService::candidateList()`): Standard nach E20 zuerst, dann die
`suppliers` des Materials aus dem `MaterialSupplierProvider`; ohne Material oder ohne Zuordnung die Kandidaten des
`SupplierResolver` (dann auch „Anderer Lieferant“); „INTERN“ immer. Die Akte kennzeichnet umgeleitete Positionen
(Chip „umgeleitet“) und zeigt bei gesperrten Positionen den Hinweis auf das Storno (Z4).

### Ziel je Position: `PositionTargetProvider` (Q19)

Ordo speichert je Position schon `target` (`supplier`/`internal`), `supplierId` und `assignmentSource`
(`mensura`/`lieferlotse`/`manual`, AssignmentService, Schritt 5). Neu ist nur der lesende Dienst:

| Was | Inhalt |
|---|---|
| `Lohndruckerei\Ordo\Service\PositionTargetProvider::forLineItem(string $lineItemId, Context $ctx): ?array` | `{supplierId, supplierName, internal, redirected, source, locked}` oder `null` (keine Akte oder Ziel noch offen → Proba zeigt „Ziel offen“, keine Übergabe) |
| `…::forOrder(string $orderId, Context $ctx): array<lineItemId, array>` | dasselbe für alle Positionen |
| Felder | `internal`: Lieferant „INTERN“ (Kennzeichen aus dem LieferLotse) bzw. `target = internal` · `redirected`: Mitarbeiter hat vom Standard abweichend gewählt (`source = manual`) · `source`: `mensura`/`lieferlotse`/`manual` · `locked`: beim Lieferanten schon bestellt bzw. Produktion gestartet – Umleiten nur noch mit Storno |
| Ereignis `ordo.position.target_changed` | bei jeder Zuteilung/Umleitung: `lineItemId`, `orderId`, `previousSupplierId`, `supplierId`, `internal`, `reason`, `actor`. Proba liest danach neu (wie bei 6a nur Auslöser) und sperrt bei schon erfolgter Übergabe den alten Link (L6) bzw. bietet die erneute Übergabe an |

Service per `on-invalid="null"` einbinden; ohne Ordo gilt Probas Rückfall (Standard aus dem LieferLotse).

**Quelle im LieferLotse (mit LieferLotse abgestimmt 2026-11-30; umgesetzt in LieferLotse 0.13.0, sw6-lieferlotse `main` 52fce29; Migration hat Mensuras `material.supplier_id` als Standard übernommen):** Tabelle
`ld_supplier_material` (Material → Lieferanten mit Standard), Dienst
`Lohndruckerei\LieferLotse\Service\Resolver\MaterialSupplierProvider` (Service-ID = Klassenname, public):
`forMaterial(string $materialId): array` und `forMaterials(list<string> $ids): array<materialId, …>` → immer ein Array
`{materialId, defaultSupplierId: ?string, suppliers[{id, supplierNumber, name, internal, isDefault, priority, code}]}`;
nur aktive Zuordnungen aktiver Lieferanten, Standard zuerst, dann Priorität. Kein (aktiver) Standard →
`defaultSupplierId` null, kein stilles Ausweichen. `materialId` = Mensura-Material-ID (`ld_mensura_material.id`, Hex
klein, 32 Zeichen, lose). Feld `ld_supplier.internal`; fester Lieferant „INTERN“ per Migration
(`LdLieferLotse::INTERNAL_SUPPLIER_ID` = `fb8d3cd2c98a7e4dbdbd07537038621a`, nicht löschbar), entscheidend ist nur das
Feld `internal`. **An interne Lieferanten sendet der LieferLotse keine Bestellungen** (`SupplierOrderService` liefert
failure) → Ordo nimmt interne Positionen nicht in Lieferantenbestellungen auf, sie gehen an Opus. Kein eigenes
Ereignis bei Änderung des Standards (DAL `ld_supplier_material.written/.deleted`; laufende Aufträge behalten ihren
Lieferanten). Pflegestelle des Standards ist künftig der LieferLotse; Mensura liest ihn über den Provider, damit
stimmen Schritt 1 und 2 unten überein (Migration übernimmt einmalig Mensuras `material.supplier_id`). Ordo liest:
- **Material-ID der Position** aus dem Mensura-Schnappschuss `ld_mensura_order_line_item.material_id` (liest Ordo für den
  Lieferantenvorschlag schon, nur wenn die Tabelle existiert); ohne Mensura-Material kein Materialbezug.
- **Standard** in dieser Reihenfolge (vom Benutzer entschieden, KONZEPT E20): 1. Lieferant aus dem Mensura-Schnappschuss (der EK beruht
  darauf), 2. `defaultSupplierId` des Materials, 3. bisheriger `SupplierResolver` (höchste Priorität), sonst Ziel offen.
- **Umleitung:** Auswahlliste in der Akte = `suppliers` des Materials (ohne Material: Kandidaten aus `SupplierResolver`).
- `internal` im `PositionTargetProvider` = Feld `internal` des gewählten Lieferanten.

### Umleiten nach der Bestellung: Storno beim Lieferanten (Z4, LieferLotse 0.18.0)

Ursprünglicher Bedarf (Stand LieferLotse `main` e5e82ac, 2026-12-02; gebaut in 0.18.0, siehe unten): Es gab nur den Mail-Typ `ld_supplier_order_cancel` mit
Standardvorlage („vorbereitet“, README) und die Vorlagenvariable `supplierOrder.reason` (noch nicht befüllt). Einen
Dienst, der ein Storno baut und sendet, gab es **nicht**. Ordo baut ihn nicht selbst (nichts doppelt, INTEGRATION
oben), sondern brauchte vom LieferLotse:

| Was | Inhalt |
|---|---|
| `SupplierOrderService::cancel(SupplierOrder $supplierOrder, string $reason, Context $ctx, ?string $interfaceId = null): TransportResult` | Storno über die Schnittstelle „Bestellung senden“ des Lieferanten; E-Mail mit Mail-Typ `ld_supplier_order_cancel` (immer Standardvorlage), `supplierOrder.reason` = Grund. Interne Lieferanten → failure wie bei `send`. Andere Übertragungswege (API, FTP): failure mit klarer Meldung „Storno für diesen Weg nicht verfügbar – bitte telefonisch stornieren“, bis es Formate dafür gibt |
| Vorschau `previewCancel(SupplierOrder, string $reason, Context): array` bzw. `formatFor` für das Storno | Empfänger, Betreff und Text der Storno-Mail ohne Senden – für die Warnung in der Akte und den Shop-Test |
| Inhalt | `SupplierOrder` wie bei der Bestellung, gebaut mit `SupplierOrderBuilder::build($order, $supplierId, $ctx, $lineItemIds)`; Ordo setzt die ursprüngliche Nummer (`setNumber`, z. B. `10006-COMDATEK-2`) und übergibt nur die stornierten Positionen (Teilstorno) |
| Ereignis vor dem Senden | wie `SupplierOrderRequestedEvent` mit Veto (z. B. `SupplierOrderCancelRequestedEvent`), damit Tests und Regeln das Senden verhindern können |
| Ergebnis | `TransportResult` (success/message); Ordo protokolliert es und schaltet die Position nur bei Erfolg zurück |

Ordo-Seite (baut Ordo nach Freigabe): Aktion „Stornieren und umleiten“ in der Akte für Positionen im Status
„Beim Lieferanten bestellt“ mit gesendeter Lieferantenbestellung; Pflichtgrund, Warnung mit Lieferant und
Bestellnummer, Vorschau der Mail; nach Erfolg Position per `move_released` zurück auf „Freigegeben“, Zuteilung wie Z3,
`ordo.position.target_changed`, Protokoll; `ld_ordo_supplier_order` bekommt das Storno (ganz: Status `cancelled`;
teilweise: Liste der stornierten Positionen). Interne Positionen „In Produktion“ (Opus) sind nicht Teil von Z4.
Entschieden (Benutzer 2026-12-02, A): **Teilstorno** nur der umgeleiteten Position; ist sie die letzte nicht
stornierte Position der Bestellung, ist die ganze Bestellung `cancelled`.

Abgestimmt mit LieferLotse (2026-12-02, vor dem Bau; **überholt** durch die Anbindung an 0.18.0 unten): `previewCancel` liefert
`{channel, interfaceId, recipients, subject, html, text}` oder `{available: false, message}`; Ordo zeigt Empfänger,
Betreff und `text` (Rückfall `recipient`/`to`, `body`/`plain`) und den Hinweis „ohne Anhänge“ (beim Storno gehen keine
Anhänge mit). `{available: false}` oder Kanal `portal` heißt: von Hand stornieren (z. B. im Lieferantenportal) – Ordo
zeigt dann nur den Hinweis mit der Meldung des LieferLotse und schaltet **nicht** um; `cancelAndRedirect` prüft das
vor dem Senden noch einmal über `previewCancel` (`SupplierOrderManager::cancelChannel`). Bei der letzten Position setzt
Ordo `SupplierOrder::setCancelComplete(true)` (sonst false; per `method_exists`, bis es die Methode gibt). `cancel`
liefert ein `TransportResult` (`success`, `message`). Ereignisse des LieferLotse: `SupplierOrderCancelRequestedEvent`
(Veto) und für den Flow Builder `lieferlotse.order.cancelled` bzw. `.cancel_failed`; Ordo braucht sie nicht selbst.

**In Ordo umgesetzt (Z4 vorab, 2026-12-02):** Aktion „Stornieren und umleiten“ in der Akte für Positionen „Beim
Lieferanten bestellt“ mit gesendeter, für sie noch nicht stornierter Lieferantenbestellung
(`SupplierOrderManager::isCancelable`); Pflichtgrund, Warnung mit Lieferant und Bestellnummer (Teil- oder Gesamtstorno),
Vorschau der Storno-Mail. Ablauf `cancelAndRedirect`: Ziel prüfen (nicht derselbe Lieferant) → `cancel()` → bei
Erfolg `ld_ordo_supplier_order.cancellations` ergänzen (Migration 1795000300; letzte Position → Status `cancelled`),
Bezug der Position lösen, **erst** neu zuteilen wie Z3 (Protokoll, `ordo.position.target_changed`), **dann**
`move_released` auf „Freigegeben“ (sonst sendete „automatisch senden“ an den alten Lieferanten; an den neuen
sendet es wie gewohnt). Bei Fehlschlag bleibt die Position unverändert (Protokoll `supplier_order_cancel_failed`).

**Angebunden an LieferLotse 0.18.0** (sw6-lieferlotse `main` 4abf729, gelesen 2026-12-02; Ordo Z4 auf `kern/ziel-umleitung`):

| LieferLotse | Ordo |
|---|---|
| `SupplierOrderService` (nicht public) | per DI `on-invalid="null"`; Storno verfügbar, wenn LieferLotse da ist und `CancelTransportInterface` existiert (= ab 0.18.0). Sonst Akte „Storno nicht verfügbar“ (Weg von Hand: Weiterleiten → Ändern); kein `method_exists` |
| `previewCancel(SupplierOrder, string $reason, Context, ?string $interfaceId)` → `available`, `message`, `interfaceId`, `interfaceName`, `channel`; E-Mail zusätzlich `recipients`, `cc`, `senderName`, `subject`, `html`, `text`; Portal `manualTask: cancel_order`, `portalUrl`, `path`, `text`; FTP/SFTP/API bzw. ohne Schnittstelle `available: false`, `manualTask: cancel_by_phone`, `manualRequired`, `phone` | `SupplierOrderManager::cancelChannel` wertet **`manualTask`/`manualRequired`** aus, nicht `available`/`channel` allein (Portal hat `available: true`): `send` (E-Mail, Ordo sendet), `portal` (Link, Ablagepfad, Storno-Text zum Übernehmen), `phone` (Telefonnummer, bzw. Hinweis, sie im LieferLotse zu ergänzen), `blocked` (`available: false` ohne Aufgabe, z. B. inaktiv, kein Empfänger). Außer bei `send` sendet Ordo nichts und schaltet nichts um – auch serverseitig vor `cancel()`. Beim Öffnen fragt Ordo die Vorschau mit Platzhalter-Grund ab (der LieferLotse prüft den Grund vor dem Weg), die Mail zeigt es erst mit echtem Grund |
| `cancel(...)` → `TransportResult` | nur `success` heißt: Storno beim Lieferanten angekommen → `cancellations`, neu zuteilen, `move_released`. Bei `failure` gibt Ordo `message` und aus `details` `mode`/`phone`/`portalUrl`/`path` zurück und protokolliert sie; die Position bleibt unverändert |
| `SupplierOrder::setCancelComplete(?bool)` | `true`, wenn die letzte nicht stornierte Position der Lieferantenbestellung storniert wird (Ordo setzt dann Status `cancelled`), sonst `false` (Teilstorno); Nummer per `setNumber` wie bei der Bestellung |
| `SupplierOrderCancelRequestedEvent` (Veto), Flow `lieferlotse.supplier_order.cancelled`/`.cancel_failed` | Ordo hört nicht darauf; ein Veto kommt als `failure` zurück („Storno abgelehnt: …“) |

### Ordo Archiv (Q21)

| Was | Inhalt |
|---|---|
| Einliefern: `Lohndruckerei\Ordo\Archive\ArchiveService::store(array $file, resource $stream, Context $ctx): string` | `$file = {orderId, lineItemId, source (proba/opus), kind (artwork/job_sheet/proof), version, name, sha256, mimeType}`; Ordo kopiert den Inhalt aus dem Stream in die Archiv-Ablage, prüft sha256, gibt die `archiveFileId` zurück (Proba speichert sie in `ld_proba_handover.files`). Gleiche Position + Art + sha256 → vorhandene ID, kein Duplikat. Fehler → Exception, Proba protokolliert und versucht es später erneut (Übergabe läuft trotzdem) |
| Warum ein Dienst statt nur `proba.artwork.released` mit Pfaden | Probas Dateien liegen in Probas eigenem privaten Dateisystem; Ordo soll keine fremden Pfade lesen. Über den Stream bleibt jedes Plugin Herr seiner Ablage, und Proba bekommt eine sichere Rückmeldung |
| Zeitpunkt | Proba liefert bei der Übergabe (`released`) ein: freigegebene Druckdatei(en) und Auftragsblatt. Ereignis `ordo.archive.stored` (archiveFileId, lineItemId, kind) zur Info |
| Lesen: `Lohndruckerei\Ordo\Archive\ArchiveProvider` | `forLineItem($lineItemId, $ctx)` / `forOrder($orderId, $ctx)` → Liste `{id, name, kind, version, sha256, size, source, createdAt}`; `stream($archiveFileId, $ctx)` → Stream für Opus (Produktion) und Proba (erneutes Senden aus dem Archiv) |
| Herunterladen im Admin | `GET /api/_action/ld-ordo/archive/{archiveFileId}/download`, Recht `ld_ordo.archive`; Proba- und Opus-Akte verlinken dorthin. Jeder Abruf im Protokoll |
| Links für Lieferanten/Kunden | bleiben bei Proba (eigene Gültigkeit, Q21) |
| Aufbewahrung | frei einstellbare Lösch-Regel in Ordo (KONZEPT 8a). Gelöschte Einträge bleiben in der Liste mit `deletedAt`; `stream()` liefert dafür `null`. Ereignis `ordo.archive.deleted` (archiveFileId, lineItemId) – Proba/Opus verweisen danach nicht mehr auf die Datei |

**Umgesetzt in Ordo (Kern, Branch `kern/archiv`, 2026-12-03; Migration 1795000400).** Der Vertrag oben gilt unverändert;
präzisiert und nur erweitert (Meldung an Ordo-Entwicklung):

| Punkt | Umsetzung |
|---|---|
| Dienste | `ArchiveService`, `ArchiveProvider` (und `ArchiveRetention`) sind `public`; lose einbinden per `<argument type="service" id="Lohndruckerei\Ordo\Archive\ArchiveService" on-invalid="null"/>` |
| `store()` | `source` auch `ordo`; `version` optional (Vorgabe 1), `mimeType` optional; `lineItemId` muss zur Bestellung gehören. Falsche Angaben → `\InvalidArgumentException`, Prüfsumme/Ablage → `\RuntimeException`; erst nach stimmender sha256 wird abgelegt. Duplikat (Position + Art + sha256) nur unter **nicht gelöschten** Einträgen → vorhandene ID, kein zweites `ordo.archive.stored`. Protokoll `archive_stored` |
| Ablage | eigener Dienst `ld_ordo.archive.filesystem` (Flysystem); Vorgabe `plugins/ld_ordo/archiv` im privaten Shopware-Dateisystem (meist `files/`). Pfad `{Jahr der Bestellung}/{Bestellnummer}/{Positionsnummer}/{Version}_{Dateiname}`, nur Buchstaben/Ziffern/`._-` in Verzeichnissen; liegt dort schon eine Datei, `…-{sha256[0..8]}.{ext}`, nie überschreiben |
| Listen | `forLineItem`/`forOrder` liefern zusätzlich `mimeType`, `lineItemId`, `positionLabel`, `accessCount`, `deletedAt`, `deletion` (`{rule, months, completedAt, dueAt, deletedBy, runAt, missing}`); älteste zuerst |
| `stream()` | `null` bei unbekannter ID oder gelöscht; fehlt die Datei trotz Eintrag in der Ablage → `\RuntimeException`. Jeder Abruf (auch `stream`) zählt (`accessCount`) und steht im Protokoll (`archive_read`) |
| Ereignisse | `ordo.archive.stored`/`.deleted` (Flow Builder, `OrderAware`): `getValues()['archive']` = `{archiveFileId, orderId, lineItemId, kind, version, name, source}`, beim Löschen zusätzlich `rule` |
| Recht | `ld_ordo.archive` (= `ld_ordo_archive_file:read`), in allen Ordo-Rollenvorschlägen; Migration ergänzt es in allen Rollen mit `ld_ordo.viewer`. Proba/Opus geben ihren Rollen das Recht selbst, falls sie verlinken |
| Aufbewahrung | Einstellungen „Ordo Archiv“: Dauer gesamt in Monaten (0 = unbegrenzt, Vorgabe), je Art `artwork`/`job_sheet`/`proof` (leer = wie gesamt) und weitere Arten als Zeilen `art = Monate`; Frist ab `ld_ordo_order.completedAt` (alle Positionen versendet, geliefert oder storniert, nach jedem Statuswechsel nachgeführt); „nicht löschen“ je Auftrag. Löschlauf als geplante Aufgabe `ld_ordo.archive_retention` (täglich), löscht nur mit „Löschlauf aktiv“ (Vorgabe aus); von Hand `bin/console ordo:archive:retention [--dry-run]`. Vorschau `GET /api/_action/ld-ordo/archive/due`. Dateien zu Bestellungen ohne Ordo-Akte werden nie fällig |
| Deinstallation | Tabellen gehen ohne „Daten behalten“, die **Dateien bleiben** in der Ablage |

Ablage umstellen (z. B. Netzlaufwerk, E4 – Ablageort beim Benutzer offen), ohne Code in `config/packages/ld_ordo.yaml`:
```yaml
services:
    ld_ordo.archive.filesystem:
        class: League\Flysystem\FilesystemOperator
        factory: ['@Shopware\Core\Framework\Adapter\Filesystem\FilesystemFactory', 'privateFactory']
        arguments: [{ type: local, config: { root: '/mnt/archiv' } }]
```
(andere Typen wie bei `shopware.filesystem`, z. B. `amazon-s3`; vorhandene Dateien zieht niemand automatisch um.)

## Lieferscheine, Absender und Kommission (Partnerportal, LieferLotse, Vectura; abgestimmt 2026-12-01)

Vorgabe des Benutzers: Jede Lieferung ist neutral. Kundenlieferschein und neutraler Lieferschein sind in Ordo sichtbar
und gehen immer mit Bestellung und Druckdaten an den Lieferanten; Lieferanten versenden mit dem gewünschten Absender.

| Feld in `order.customFields` (schreibt das Partnerportal lose beim Bestellabschluss) | Inhalt |
|---|---|
| `ld_partnerportal_reference` | Referenz des Kunden |
| `ld_partnerportal_commission` | `{id, name, reference}`; Ordo zeigt nur `name` |
| `ld_shipping_sender` | `{company, name, street, additionalAddressLine1, zipcode, city, countryIso, phoneNumber, email}`; je Bestellung, gilt für alle Lieferanten; fehlt es, gilt der Vectura-Standardabsender |
| `ld_customer_delivery_note` | Shopware-Media-ID einer PDF im privaten Ordner |

| Wer | Was |
|---|---|
| **Ordo** | entscheidet, was wann an welchen Lieferanten geht (Aufruf unverändert: `build` mit `lineItemIds`, dann `send`); **zeigt** in Akte und Arbeitsplatz Absender (sonst „Standardabsender“), Kommission, Kundenlieferschein und neutralen Lieferschein; **warnt** vor dem Senden, wenn ein Lieferschein fehlt; **Admin-Aktion** „Kundenlieferschein hochladen/ersetzen“ (Benutzer 2026-12-01): schreibt dasselbe Feld `ld_customer_delivery_note`, letzte Änderung gilt, nur PDF, höchstens 10 MB, privater Ordner wie beim Checkout-Upload, protokolliert; das Portal zeigt den aktuellen Stand |
| **LieferLotse** | übermittelt im `SupplierOrderBuilder` bzw. den Transporten: liest die Felder oben selbst, hängt beide Lieferscheine an (Mail) bzw. überträgt sie (FTP/SFTP, Portal), Absender und Kommission in Mailvorlage und XML/CSV/JSON. Ordo hängt nichts selbst an |
| **Vectura** | Standardabsender, neutrale Vorlage für den Shopware-Beleg `delivery_note`, Paketscheine |
| offen (Vectura/LieferLotse) | wer den neutralen Lieferschein erzeugt, falls er beim Bauen fehlt (Vorschlag Partnerportal: der Aufrufer über den Shopware-Belegdienst); bis zur Entscheidung des Benutzers geht die Bestellung ohne neutralen Lieferschein raus – Ordos Warnung vor dem Senden fängt das ab |

**Umgesetzt im LieferLotse 0.17.0** (sw6-lieferlotse `main` b7c0a8d): `build()` übernimmt Absender, Referenz und Kommission
(Bestellung und Position) sowie die Anhänge Kundenlieferschein (Medium) und den neuesten Beleg `delivery_note`;
`send()` lädt die Anhänge erst beim Senden und liefert `failure`, wenn ein angekündigter Anhang fehlt. Ordos Veto
über `SupplierOrderRequestedEvent` (Freigabe-Tor) greift dabei weiter.
**Nachtrag 0.17.2** (982f083, 63cdb5b): Fehlt der neutrale Lieferschein beim Senden, erzeugt ihn der LieferLotse selbst
(danach auch unter „Dokumente“ der Bestellung) – aber erst, wenn Vectura `LdVectura.config.neutralDeliveryNote`
einschaltet (Vectura-Schritt 4N); vorher gehen nur Kundenlieferschein, Absender und „neutral versenden“ mit. Ordos
Warnung „Lieferschein fehlt“ liest denselben Schalter: ausgeschaltet nur Hinweis, eingeschaltet kein Fehler mehr
nötig, weil der LieferLotse erzeugt; fehlt der **Kundenlieferschein** trotz Ankündigung, bleibt es eine Warnung.

Rückfragen aus dem Partnerportal: in Portal-Stufe 2 nur Link zum Auftrag, Antwort per Mail; Antworten im Portal erst
mit `ld_ordo_message` (Fahrplan Schritt 7).

## Opus (neu)

Siehe dessen `docs/KONZEPT.md`, Abschnitt Schnittstellen. Ordo liest den Status über `JobStatusProvider` und hört auf `opus.*`.

**Umleiten (Opus 0.8, sw6-opus main 61a321a, kern/opus-umleiten 2026-12-04, Admin-API 1.0):** Opus meldet
`opus.step.rerouted` (`getValues()['opus']`, Schritt = Ausgangsschritt, `eventId` Pflicht, dazu `reroute` {fromStepId,
toStepId, toStationId, toStationName, reasonCode, reason, toDataCheck, versionId, newStepIds, skippedStepIds, …}). Opus
bricht den Job dabei nicht ab und legt keinen neuen an. Ordo hört nach dem Namen
(`StageEvents::OPUS_REROUTED`, in `StageEvents::NAMES`, ohne Opus-Klassen; `isKnown` false, kein Auslöser) und schreibt je Position nur einen
Protokolleintrag `opus_rerouted` „Umgeleitet von <stationName> nach <toStationName>: <reason>“ (Akteur aus `actor`, wenn
ein Benutzer umgeleitet hat, sonst Automatik); Payload `eventId`, `jobId`, `jobNumber`, `stepId`, `fromStepId`, `toStepId`, `versionId`, Stationen,
`reasonCode`, `reason`, `toDataCheck`, `fromStatusKey`/`toStatusKey`, `newStepIds`, `skippedStepIds`, `actor`, `occurredAt`.
**Kein Stand** aus dem Umleiten: der Stand kommt weiter aus `opus.step.started` an der Zielstation (auch rückwärts), bei
`toDataCheck` von Proba (`proba.artwork.status_changed`). Der technische Positionsstatus bleibt „In Produktion“ (KONZEPT
E28). Doppelte Ereignisse verwirft Ordo über `eventId` (Opus 0.8 bei allen `opus.*`, dieselbe Zustellung = dieselbe
`eventId`), ohne `eventId` (älteres Opus) über gleichen Ausgangs- und Zielschritt. Zeitfolge: Ereignisse derselben
Aktion tragen denselben Zeitpunkt, das nächste stand-setzende Ereignis eines Jobs immer einen späteren – Ordos Regel
„nur strikt älter ist veraltet“ passt dazu. Kennzeichen „verlässt den geplanten Weg“ (`offRoute`): Ordo liest Opus'
`JobStatusProvider` heute nicht, deshalb abgeleitet aus dem Protokoll – mindestens ein `opus_rerouted` an der Position,
bleibt stehen (wie bei Opus); keine neue Spalte. Beispielfälle in `tests/fixtures/opus-0.8`, Snippets
`ld-ordo.events.opus_rerouted` und `ld-ordo.reroute.*` (Kennzeichen, Grund-Codes).

**Sammelversand und Versand interner Positionen (Opus 0.12, sw6-opus main 287ad52; Vectura contract/sendung-intern 08a352d,
sendungen.md §6; KONZEPT E33, Admin-API 1.3, Branch kern/versendet-intern):**
- `opus.step.collect_waiting` (Position wartet an der Versandstation auf die anderen Positionen ihrer Versandgruppe) setzt
  den internen Stand „Wartet auf andere Positionen“ für die gemeldete Position (`lineItemId`).
- `opus.shipment.pickup_ready` (Abholung statt Versand, einmal je Versandgruppe) setzt „Abholbereit“ (kundensichtbar) an
  allen Positionen aus `shipmentGroup.lineItemIds` (dazu `lineItemId`). Beide in `StageEvents::OPUS`, Auslöser ohne
  Schlüssel; für bestehende Kataloge per Migration 1795001500 (nur Fehlendes).
- „Versand fertig“ in Opus meldet Vectura als Sendung mit `origin` `internal`, `externalId` `opus:<groupId>`.
  `InternalShipmentService` (Hörer `InternalShipmentSubscriber` auf `ShipmentStatusEvent`, Priorität -150, also vor dem
  Stand mit -200) schaltet bei `ld_vectura.shipment.shipped` interne Positionen (Ziel `internal`, ohne
  `supplier_order_id`) über `OrderFileService::transition` auf „Versendet“, sobald die Summe der gemeldeten Mengen
  (`lineItems[].quantity`, fehlt sie: die offene Menge; gleiche `eventId` nur einmal) die Positionsmenge erreicht; nur aus
  `released`, `in_production`, `ready_to_ship` (`ship` bzw. `move_shipped`). Jede Meldung protokolliert
  (`shipment_reported`, Automatik), Teilmengen und nicht umschaltbare Status nur dort. Gilt für jede Sendung außer der
  eigenen Übergabe (`ordo:…`), also auch Paketschein oder manuell. Fehler nur ins Log, Vectura läuft weiter.
  **Lieferanten-Positionen in einer Vectura-Sendung (V3, 2026-12-08, Branch `kern/tempo`):** Positionen mit
  Lieferantenbestellung, die in der Sendung stecken (z. B. Ware kam vom Lieferanten in die Lohndruckerei und geht mit eigener
  Sendung zum Kunden), schalten ebenso auf „Komplett versendet“ – aus `supplier_ordered` oder `ready_to_ship`, Aktion `ship`,
  Grund „Vectura: versendet (…), 2 von 2 Stück“; Protokoll `shipment_reported` mit `supplier` true. Ausgenommen: eigene
  Übergaben `ordo:…` und Ersatzsendungen von Reklamationen. Mit LieferLotse `supplier_order_shipped` doppelt nichts: wer
  zuerst kommt, schaltet, der andere findet die Position fertig (`finished` bzw. `SHIP_ALREADY`) und protokolliert nur;
  scheitert der Wechsel, weil sie sich kreuzen, nur Log (info). `not_internal` bleibt für Positionen ohne Lieferantenbestellung
  und ohne Ziel „intern“. Vectura bleibt lose (Ereignis nur über den Klassennamen als String, keine Vectura-Klasse; ohne
  Vectura wird es nie ausgelöst). **Weicht vom Vertrag admin-api.md 3. (1.3/1.5: „umgeschaltet werden weiter nur interne“)
  ab** – Nachtrag im Vertrag durch die Hauptsitzung.
- **Teilversand (KONZEPT E34, Admin-API 1.5, Branch kern/teilversand):** Protokoll und Mengen gelten für jede gemeldete
  Position mit Akte (`decision` `not_internal` für Lieferanten-Positionen und solche ohne Ziel, Status bleibt); `total` höchstens
  die Positionsmenge, `reported`/`excess` mit Hinweis „Mehrmenge gemeldet“. Den Stand zu `ld_vectura.shipment.shipped` setzt
  `InternalShipmentService` je Position über `StageService::apply` (StageSubscriber lässt dieses Ereignis aus): Summe unter
  der Menge → Schlüssel `partial` („Teilweise versendet“, Grund „Teilmenge versendet (opus:…): 1 von 3 Stück“), sonst ohne
  Schlüssel („Versendet“), mit `eventId`, `occurredAt` und Sendungsnummern aus dem Ereignis. Vectura kennt den Schlüssel
  nicht, er braucht dort nichts. Lieferanten-Versandmeldungen (`SupplierReplyService`): Positionen mit Teilmenge bekommen
  „Teilweise versendet“ (Status bleibt). Regel 7 behandelt „Teilweise versendet“ als End-Stand. Migration 1795001600.
- **Lieferanten-Teilmengen zusammengezählt (Frage 24 a, Admin-API 1.6, Branch kern/lieferant-summe):** `SupplierReplyService::ship`
  summiert je Position über alle `supplier_order_shipped` derselben Lieferantenbestellung (`lineItemQuantities`, je `messageId`
  einmal; LieferLotse-Doppelmeldungen fängt schon `ld_ordo_supplier_reply.message_id` ab). Summe ≥ Menge → `ship`, darunter
  „Teilweise versendet“. Die Übergabe an Vectura bleibt je Meldung (Menge dieser Meldung).
- **Paketschein storniert (`ld_vectura.shipment.cancelled`, Befund Vectura 25.12., Bestellung 2610111, Branch
  `kern/paketschein-storno`):** `InternalShipmentSubscriber` gibt das Ereignis an `InternalShipmentService::onCancelled`. Die Menge der
  stornierten Sendung (`shipmentId`) zählt bei jeder Position, die sie im Protokoll `shipment_reported` hatte, nicht mehr mit; steckt
  in den übrigen gültigen Sendungen nicht mehr die ganze Menge, geht eine „Komplett versendete“ Position zurück auf „Versandbereit“
  (`move_ready_to_ship`, auch Lieferanten-Positionen), Stand „Teilweise versendet“ (Rest > 0) bzw. „Übergabe an Versand“, andere
  Positionen verlieren „Abgeschlossen“ (wieder „Komplett versendet“). Statuswechsel und Stand gehen **ohne Flow** hinaus
  (`ordo.position.state_changed`/`stage_changed` mit gleichem Namen und Werten, aber ohne `FlowEventAware`, wie 5.34.14): keine
  Kundenmail. Protokoll `shipment_cancelled` je Position (Sendungsnummer, wer storniert hat bzw. „Automatik“, stornierte und übrige
  Menge, `cancelledShipmentId`). Je Position und Sendung nur einmal (doppelte Ereignisse ohne Wirkung). Unverändert: Rechnung
  (bleibt; beim erneuten Versand keine zweite, `order_fully_shipped` nur einmal je Akte, vorhandene Rechnung wird erkannt),
  Bestellstatus (Ordo setzt ihn nur vorwärts) und Lieferstatus (`order_delivery` zieht Vectura beim Storno selbst zurück).
  Eigene Übergaben (`ordo:…`) und Ersatzsendungen bleiben ausgenommen. Alte Fälle: `bin/console ordo:shipment:resync
  [--order=<Nr.>] [--dry-run]` liest die stornierten Sendungen aus `ShipmentStatusProvider::forOrder` und holt sie wiederholbar nach.

## Statuskatalog: Stand je Position (KONZEPT E25, im Kern umgesetzt 2026-12-03, Branch kern/statuskatalog)

Vertrag: docs/contract/admin-api.md 5.2 (Entitäten, Route, Regeln, Vorbelegung) und Store-API 0.2 (`customerStage`).
Neben dem festen technischen Positionsstatus trägt jede Position einen frei gepflegten **Stand**. Ordo setzt ihn aus
Ereignissen der anderen Plugins, nur nach deren Namen (`StageEvents::NAMES`) und deren Schlüssel; Ordo kennt keine
Klassen von Proba, Opus oder Vectura. Fehlt ein Plugin, entfallen dessen Stände.

| Plugin | Ereignis | Schlüssel (`matchKey`) | Positionen aus |
|---|---|---|---|
| Shopware | `checkout.order.placed`, `state_enter.order_transaction.state.*`, `state_enter.order_delivery.state.*` | – | `getOrderId()` (alle Positionen) |
| Proba | `proba.artwork.status_changed` | `getArtwork()['status']` | `getArtwork()['lineItemId']` |
| Opus (0.6) | `opus.job.*`, `opus.step.*` | `statusKey`; bei `step.blocked`/`unblocked` `blockReasonCode`, bei `job.cancelled` `cancelReasonCode` | `getValues()['opus']['lineItemId']` |
| Vectura (schema 1) | `ld_vectura.shipment.*` und `ShipmentStatusEvent` (`getKey()`) | `reasonCode` | `getPayload()['lineItems'][].orderLineItemId` |
| Ordo | `ordo.order.completed` (kein Ereignis: `ArchiveCompletionSubscriber` nach `ArchiveRetention::updateCompletion`, wenn alle Positionen `PositionState::FINISHED` sind; Priorität -300, also nach dem Stand aus dem Statuswechsel) | – | alle Positionen des Auftrags, stornierte ohne Stand |
| Partnerportal | `ld_partnerportal.reorder.placed` („Nachbestellung“) | – | `getPayload()['lineItemIds']`, leer = ganze Bestellung |
| Ordo | `ordo.position.state_changed` (eigener Statuswechsel) | neuer Status | die Position |

Nur ins Protokoll (kein Stand): `ld_partnerportal.commission.changed`, `ld_partnerportal.order.reference_changed`,
Opus `opus.step.rerouted` (je Position `opus_rerouted`, Abschnitt Opus).

- Doppelte Meldungen: gleiche `eventId` (Vectura) ändert nichts; Meldungen mit `occurredAt` vor dem aktuellen Stand
  (Opus, Vectura) ebenfalls nicht. Opus-Stationsschlüssel ohne eigenen Auslöser landen bei „Produktion“.
- Lesen: `Lohndruckerei\Ordo\Service\PositionStageProvider` (öffentlich, lose mit `on-invalid="null"`): `forLineItem`,
  `forOrder`, `forLineItems`, `forOrders` (bis 25, mit abgeleitetem Bestellstand) und `historyForOrder`; Stand
  `{id, key, name, customerText, area, sort, colorKey, icon, visibility, since, source}`, `visibility` `customer`
  (Vorgabe, nie interne Stände) oder `internal`. `colorKey` ist semantisch (neutral, info, progress, success, warning,
  danger), kein Hex-Wert.
- Ereignis `ordo.position.stage_changed` (Flow Builder, `getValues()['stage']`, mit `key`, `visibility`, `area`,
  `customerText`) nach jeder Änderung des Stands.
- Ereignis `ordo.position.state_changed` (Flow Builder, `getValues()['position']` = `{positionId, lineItemId, orderId,
  from, to, reason, actor}`) nach jedem Wechsel des technischen Status. Opus bricht bei `to = cancelled` den Job ab.
  Es kommt als Letztes, nach Protokoll und Ordos eigenen Folgen (`PositionStateChangedEvent`: Stand, Aufgaben, Senden an
  den Lieferanten, Abschluss). Fehler in Listenern, Flows oder Mails anderer Plugins brechen den gespeicherten Wechsel
  nicht ab, auch nicht in den Ereignissen der Shopware-Zustandsmaschine (`state_enter.*`); Ordo schreibt nur
  `logger->error` mit positionId, Ereignis und Meldung (Testbericht F16, Branch `kern/fremdfehler-abfangen`, 2026-12-04).
- Partnerportal und Kundenkonto: Store-API `GET /store-api/ld-ordo/account/order/{orderId}/progress`, Feld
  `positions[].customerStage` (nur kundensichtbare Stände).
- **Abstimmung mit Opus:** Die vorbelegten Stationsschlüssel `rip_started`, `print_started`, `lamination_started`,
  `cutting_started` und `shipping_ready` sind Vorschläge; sie müssen zu `statusOnStart`/`statusOnFinish` der Stationen passen.
- **Opus-Stände nach dem Zuschnitt (kern/opus-staende, 2026-12-04):** Opus meldet bei `opus.step.started` zusätzlich
  `weeding_started` („Wird entgittert“), `application_tape_started` („Übertragungspapier wird aufgebracht“) und
  `sorting_started` („Wird sortiert“). Vorbelegt als `production_weeding`, `production_application_tape`, `production_sorting`
  im Bereich Produktion nach „Zuschnitt“, **nur intern** (Entscheidung des Benutzers: der Kunde sieht weiter „Zuschnitt“
  bis „Übergabe an Versand“). Bestehende Kataloge per Migration 1795001000: legt nur fehlende Stände und Auslöser an,
  ändert und verschiebt nichts, was der Betrieb angelegt hat (eigener Stand gleichen Namens oder eigener Auslöser für den
  Schlüssel bleibt), in einen leeren Katalog schreibt sie nichts. Snippets `ld-ordo.stages.opusStepStarted.<Schlüssel>`
  (de/en) benennen die Opus-Schlüssel für die Pflege-Seite.

## Reklamationen (F29 a, Vertrag 1.10, 5.7; Branch kern/reklamation)

Ordo führt die Reklamation (`ld_ordo_complaint` mit Positionen `REKLA[n]_<Best.-Nr. - Pos.>`, Status, Historie, Fotos als
private Shopware-Medien im Ordner „Ordo Reklamationen“). Stand der Umsetzung:

| Teil | Stand |
|---|---|
| Datenmodell, Status, Historie, Admin-Routen, Fotos (Migration 1795002100) | Commit 1 |
| Kundendienst `ordo.complaint_customer` (Partnerportal) und Store-API `/store-api/ld-ordo/account/complaint…` (Kundenkonto) | Commit 2 |
| Ereignisse `ordo.complaint.*` (Flow Builder), vier Mails mit aktiven Flows (Migration 1795002110), Aufgaben je Reklamation | Commit 3 |
| lose Aufrufe: LieferLotse `notify`/Ersatzbestellung (ab 0.22.0, `wrong_config`-Text ab 0.22.1), Opus `REKLA_`-Job (0.14), Pecunia `settle` (1.2), Vectura Ersatzsendung/Schaden | Commit 4 |

- **Partnerportal:** ruft `ordo.complaint_customer` lose auf (`on-invalid="null"`), übergibt die Kunden des Firmenkontos als
  `$customerIds`. Uploads gehören dem Konto (alle `$customerIds` zusammen), nicht dem einzelnen Benutzer.
- **Kundenkonto (Storefront):** dieselbe Logik über die Store-API mit dem angemeldeten Kunden; Formular, Liste und Detail
  baut Ordo-Frontend.
- **Ereignisse:** `created`, `state_changed`, `info_requested`, `decided`, `transport_damage` mit den Werten unter
  `getValues()['complaint']`, `replacement_requested`/`replacement_cancelled` unter `['replacement']` (ab Commit 4
  ausgelöst); jedes mit `eventId`. Fehler in Flows brechen die Reklamation nicht ab (nur Log).
- **Mails:** „Ordo: Reklamation eingegangen“, „… – Rückfrage“, „… entschieden“ (Kunde, Empfänger „Standard“) und „Ordo: Neue
  Reklamation“ (Empfänger „Shop-Admin“). Nicht sichtbare Reklamationen geben keine Kunden-Empfänger mit, dann geht keine
  Kundenmail hinaus. Der Beleg aus Pecunia hängt über die `documentId` an (Context-Erweiterung `mail-attachments`).
- **Aufgaben** (Schlüssel `complaint:<id>`): `complaint_review` ab Anlage, Kundenantwort und Wiederöffnen bis zur
  Entscheidung; `complaint_supplier_answer` nach der Mängelrüge, bis alle Lieferanten geantwortet haben; Abschließen
  (auch „abgelehnt“) erledigt alle. `complaint_execute` (etwas ist von Hand zu tun) und `complaint_refund_open`
  (Erstattung noch nicht durchgeführt, Bereich `chef`) kommen aus der Ausführung.

### Ausführung (Commit 4, `ComplaintExecutionService`)
Alle Aufrufe an andere Plugins laufen über Dienst-IDs mit `on-invalid="null"` und `method_exists`; Ereignisse der
anderen Plugins hört `ComplaintSubscriber` nur über Namen bzw. Klassennamen als String. Fehlt ein Plugin, wird der
Schritt zur Aufgabe `complaint_execute` (von Hand), die Reklamation läuft weiter.

| Schritt | Route / Auslöser | Ablauf |
|---|---|---|
| Mängelrüge | `POST …/complaint/{id}/notify-supplier` (`mode` `send`/`manual`, `note`, `mediaIds`) | `send`: LieferLotse `SupplierComplaintService::notify` (Text = Beschreibung + Notiz, Fotos zusammen höchstens 15 MB). Erfolg → `supplier_notified` mit Empfängern/Betreff/Anhängen; `manualTask` → Aufgabe, Status bleibt; Fehler → Aufgabe und 400; interner Lieferant → 400. |
| Neuproduktion | `decide` mit `reproduction` und `startReplacement` (oder Einstellung „Ersatz automatisch“), sonst `POST …/complaint/{id}/replacement` | je Position `replacement` am Datensatz und `ordo.complaint.replacement_requested`; intern → Opus legt den `REKLA_`-Job an (ohne Opus: von Hand), Lieferant → Ersatzbestellung über LieferLotse (Nummer `-<n>`, `complaintReference`, nur Reklamationsmenge). Status → `executing`. |
| Rücknahme | andere Entscheidung nach Wiederöffnen, Abschließen mit offenem Ersatz | `ordo.complaint.replacement_cancelled`; Ersatzbestellungen beim Lieferanten → Aufgabe „stornieren“. |
| Fortschritt | `opus.job.created` (verknüpft `jobId`/`jobNumber`), `opus.job.cancelled` (Aufgabe), Vectura-Sendung mit `complaintId`, Versandmeldung der Ersatzbestellung | Versand je Position in `replacement.shippedAt`; alles versendet → `replacement_shipped_at`, Abschluss `resolved`. |
| Regulierung | `decide` mit `credit_full`/`price_reduction`, erneut `POST …/complaint/{id}/settle` | Pecunia `ComplaintSettlementService::settle` (Prozent vor Betrag); Ergebnis in `settlement` (idempotent, Pecunia meldet `pecunia.complaint.settled` schon während `settle`). Entscheidungsmail mit Beleg (`documentId`). Erstattung offen → `complaint_refund_open` mit `data.releaseRoute` `ld.pecunia.settlement` und `data.releaseUrl` `#/ld/pecunia/settlement?state=pending|failed&complaint=<Nummer>` (Seite ab Pecunia 0.8.0; die Administration verlinkt nur, wenn `$router.resolve` die Route kennt), `pecunia.refund.completed` → `resolved`. Ohne Pecunia oder bei Fehler: bleibt `decided`, Aufgabe. Die Zahlungsaufforderung erneuert sich über `order.written` von selbst. |
| Transportschaden | Anlage mit `transport_damage`, `ld_vectura.damage.reported` | Sendungen der Positionen aus Vectura `ShipmentStatusProvider::forOrder` (ohne stornierte); Schadensmeldungen in `damage_reports` (doppelte `eventId` einmal). |

**Regel 7:** Ersatzjobs (`REKLA_`) und Ersatzsendungen (mit `complaintId`) ändern nie Stand oder Status der
Originalposition; `StageEvents` und `InternalShipmentService` überspringen sie, die Lieferantenbestellung der Reklamation
übernimmt keine Referenzen.

## Seitenleiste „Auftrag“ für Proba, Opus und Vectura (Vertrag 1.20, vom Benutzer freigegeben 2026-12-12)

Bedienung Runde 2, A2/A3 (`fragenkatalog/KOORDINATION-BEDIENUNG-2.md`): Ordo liefert den global registrierten
Admin-Baustein `lo-order-panel` (Props `order-id` = Shopware `order.id`, `line-item-id` = Shopware `order_line_item.id`,
optional; Event `changed`). Er zeigt Kundenstand, Status der Position, Notizen (lesen und anlegen), Anhalten/Fortsetzen,
die letzten Protokolleinträge und „In Ordo öffnen“, jeweils nur mit dem passenden Recht (Server prüft). Einzelheiten in
`contract/admin-api.md` 5.11, Muster in `ld-admin-design/DESIGN.md` 7.17.

| Plugin | bindet ein in | mit |
|---|---|---|
| Proba | Akte des Prüf-Arbeitsplatzes, Slot `side` | `order-id`, `line-item-id` |
| Opus | Laufzettel/Job-Akte, Slot `side` | `order-id`, `line-item-id` |
| Vectura | Versand-Arbeitsplatz, je Bestellung aufklappbar (b93a239) | `order-id` |

Lose Kopplung: Das einbindende Plugin prüft `Shopware.Component.getComponentRegistry().has('lo-order-panel')` und zeigt
sonst nichts. Ist der Fach-Arbeitsplatz registriert, blendet Ordo seine Bereiche `artwork`, `production` bzw. `shipping`
aus (5.11.3); ohne das Plugin erscheinen sie wieder.

Rechte (Entscheidung des Benutzers 12.12.): Die Rollen von Datenprüfung, Produktion und Versand behalten ihr
Ordo-Bereichsrecht (`ld_ordo.artwork`, `production`, `shipping`) und dürfen in der Seitenleiste Notizen schreiben und
anhalten/fortsetzen; Rollenvorschlag in `contract/admin-api.md` 5.11.4.

## Stationen und Arbeitsplätze (Vertrag 1.21, vom Benutzer freigegeben 2026-12-13, KONZEPT-STATIONEN Fassung 2, Stufe 1)

Ordo verwaltet Stationen, Arbeitsplätze und ihre Rollen (`contract/admin-api.md` 5.12); die Fach-Plugins liefern Stationstypen.
Kopplung nur über das Server-Ereignis **`ordo.station_types.collect`** (auf den Namen hören, `addType`, `addOffer`,
`addListWorkspace` mit einfachen Arrays, keine Ordo-Klasse) und im Browser über Admin-Design 4.0 (`registerStationType`). Fremde IDs
(Opus-Station, Lieferant) stehen nur in `config` der Station, ohne Fremdschlüssel.

| Plugin | Stufe 1 (ohne eigenen Code) | später selbst |
|---|---|---|
| Proba, Vectura, Pecunia | jeder `entries`-Eintrag ist ein Typ „Liste“ `list:<route>/<eintrag>`; Ordo meldet ihre Route | eigene Typen (z. B. Prüfen mit Filter, P3) |
| Opus | Ordo meldet übergangsweise `opus.station` (`config.opusStationIds`) und schlägt neue Maschinen vor (A2) | Opus meldet `opus.station` selbst (Server und Browser); Ordos Übergang tritt dann zurück |
| LieferLotse | – | Daten für Ordos Typen Lieferant/INTERN/Bestellen (Stufe 2) |

Ohne Ordo oder ohne eingerichtete Ordo-Arbeitsplätze laufen alle Plugins wie heute (`registerWorkspace` 3.0).

### Stufe 2 „Eine Akte, ein Weg, gleiche Knöpfe“ (Vertrag 1.22, vom Benutzer freigegeben 2026-12-13, `contract/admin-api.md` 5.13)
Kopplung wieder nur über Namen: Ordo setzt den **Auftragsweg** je Position aus Abschnitten zusammen (`service`, `artwork`, `sourcing`,
`production`, `shipping`); die Fach-Plugins füllen ihren Abschnitt über das Server-Ereignis **`ordo.position_path.collect`**
(`addSteps`) und führen Aktionen an ihren Schritten über **`ordo.position_path.execute`** aus (`handled`/`fail`). Ordo prüft Regeln und
Rechte, protokolliert und meldet `ordo.position.path_action`, `path_left`, `step_skipped`, `path_returned`. In die Datenprüfung nur als
Anfrage: `ordo.artwork.request` → Proba antwortet `proba.artwork.request_decided`. Anhalten/Fortsetzen: Opus blockiert bzw. gibt frei
auf `ordo.position.state_changed` (`on_hold`), nie abbrechen (F3 a). Wareneingang: `ordo.position.goods_received` (`next`
`production`/`shipping`) → Opus legt den Job an. Ohne ein Fach-Plugin setzt Ordo dessen Abschnitt aus dem eigenen Status zusammen.

**Umsetzung in Ordo (Branch `arbeitsplatz/stationen-2`):**
- Server: `src/Core/Ordo/Path/` (`PathRules` rein und getestet, `PathService`, `StationQueueService`, `PathSubscriber`, Routen in
  `Api/PathController`), Bestellstatus über `Subscriber/OrderStateSubscriber` (Einstellung `ordoControlsOrderState`, Vorgabe an), Migration
  1795002800 (`offPath`, `offPathInfo`, `goodsIn`, `stockCheck`; Aufgaben mit `workspaceId`, `assignedUserId`, `offerId`).
- Administration: `lo-order-path` (Weg, Knöpfe, Dialog für Zurück/Verschieben/Problem, Wiedervorlage, Protokoll aller Stationen) steckt in
  `lo-order-panel`; die Bestellansicht (`sw-order-detail`) zeigt das Panel als rechte Spalte und sperrt Bestell- und Lieferstatus
  („Den Status führt Ordo“, Shop-Admin: „Trotzdem ändern“ mit Grund). Ordo-Stationstypen im Browser mit der Liste `ld.ordo.station.queue`
  (`/ordo-station/:stationId`), Zähler aus einer Anfrage `stations/counts`.
- Fachaktionen fremder Schritte (`kind: specific`) führt die Akte über `registerStationType … actions` des Eigentümers aus; fehlt sie,
  weist die Akte auf dessen Station hin.

### Stufe 3 „Rechte“ (Vertrag 1.23, vom Benutzer freigegeben 2026-12-13, `contract/admin-api.md` 5.14; abgestimmt mit Proba und Pecunia 13.12.)
Ordo setzt die **Alltagsrechte** aus den Arbeitsplätzen einer Rolle. Das gilt nur für Rollen „von Ordo verwaltet“ (`ld_ordo_role`, Häkchen
„Rolle von Hand pflegen“), und Ordo ersetzt dort nur seinen eigenen Teil.

Woher die Rechte kommen:
- Jede Station bringt `view`/`edit`/`levels` mit: angemeldete Typen über `addType`, Stationen „Liste“ über **`addListPrivileges`** am Ereignis
  `ordo.station_types.collect`. Bis ein Plugin selbst meldet, gelten Ordos Vorgaben (`OrdoStationTypesSubscriber::LIST_PRIVILEGES`).
- **Proba:** Bearbeiten = `ld_proba.editor`, Zusatzstufe „Übergeben“ = `ld_proba.release` nur an Prüfen und Ausgang, Archiv nur lesend.
- **Pecunia** (Rechte je Funktion 1.0, freigegeben): Ansehen = `ld_pecunia.viewer`, Bearbeiten = `ld_pecunia.handover`; keine Zusatzstufen.
  `payment`, `dunning`, `setup_flow`, `account`, `export`, `invoice_check` vergibt der Einrichter von Hand.

Nie automatisch:
- `*.admin`, `*.purchase`, `ld_ordo.setup`, `ld_pecunia.refund`, `ld_pecunia.setup_flow`, `ld_pecunia.editor`, `ld_ordo.payment_release`,
  Pecunias Funktionsrechte `payment`, `dunning`, `account`, `export`, `invoice_check` (nur von Hand);
- schreibende Rechte auf Benutzer, Rollen und Einstellungen.

**`ld_ordo.setup`** bündelt die `*.admin` der Plugins.

Die Auflösung der Schlüssel in Entity-Rechte schickt die Einrichtung mit (`roles/apply`, Shopwares Rechtedienst). Abgelaufene Vertretungen
nimmt die Aufgabe `ld_ordo.role_expiry` stündlich zurück. Code: `src/Core/Ordo/Rights/` (`RightsRules` rein und getestet,
`RoleRightsService`).

### Stufe 4 „Versand und Zahlungsalltag“ (Vertrag 1.24, vom Benutzer freigegeben 2026-12-13, `contract/admin-api.md` 5.15; Abstimmung mit Vectura, Opus, Pecunia)
Entscheidung des Benutzers 13.12.: **eine Rechnung am Ende**, wenn alles versendet ist; keine Teilrechnungen.

- **Zahlungstor:** Online und Rechnungskauf laufen automatisch, Vorkasse wartet. „Freigabe auf Nachweis“ (`ld_ordo.payment_release`, nie
  automatisch) braucht einen Beleg (Upload in den privaten Medienordner „Ordo Zahlungsnachweise“), öffnet das Tor sofort und zeigt
  „Nachweis, unbestätigt“. Bestätigen/Ablehnen: Buchhaltung (`ld_pecunia.payment`) oder Chef; ohne Pecunia `ld_ordo.payment_release`.
  Geht die Zahlung auf anderem Weg auf `paid`, bestätigt Ordo selbst. Frist `paymentProofConfirmDays` (Aufgabe `ld_ordo.payment_proof_check`).
- **Teillieferung:** Kundenservice wählt versandbereite Positionen, Grund Pflicht, Versandkosten `none|customer`. Bei `customer` ändert Ordo
  die Bestellung **nicht** (Mensura-Preise), sondern legt die Aufgabe `partial_delivery_charge` an. Logistik ohne Recht fragt an
  (`partial_delivery_request`). Vectura gibt auf `ordo.order.partial_delivery_released` den Paketschein frei.
- **Rechnung am Ende:** Sind alle Positionen `shipped`, erstellt Ordo genau eine Rechnung (Typ `invoiceDocumentType`, nur wenn noch keine
  da ist), schreibt `order_fully_shipped` und löst `ordo.order.fully_shipped` aus; der Flow „Ordo: Rechnung nach der letzten Sendung“
  verschickt sie. Fehler → Aufgabe `invoice_failed`.
- **Lieferstatus ohne Vectura:** Ordo setzt `ship_partially`/`ship`. Mit Vectura bleibt der Lieferstatus bei Vectura.
- **Lesedienst** `ordo.shipping_overview::forOrders` für Vecturas Ausgangskorb; **Sammelhinweis** nur als Vorschlag.
- **Übergabekorb** Kundenservice → Buchhaltung (`ld_pecunia.handover`), Station `ordo.handover`, Aufgabe `accounting_handover` im Bereich
  `accounting` (nur Chef oder Pecunia-Rechte).
- **Stationen:** `ordo.payment_proof`, `ordo.handover`, `ordo.partial_delivery`; Stationslisten mit `dueDate` und `sort=dueDate`.
- **Akte:** Karte „Zahlung und Versand“ (`lo-order-dispatch`) in der Seitenleiste; Statusauswahl der Bestellung bei Ordo-Sperre ausgegraut.
- Code: `src/Core/Ordo/Shipping/` (`ShippingRules` rein und getestet), `PaymentGateService` (Nachweis), Migration 1795003000.

### Stufe 5 „Startseiten, Statistik, Akte im Rahmen“ (Vertrag 1.25, Freigabe durch Umgebung (Regel 13.12.) 2026-12-13, `contract/admin-api.md` 5.16; Abstimmung mit Admin-Design, Proba, Opus, Vectura, Pecunia, Mensura)
- **Startseiten:** `GET /home?workspaceId=` sammelt Kacheln aller Plugins über das Ereignis `ordo.home_tiles.collect` (ohne Ordo-Klasse, wie
  `ordo.station_types.collect`); Rollengruppen chef/service/artwork/production/logistics/accounting aus den Stationen der Startseite.
  **Ab 1.32 (5.20, §11.11): Widget-Startseite** aus demselben Ereignis: Plugins melden Widgets mit `addWidget` (Name, Kurztext, Bereich,
  Größe S/M/L, Einstellungen Zeitraum/Station/nur meine) und rechnen nur, was `wants()` verlangt; reine `addTile`-Plugins erscheinen ohne
  Änderung. Fehlende ★-Widgets der Partner: `fragenkatalog/UEBERGABE-WIDGETS.md`.
  Ordo liefert Umsatz, Bestellungen und Warenkörbe heute, Überfälliges, Reklamationen, Weg verlassen, Fälliges, Deadlines, Sammelhinweise,
  Übergaben. Partner hängen ihre Kacheln in eigenen Sitzungen an. Admin-Design zeigt sie über `homeEndpoint` (Vorlage 4.2).
- **Chef-Statistik** (`ld.ordo.statistics`, Stationstyp `ordo.statistics`, Recht `ld_ordo.chef`): Umsatz, Liegezeiten je Stand aus
  `stage_changed`, Weg verlassen (`path_left`), Reklamationen; Zeitraum höchstens 366 Tage.
- **Nachkalkulation (E3, erster Teil):** Plan = Mensura-Schnappschuss `purchase_total`, Ist = Vectura `vectura.shipping_costs` (lose, optional)
  und Nachproduktion aus Reklamationen; nur mit EK-Recht (`OrdoAcl::canSeePurchase`), sonst 403. Kostensatz je Station nur gespeichert.
- **Kontakt (E17):** `lo-contact-buttons` öffnet Outlook (`mailto:`, Betreff „Bestellung N – Pos. X“, drei Textbausteine) und Starface (`tel:`);
  Shopware verschickt nichts, Ordo protokolliert `contact_mail`/`contact_call`. In der Akte auf `ldd-contact` (ab 4.2).
- **Akte im Rahmen:** `registerFramedRoute('sw.order.detail', keepTabs: Positionen, Details, Belege)` ab Vorlage 4.2; volle Ansicht nur mit
  `fullBackend` aus `stations/mine` (Shop-Admin, `ld_ordo.chef`).
- **Reste Stufe 4:** `stepLabel` in der Sprache des Admin-Benutzers; Mahnhinweis bei neuer Bestellung über `pecunia.customer_dunning`
  (`high` oder `invoiceBlocked`, Aufgabe `customer_dunning_hint`, keine Sperre).
- Code: `src/Core/Ordo/Insight/` (`ContactRules`, `CostingRules`, `StatisticsRules` rein und getestet), Admin `module/ld-ordo-insight/`.

### Welle 1 „Korrekturen vor dem Neuaufbau“ (Vertrag 1.27, Entwurf 2026-12-14, `contract/admin-api.md` 5.18)
- **Zahlung:** „Als bezahlt markieren“ nur Chef oder Buchhaltung (`ld_pecunia.payment`), Bruch vom Benutzer freigegeben 14.12.; eine
  Zahlstatus-Zuordnung (5.3.1) für Ordo, Pecunia und Partnerportal; Teilzahlung öffnet das Tor nicht und wird beim Nachweis nicht überschrieben.
- **Rahmen:** Chefin startet im Leitstand (`fullBackend` unverändert); Einrichtung nur `ld_ordo.setup`; Stationslisten im Arbeitsplatz-Rahmen; „Akte öffnen“ = Ordo-Akte.
- **Rechnung am Ende:** `invoice/retry`, Aufgabe `invoice_failed` schließt bei neuer Rechnung automatisch.
- **Startseiten:** Wareneingang und Teillieferungen = Logistik; Gesamt-Startseite des Chefs nur Chef-Kacheln.

### Stufe 6 „Kundenservice“ (Vertrag 1.26, Entwurf 2026-12-14, `contract/admin-api.md` 5.17; Abstimmung mit Pecunia, Vectura, Proba, Partnerportal, Theme, Admin-Design)
- **Angebote (E6):** Station `ordo.offers_open` „Angebote offen / nachfassen“, Wiedervorlage über `follow-up` mit `offerId` (optional automatisch,
  `offerFollowUpDays`), Status `closed` mit Grund, Angebot → Auftrag als Chip in der Akte. PDF bleibt in Ordo, Mensura liefert nur Preise.
- **Textbausteine (E17):** `ld_ordo_text_template`, pflegbar unter `ld_ordo.setup`, Platzhalter (Anrede, Bestell-/Positionsnummer, Kunde,
  Angebot, Mitarbeiter); `lo-contact-buttons` für Akte, Angebot, Anfrage, Reklamation, Retoure. Shopware verschickt weiter nur Routine-Mails.
- **Datenservice nachberechnen (E20):** nur von Hand mit dokumentierter Absprache, Recht `ld_ordo.charge`; Pecunia `OrderChargeService::charge`
  legt die Position vor der Rechnung an (eine Rechnung am Ende); optional Vorschlag aus Proba `proba.artwork.data_service_suggested`.
- **Retouren (E14):** `ld_ordo_return` (`RT-{n}`) an der Akte; Rücksendeschein und Eingang über Vectura (`vectura.return_label`,
  `vectura.return.received`), Gutschrift/Erstattung über Pecunia `settle` (`caseType` `return`). Ohne Partner: von Hand.
- **Kundenanfragen (E21):** `ld_ordo_inquiry` (`AF-{n}`) als Aufgabe `customer_inquiry`; Dienst `ordo.inquiry_customer` (Partnerportal),
  Store-API 0.4 und Seitenerweiterung `ldOrdoInquiry` (Theme); Selbstbedienungs-Hinweise, Telefon und persönliche Antwort immer sichtbar.

## Arbeitstage-Kalender für alle (Vertrag 1.29, `contract/admin-api.md` 5.19, Entwurf 2026-12-15; Entscheidung des Benutzers 15.12.)

Ordo ist Eigentümer des einen Kalenders; alle anderen lesen über den Dienst `ordo.work_calendar` (`has()` prüfen, nur die Methoden aus 5.19.2).

| Leser | fragt | Rückfall ohne Ordo |
|---|---|---|
| Mensura | Lieferzeit `production`/`shipping`, Datenschluss `orders` (`calendarSource` „ordo“, Mensura-Vertrag `contract/datenschluss`) | Wochenende + gesetzliche Feiertage |
| Pecunia | Zahlungsfristen, Mahnungen `work` | dto. (bisher Bayern/Nürnberg) |
| Proba | Erinnerungen `work` | dto. |
| Vectura | Versandtag `shipping`, Zustellung `delivery` je Dienstleister, Produktion `production` | eigener Quellen-Kalender wie bisher |
| Partnerportal | Annahmeschluss `orders`, Wunschtermin `delivery` | dto. |
| Admin-Design | Kalender-Overlay im Kopf (§11.12): `GET /calendar/days` | nur Datum, ohne Feiertage |

Umstellung je Plugin mit Datei und Zeile: `fragenkatalog/UEBERGABE-KALENDER.md`. Uhrzeiten (Datenschluss, Versandschluss) bleiben bei Mensura und Vectura.

## „Verschieben“ (Vertrag 1.52, Entwurf 2026-12-25, `contract/admin-api.md` 5.34)
Ein Knopf „Verschieben“ an der Position, auch ohne `ld_ordo_position:update` (Recht `ld_ordo.move`, Quelle muss bearbeitbar sein). Ziele je
Arbeitsplatz stehen als Daten in `ld_ordo_move_rule` (Raster „Von × Nach“), Gründe in `ld_ordo_move_reason`, jede Verschiebung in `ld_ordo_move`.
Ordo führt über die vorhandenen Ereignisse aus: `ordo.position_path.execute` mit `move`/`back` (selber Abschnitt, Eigentümer des aktuellen
Schritts) bzw. neu `relocate` (Eigentümer der **Zielstation**, auch Datenprüfung und Rückgängig mit `getUndoOfMoveId()`); danach
`ordo.position.moved` nur zur Information. Partner melden zusätzlich: Schritt-Feld `alternatives`, `blockTarget`/`warnTarget`/
`setStationSection` in `ordo.position_path.collect`; `section`, `acceptsMove`, `addRelocator`, `addStartEvents`, `addCustomerEvents` in
`ordo.station_types.collect`. `ordo.station_access` hat `stationsWithWorkspace()`.

**Umsetzung in Ordo, Etappe 1 (Branch `kern/verschieben`):** `src/Core/Ordo/Move/` (`MoveRules` rein und getestet, `MoveDefaults` für die
Vorgaben der Migration, `MoveService`, `MoveSetupService`, `MoveInfoService` für `moveIn`, Routen in `Api/MoveController`), Migration
1795004790, Flow-Ereignis `PositionMovedEvent`, Aufgabentyp `moved`.

**Etappe 2:**
- `started`/`closed` (`MoveStateService`): Aktionen am Weg und Statuswechsel durch einen Menschen (`MoveSubscriber`), Ereignisse aus
  `addStartEvents` (`MoveEventListener` meldet die Namen zur Laufzeit beim Dispatcher an, Namen eine Stunde in `cache.object`); `forward`,
  erledigte Aufgabe `moved`, jeder Statuswechsel der Position (auch Freigabe durch Proba), `opus.step.ready` und `proba.artwork.status_changed` an einer anderen Station (Prüfung über den Weg) schließen. Was während einer Verschiebung
  geschieht (`MoveExecution`), zählt nie.
- Kundenstand einfrieren (5.34.14, `FreezeRules`, `CustomerFreezeService`): `customerFreeze` an der Position; Store-API (`CustomerProgressLoader`),
  Kundensicht von `PositionStageProvider`, Kundenstand (`StageService`) und Shopware-Bestellstatus rechnen damit. `ordo.position.state_changed`
  kommt dann als `PositionStateInternalEvent` (gleicher Name, gleiche Werte plus `moveId`, `customerFrozen`, **ohne** `FlowEventAware`).
  Ende: Regelweg erreicht den eingefrorenen Status, Ereignis aus `addCustomerEvents`, Storno/Versand, Rückgängig; Protokoll `customer_freeze_ended`.
- Rechte (5.34.9): `ld_ordo.move` für jede verwaltete Rolle mit Bearbeiten, `ld_opus.route` mit `ld_opus.worker`, `ld_opus.route_all` mit
  `ld_ordo.chef` (nur mit Opus); nach Install/Update/Aktivieren eines Plugins nachgetragen (`RoleRightsService::grantDerivedKeys`).
- Station abschalten mit Verlegen (5.34.11, `StationRelocateService`): Typ mit Relocator → `ordo.station.relocate` (`StationRelocateEvent`),
  sonst je Position verschieben (Grund „Station abgeschaltet“, Migration 1795004800).
- Lesedienst `ordo.move_info` (`MoveInfoService`): `forPositions()`, `forLineItems()`, `forStation()`, optional mit Kontext (sonst ohne Knöpfe). Ab 1.53.6 je Position `canMove` (bool, nur mit Kontext eines Admin-Benutzers true möglich) und in `moveIn` `toStationId`, `toStationName`, `returnOfMoveId` (admin-api.md 5.34.4/5.34.9).
- `moveIn` an den Aufgaben `moved`/`returned` (Runtime-Feld, `TaskMoveInSubscriber`), `customerFreeze` je Position in `GET /order/{id}/path`.

## „Abweichung von der Bestellung“ (Vertrag 1.53, Entwurf 2026-12-25, `contract/admin-api.md` 5.35)

Code in `src/Core/Ordo/Deviation/`; reine Regeln in `DeviationRules` (Tests `tests/Backend/DeviationRulesTest.php`).
- **Opus → Ordo:** `opus.order.deviation_changed` (Opus 0.31 §5a), nur über den Namen (`DeviationSubscriber`), Werte aus `getValues()`
  (unter `opus` oder direkt). `DeviationService::onChanged` gleicht je Job den vollen Stand ab: neue Keys anlegen, geänderter Ist-Wert
  (Entscheidung fällt weg, außer `surcharge`), fehlende Keys und `clearedKeys` → `withdrawn` (offene Aufgabe erledigt). `revision` ≤
  gespeicherter oder gleiche `eventId` ändert nichts. `lineItemId` wird auf die Bestellposition oberster Ebene hochgeführt; ohne
  Ordo-Position wird die Meldung übergangen (Log). Tabelle `ld_ordo_deviation` (Migration 1795004850), Merker `text_edited`.
- **Aufgabe** `deviation` (Bereich `service`, Arbeitsplatz mit Station `list:ld.ordo.workspace/service`, `sourceRef` = Abweichung);
  Protokoll `deviation_reported`, `deviation_changed` (auch „hinfällig“), `deviation_decided`.
- **Routen:** `GET /order/{id}/deviations[?all=1]` (zusätzlich `invoiceExists`), `POST /deviation/{id}/decide` (`ld_ordo.service`,
  `ld_ordo.editor` oder `ld_ordo.chef`; `surcharge` → 400 `LD_ORDO__DEVIATION_USE_CHARGE`; gesperrt → 400 `LD_ORDO__DEVIATION_LOCKED`),
  `POST /order/{id}/charge` mit `deviationId` (Art `deviation`; bei `charged` → `surcharge` + `chargeId`).
- **Kennzeichen** `deviation` `{count, open}` bzw. null an `GET /station/{id}/positions` und je Position in `GET /order/{id}/path`.
- **Flow-Ereignis** `ordo.order_deviation.decided` (`OrderDeviationDecidedEvent`, `getValues()['deviation']`), ohne Empfänger.
- **Pecunia:** Lesedienst **`ordo.deviation_info`** (`DeviationInfoService::forOrder(string $orderId)`), öffentlich, wirft nie; liefert die
  zu druckenden Hinweise `{deviationId, lineItemId, positionNumber, customerText, decision, chargeId}` in Positionsreihenfolge.

## Belegte Namen

| Plugin | Admin-Präfix | Tabellen | ACL | Migrationen ab |
|---|---|---|---|---|
| LieferLotse | `ld-` | `ld_supplier*` | `ld_supplier` | 1794004200 |
| Mensura | `lm-` | `ld_mensura_*` | `ld_mensura` | 1794120000 |
| Vectura | `lv-` | `ld_vectura_*` | `ld_vectura` | 1796083200 |
| **Ordo** | `lo-` | `ld_ordo_*` | `ld_ordo` | **1795000000** |
| **Proba** | `lp-` | `ld_proba_*` | `ld_proba` | **1795500000** |
| **Opus** | `lu-` | `ld_opus_*` | `ld_opus` | **1796000000** |
| Partnerportal | `ld-pp-` | `ld_partnerportal_*` | – | 1797000000 |
| **Pecunia** | `lz-` | `ld_pecunia_*` | `ld_pecunia` | **1797500000** |

Flow-Ereignisse: `ordo.*`, `proba.*`, `opus.*`, `pecunia.*`.
