# Vertrag Kern ↔ Arbeitsplatz (Ordo, Admin-API)

Hier beschreibt der **Kern**, was der **Arbeitsplatz** (Vollbild-Oberfläche unter `/ordo/:area`) nutzen darf:
Admin-Routen, Entities über die DAL, Kern-Komponenten und Konstanten. Änderungen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann umsetzen. Nur erweitern, nie brechen (DESIGN der Familie: ../INTEGRATION.md).

Stand: 2026-12-27 · **1.53.9** (nur ergänzt, 5.34.4): `moveIn` trägt `kind` (`move`|`fetch`), damit das Kennzeichen bei „Zu mir holen“ „geholt durch <Name>“ sagen kann · **1.53.8** (nur ergänzt, Freigabe Umgebung 25.12., 5.20): Startseite frei anordnen – Layout und Vorlage tragen `arrangement` (`grouped`|`free`, fehlt = `grouped`), `GET /widgets` liefert es, `POST /widgets/layout` und `/widgets/template` nehmen es optional an und antworten mit `{widgets, arrangement}`; `ordo.my_day` trägt `movable: true` (fehlt es: bei `grouped` unter `ordo.now`, bei `free` am Ende) · **1.53.7** (nur ergänzt, Freigabe Umgebung 25.12., 5.34.15): Werkzeugkasten – `moveButton {mode move|fetch|none, text, reason}` und `returnButton {enabled, text, reason, target}` je Position in actions, `ordo.move_info` und Ordos Listen; „Zu mir holen“ mit `fetchScope` je Arbeitsplatz (none/visited/any); `POST /position/{id}/return`; `moveOut` in move_info; feste Wörter · **1.53.6** (nur ergänzt, Freigabe Umgebung 25.12., 5.34.4/5.34.5/5.34.6/5.34.8a/5.34.9): `move-targets` schneller (Zähler `waiting` je Anfrage einmal und bis 20 s je Benutzer zwischengespeichert, Akten je Bestellung einmal); Lesedienst `ordo.move_info` liefert je Position `canMove` (bool); `moveIn` zusätzlich mit `toStationId`, `toStationName`, `returnOfMoveId`; Hinweis am Ziel der Datenprüfung mit Stationsnamen und nur aus Produktion bzw. Versand (de/en); neue Sperre `production_done` für Produktions-Ziele nach abgeschlossener Produktion, je Arbeitsplatz eine Zeile direkt; „Zurück an Absender“ an eine Ursprungsstation, die nichts annimmt, stellt den Stand von davor wieder her (Ausführung `restore`); `ld_vectura.shipment.cancelled` (Paketschein storniert): Die Menge der stornierten Sendung zählt nicht mehr; reicht der Rest in gültigen Sendungen nicht, geht eine „Komplett versendete“ Position ohne Flow (keine Kundenmail) zurück auf „Versandbereit“ (Stand „Teilweise versendet“ bzw. „Übergabe an Versand“), Protokoll `shipment_cancelled`; Rechnung bleibt (keine zweite beim erneuten Versand), Lieferstatus zieht Vectura zurück; alte Fälle mit `ordo:shipment:resync` · **1.53.5** (nur ergänzt, Freigabe Umgebung ausstehend, 5.13): `GET /order/{ordoOrderId}/actions` liefert je Position zusätzlich `canMove` (bool), damit „Verschieben“ nur erscheint, wenn `move-targets` eine Quelle fände · **1.53.4** (nur ergänzt, Freigabe Umgebung 25.12., 5.34.3): Vorgabe-Gründe je Arbeitsplatz; Migration 1795004860 ordnet unveränderte Vorgabe-Gründe den Arbeitsplätzen zu und legt sechs weitere an · **1.53.3** (nur ergänzt, Freigabe Umgebung 25.12., 5.34.8a): `move-targets` ohne Lieferanten-Stationen (Umleiten), neues Feld `more` je Ziel für „Weitere Ziele“; Einzelne Aufgaben einer Reklamation (`complaint_execute`, `complaint_refund_open`) tragen ihren Text in `data.message`; bei `opus.step.problem_reported` (auch Rückgabe eines Ersatz-Jobs) und `opus.job.cancelled` steht der Grund bzw. Problemtext zusätzlich in `data.text` (5.7.11) · **1.53.2** (nur ergänzt, Umgebung 25.12., 5.12.3/5.34.11): Listen ohne Leer-Prüfung abschaltbar, außer sie verwaisen dadurch Positionen (400); beim Verlegen nur Ziele, die annehmen, mit Abschnitt und Arbeitsplatz · **1.53.1** (nur ergänzt, Shop-Test und Proba-Test 25.12., 5.34.8a/5.34.10): an den Eigentümer gehen `getReason()` nur als „Grund – Text“ und `getTargetStation()`/`getFromStation()` mit `workspaceName`; Stationen vom Typ „Liste“ eines anderen Plugins nehmen nur an, wenn das Plugin sie mit `addMoveLists` meldet; der Grund „Station abgeschaltet“ steht nur beim Abschalten zur Wahl; „Lieferant wechseln“ (`reroute`, `assign`, `cancel-redirect`) nur Kundenservice und Chef, auch ohne Bearbeiten am Schritt und bei Halt aus einer Verschiebung, ohne das Einfrieren zu beenden; `fromStationId` bei `level = order` · **1.53** (Entwurf, nur ergänzt, Benutzer 25.12., 5.35): „Abweichung von der Bestellung“ – Opus meldet sie (`opus.order.deviation_changed`, voller Stand je Job), der Auftrag läuft weiter, der Kundenservice entscheidet Hinweis (Vorgabe, auch ohne Entscheidung), Nachberechnung (vorhandene Funktion, vorbelegt) oder stillschweigend; Pecunia liest den Hinweis für Rechnung und Lieferschein über den Lesedienst `ordo.deviation_info`. 1.52 („Verschieben“) läuft getrennt auf `contract/verschieben`. · **1.52** (Proba-Punkte a–g und `orderIds` bei `level: order` eingearbeitet; Entwurf, nur ergänzt bis auf P1 c, Benutzer 25.12. „Alles bauen“, 5.34): „Verschieben“ – Ziele je Arbeitsplatz als Daten (`ld_ordo_move_rule`), pflegbare Gründe, Verschiebung als Datensatz mit Rückgängig und „Zurück an Absender“, Recht `ld_ordo.move` ohne `ld_ordo_position:update`, Sicherungen mit Grund, Station mit Arbeit abschalten, Grund nie Pflicht, Kundenstand eingefroren (der Kunde merkt nichts); Erweiterungen von `ordo.position_path.collect`/`execute` und `ordo.station_types.collect`. Einzige Verhaltensänderung: Verschieben in die Datenprüfung ohne Annahme (P1 c, vom Benutzer am 25.12. freigegeben). · **1.51** (Entwurf, nur ergänzt, W-19, Benutzer 23.12., 5.17.5): `POST /return/{id}/decide` nimmt optional `customerNote` (nur bei `resolution: none`, höchstens 1000 Zeichen, sonst verworfen) = Begründung für den Kunden; sie steht in `GET /return/{id}` und Listen als `customerNote`, im Ereignis `ordo.return.resolved` als `return.customerNote` und in der Mail „Ordo: Retoure abgeschlossen“. Die Begründung `note` bleibt intern. · **1.50.4** (Entwurf, Klarstellung ohne Verhaltensänderung, Volltest 3 W-16): `limits.types[]` der Reklamations-Optionen sind Dateiendungen (`jpg` …), keine MIME-Typen; so liefert Ordo sie seit 1.10. · **1.50.3** (Entwurf, nur ergänzt, Befund Umgebung/Proba 22.12., 5.29.2 Punkt 7): Jedes Plugin ergänzt die Leserechte hinter seinem `setup_view` auch im eigenen Plugin-Lebenszyklus für alle Rollen und fängt Fehler je Rolle ab. · **1.50.2** (Entwurf, Fehlerbehebung, Rollentest 22.12., nur Ordo-intern, 5.14.2): Station `ordo.statistics` nur mit `ld_ordo.chef` sichtbar – ohne das Recht fehlt sie in `stations/mine`, `stations/mine?asRole=` und im Rechte-Raster (`rights/matrix`), statt im Modus „view“ auf „Diese Seite: nur mit Recht …“ zu führen; Ansehen bringt weiter nie `ld_ordo.chef` (1.33 unverändert). · **1.50.1** (Entwurf, nur ergänzt, Befund Umgebung 22.12., 5.29.2 Punkt 6): Die Leserechte hinter `<plugin>.setup_view` ergänzt jedes Plugin für seinen Schlüssel selbst (Subscriber auf `acl_role.written` und Migration, wie Mensura); Ordo für `ld_ordo.setup_view`/`ld_ordo.setup`. Rechnungsmail nach der letzten Sendung mit eigener Ordo-Vorlage und neuem Wert `shipping.invoiceNumber` (5.15.5). · **1.50** (Entwurf, nur ergänzt, E-4a „Sicherheitsnetz“, 5.33): nächtliche Prüfung `ld_ordo.contradictions` sucht Widersprüche zwischen Ordo und Opus, Vectura, Pecunia und Proba über deren Lesedienste; Chef-Liste `GET /statistics/contradictions`, „Jetzt prüfen“ `POST /statistics/contradictions/run`, Widget `ordo.contradictions`; **1.49** (Entwurf, U-2/G-F1 festes Paket, 5.32, abgestimmt mit Opus und Vectura): Stand „Abholbereit“ (`shipping_pickup_ready`) hängt an Vecturas `ld_vectura.pickup.ready` statt an `opus.shipment.pickup_ready`; Auslöser `opus.step.collect_waiting` und Stand „Wartet auf andere Positionen“ entfallen (Migration 1795004740); Reklamations-Zuordnung liest `complaintId` nur noch direkt aus dem Ereignis (keine `shipmentGroup`); **1.48** (Entwurf, nur ergänzt, E-4c Lesedienste, 5.31): neuer öffentlicher Lesedienst `ordo.order_read` (Positionen und Retouren für Partnerportal und Vectura, statt direkt in `ld_ordo_position`/`ld_ordo_return` zu lesen); `ordo.station_access` 1.1 mit `station($id)`; `ordo.position.target_changed` trägt `supplierName`/`previousSupplierName`; Ordo liest Lieferanten nur noch über LieferLotses `SupplierReader`; **1.47** (Entwurf, nur ergänzt, E-1 Rechte, 5.30): neue Route `GET /rights/matrix` (Raster „Rolle × Station“ mit Widersprüchen, Recht `ld_ordo.setup_view` oder `ld_ordo.setup`) und `GET /stations/mine?asRole=<aclRoleId>` („Als Rolle ansehen“, gleiche Rechte); `stations/mine` ohne Parameter unverändert; **1.46.1** (Entwurf, nur ergänzt, F3-Nachtrag, 5.29.3): jeder `*.setup_view`, den ein installiertes Plugin anbietet, kommt in jede von Ordo verwaltete Rolle mit Arbeitsplatz (Meldung aus der Administration über `expansion` bzw. `setupViewKeys`, feste Liste als Rückfall); Nachlauf nach Installation, Update oder Aktivierung eines beliebigen Plugins; `roles/apply` lehnt `*.setup_view` ohne Auflösung nicht mehr ab; **1.46** (Entwurf, F3/G-F4, 5.29): neues Recht `ld_ordo.setup_view` (Einrichtung ansehen, automatisch für jede Rolle mit Arbeitsplatz samt `<plugin>.setup_view` der Partner); `ld_ordo.setup` hängt nicht mehr an den Admin-Rechten von Proba, Opus, Vectura, Pecunia (bricht: wer Einrichten bekam, bekommt deren Einrichtung nicht mehr mit); **1.45** (bricht Bestehendes, vom Benutzer freigegeben 22.12., E-3, 5.28): Zahlung an einer Stelle – Tor fragt `pecunia.payment_status`, hört auf `pecunia.payment.settled|unsettled`; „Als bezahlt markieren“, Erinnerungen, Zahlungsaufforderung, Mahnstand-Felder und die Torregel-Einstellung entfallen (Pecunia); Nachweis bestätigen bucht über `pecunia.payment_booking`; **1.44** (Entwurf, nur ergänzt, E-2/F6 Zählvertrag, 5.27): Server-Ereignis `ordo.station_counts.collect`, `POST /stations/counts` sammelt `todo`/`info`/`warn` für **alle** Stationen, Ordo-Stationen liefern `todo`/`info` (Lieferanten und INTERN als Info, F15); `count`/`warn` und Browser-`counts` bleiben; **1.43.5** (Entwurf, nur ergänzt, Entscheidungen des Benutzers 22.12. F12/F16/F17): neuer Stationstyp `ordo.complaints` „Reklamationen“ (5.17.9; Ansehen `ld_ordo.viewer`, Bearbeiten `ld_ordo.complaint`, Vorschlag A2, Admin-Route `ld.ordo.complaints-open`; den Zähler in `stations/counts` ergänzt Ordo Kern mit dem Zählvertrag); `GET /stations/mine` meldet einen Arbeitsplatz außer für den Shop-Admin nur dann mit `mode: edit`, wenn die Person mindestens eine seiner Stationen bearbeiten darf (Bearbeiten-Recht des Stationstyps), sonst `view` (5.12.4; z. B. Produktion für die Chefin mit nur `ld_opus.viewer`); Kundenmails mit Anrede „Guten Tag <Vorname Nachname>,“ bzw. „Guten Tag,“ ohne Namen (Migration 1795004720, nur unveränderte Anrede), ebenso Shopwares Bestellbestätigung und Bestellstatus-Mails `order.state.*` (Migration 1795004730, nur die Anrede des Shopware-Auslieferungsstands; Zahlungsmails macht Pecunia); Routen und Ereignisse sonst unverändert; **1.43.4** (Fehlerbehebung, Volltest 2 Teil 2 G-31, nur Empfänger einer internen Mail, 5.7.10): Der mitgelieferte Flow „Ordo: Neue Reklamation (Mitarbeiter)“ schickt an das Postfach des Shops (`core.basicInformation.email`) statt an den Shop-Admin; Migration 1795004610 stellt nur eine unveränderte Aktion um, ohne eingetragene Adresse bleibt „Shop-Admin“; Mails, Routen und Ereignisse unverändert; **1.43.3** (Fehlerbehebung, Volltest 2 A-7, nur ergänzt): `GET /widgets` liefert zusätzlich `workspaceName` und `mode` (`edit`|`view`) der Seite; „Jetzt zu tun“ (`ordo.now`) zählt auf der Startseite eines Arbeitsplatzes dessen Stationen, auch wenn die Person ihn nur ansieht, „Mir zugewiesen“ nur im Modus `edit`; die Gesamt-Startseite bleibt unverändert; **1.43.2** (Fehlerbehebung, Volltest 2 V-6, Umgebung 21.12.): `POST /supplier-order/{id}/reply` lehnt bei `kind: shipment` an den Testlieferanten (Lieferantennummer `SANDBOX`) Sendungsnummern ohne `TEST-` mit 400 `LD_ORDO__INVALID` ab (bisher nur Hinweis im Dialog); andere Lieferanten unverändert; **1.43.1** (Fehlerbehebung, nur ergänzt, Umgebung 21.12.): Ordo übernimmt `carrierName` aus Vecturas Rücksendeschein in `label`; die Mail „Ordo: Rücksendeschein“ nennt `return.carrierName`, sonst „beim Paketdienst“ (Migration 1795004400, nur unveränderter Wortlaut); Retouren-Ersatzkonflikte (5.26) zählen Ersatz, der schon mit einer früheren Retoure derselben Position verrechnet ist, nicht mehr; **1.43** (Entwurf, nur ergänzt, Gesamttest 21.12. G-35/G-36, 5.26): `POST /return/{id}/decide` nimmt optional `refundQuantities` {orderLineItemId: Menge} und `confirmDoubleSettlement` (bool); läuft für eine Position schon Ersatz (Neuproduktion einer Reklamation bzw. Retoure mit „Ersatz“), verlangt `refund_*` ohne Bestätigung eine um das Ersetzte gekürzte Menge, sonst 400 `LD_ORDO__INVALID`; `GET /return/{id}` liefert zusätzlich `replacementConflicts[]`; `GET /order/{ordoOrderId}/payment` liefert zusätzlich `invoiceDunning` (Mahnstand der Rechnung aus Pecunia `forOrders`, ab Pecunia-Zahlungsalltag 1.3, nur mit `ld_pecunia.viewer`, `ld_ordo.service` oder `ld_ordo.chef`) und `invoiceDunningAvailable`; **1.42** (Entwurf, nur ergänzt, Gesamttest 21.12. G-26/G-10, 5.25, 5.22): neue Routen `GET /order/{ordoOrderId}/dispatch-notes` (Referenz, Kommission, neutraler Absender, Lieferschein des Kunden) und `GET /order/{ordoOrderId}/delivery-note` (private Media der Bestellung); `POST /supplier-order/{supplierOrderId}/reply` verlangt bei `kind: shipment` einen `carrier` (sonst 400 `LD_ORDO__INVALID`); Aufgabe `artwork_missing` auch bei Proba-Status `customer_action` (`data.status`), Beschriftung „Kunde reagiert nicht auf Fehlermeldung“; **1.41** (Entwurf, nur ergänzt, W1/W3/W4 „Vorschläge Shop-Arbeitsplatz“, Benutzer 20.12. „Alles vor dem Test“, 5.6.1, 5.24): `GET /search` findet zusätzlich Laufzettel-Codes `LD:<Bestellnummer>[:<Pos.>]`, Kunden (Kundennummer, Mail, Name/Firma), Sendungsnummern (`order_delivery.tracking_codes`) und – mit Opus 0.29 – Opus-Codes über `JobStatusProvider::findByCode`, und liefert `hits[]` (höchstens 20 Bestellungen mit Kunde und Fundstelle) für die Trefferliste; Liefertermin-Ampel je Position `deadline` {`state` green|yellow|red, `basis`, `dueDate`, `finishDate`, `bufferDays`, `transitDays`} in `GET /station/{id}/positions` und neue Route `GET /deadlines?positionIds=` (Restzeit aus Opus 0.29 `remaining.throughSeconds`, Liefertermin der Lieferantenbestellung, Kalender 5.19); „Kunde auf einen Blick“ `GET /order/{ordoOrderId}/customer` (letzte 5 Bestellungen, Reklamationen, offene Rechnungen und Mahnsperre aus `pecunia.customer_dunning` nur mit `ld_pecunia.viewer`, `ld_ordo.service` oder `ld_ordo.chef`); **1.40** (Entwurf, nur ergänzt, Testtag 20.12. B1 „Keine Sackgassen“ und B2 Mail-Übersicht, 5.23): neue Aufgabenarten `supplier_cancel`, `shipment_problem`, `return_replacement`; `complaint_execute` auch bei „Neuproduktion“ ohne angestoßenen Ersatz, Problem am Ersatz-Job (Opus), stornierter Ersatzsendung und Zustellproblem der Ersatzsendung; Chef-Liste `GET /statistics/stale` und Widget `ordo.stale` „Hängt seit mehr als 2 Tagen“ (Arbeitstage aus dem Kalender 5.19); Aufgabe `return_review` auch bei Ware nach Abschluss der Retoure; Protokolltyp `mail_sent` für jede gesendete Mail zu einer Bestellung (Mail-Übersicht in der Akte); **1.39** (Entwurf, nur ergänzt, Testtag 20.12., Admin-Design 4.10–4.13 „Station“): `forward` in `GET /order/{id}/actions` trägt `next {label, stationIds[], final}` (nächster offener Schritt des Regelwegs nach `current`, 5.13.3); Stationen eines Opus-Schritts (`stationRef` `opus.station:<id>`) löst Ordo über **jede** Station mit `config.opusStationIds` auf, nicht nur über `opus.station` (z. B. Vecturas `vectura.packing`, A1); `ordo.shipping_overview` liefert je Position `opusStationId` (Opus-Station, an der der Job gerade liegt, 5.15.7, Wunsch Vectura A1); `ordo.complaint.decided` trägt `replacementDueDate` (Ersatztermin der Neuproduktion), die Entscheidungsmail nennt ihn (Migration 1795004200, nur unveränderte Vorlagen); Einschübe in der Akte `window.ldOrdoFileSlots` (5.11.5); **1.38.3** (Fehlerbehebung, Testtag 20.12. B2, nur Zeitpunkt, 5.13.11): `order.state` → `in_progress` setzt Ordo etwa 5 Sekunden verzögert über die Nachrichtenwarteschlange, damit Shopwares Mail „Zahlung eingegangen“ vor „Ihre Bestellung ist in Bearbeitung“ rausgeht; Abschluss und Storno bleiben sofort; **1.38.2** (Fehlerbehebung, Testtag 20.12. R-1, nur ergänzt, mit Vectura abgestimmt 20.12., 5.7.8, 5.15.7): Ersatz aus einer Neuproduktion (Opus) kommt in den Versand. `opus.job.finished` mit `complaintId` setzt `replacement.readyAt`; neuer Lesedienst `ordo.shipping_overview::replacementsReady` für Vecturas „Zu versenden“; Migration 1795004100 trägt `readyAt` für schon fertige Ersatz-Jobs nach; **1.38.1** (Fehlerbehebung, Testtag 20.12., nur ergänzt, nur Ordo-Rechte, 5.14.2): Die Liste `…/service` (Auftragsannahme) bringt beim Bearbeiten zusätzlich `ld_ordo.complaint_decide`. Damit entscheidet der Kundenservice Reklamationen und Retouren wie vom Benutzer am 09.12. festgelegt; beim Umbau auf Stationen (1.23) war das Recht nicht mitgekommen. Wirkt in verwalteten Rollen beim nächsten Übernehmen; **1.38** (Testtag 16.12. B18, nur ergänzt, Partner LieferLotse main dd5c463, 5.22): „Antwort erfassen“ je Lieferantenbestellung in der Akte. Neue Routen `supplier-reply/available` und `supplier-order/{id}/reply`, die den LieferLotse-Dienst `ManualSupplierReply::record` lose nutzen. Recht: `ld_ordo.editor`, `ld_ordo.service`, `ld_ordo.shipping` oder `ld_ordo.chef`; LieferLotse-Rechte sind nicht nötig. Neuer Protokolltyp `supplier_reply_manual`; **1.37** (Fehlerbehebung, Testtag 16.12. B19, 5.2): Wird die Bestellung in Shopware storniert (`order.state` → `cancelled`, auch von Hand), storniert Ordo jede noch offene Position über den normalen Wechsel `cancel` (Grund „Bestellung in Shopware storniert“, Automatik). Damit gehen Protokoll, Aufgaben und `ordo.position.state_changed` mit `to: cancelled` hinaus wie bei einem Storno in Ordo (Opus bricht den Job ab, 0.6). Versendete, gelieferte und stornierte Positionen bleiben. Lieferantenbestellungen storniert Ordo nicht von selbst; **1.36** (Fehlerbehebung, Testtag 15.12., 5.13.7): `opus.step.unblocked` („Problem gelöst, freigeben“ in Opus) erledigt die offene Problem-Aufgabe aus Opus und hebt Ordos Halt auf (Status davor, sonst `in_production`); **1.35** (Entwurf, nur ergänzt, Anfrage Opus 15.12. für S-OP-2 a): öffentlicher Lesedienst `ordo.station_access` mit `stationsOfUser($userId)` – Stationen der Arbeitsplätze eines Benutzers mit `edit` (5.21); **1.34** (Testtag 15.12., Benutzer „Ordo gleich melden“, 5.3): Solange eine Position auf die Zahlung wartet und der Kunde „Wartet auf Zahlung“ sieht, setzen Proba-Stände ohne Handlung des Kunden (`prepress_received`, `prepress_check`, `prepress_manual_review`, `prepress_approved`) nur den internen Stand; `customerStage` bleibt „Wartet auf Zahlung“. Stände mit Handlung des Kunden (Freigabe, neue Daten, Rückfrage) und `payment_received` gelten sofort. Protokolltexte nennen die Proba-Status deutsch; **1.33** (Fehlerbehebung, Befund Neuaufbau LD-DEV 15.12., 5.14.2): Ansehen bringt nie `ld_ordo.chef` (Station `ordo.statistics` beim Ansehen nur `ld_ordo.viewer`; bisher wurde jede Rolle, die den Chef-Arbeitsplatz ansieht, zum Chef und sah alle Arbeitsplätze als „Bearbeiten“); eine Rolle mit `ld_ordo.chef` bekommt `ld_opus.worker` nicht automatisch, sondern `ld_opus.viewer` (Checkliste Phase 12 „Opus-Stationen nur ansehen“); **1.32** (Entwurf, nur ergänzt, KONZEPT-STATIONEN §11.11, Entscheidungen W1 b/W2 a 14.12. und Wetter 15.12.): Startseite aus Widgets (5.20): Routen `widgets`, `widgets/catalog`, `widgets/layout`, `widgets/template`; Ereignis `ordo.home_tiles.collect` ergänzt um `getMode`, `wants`, `getWidgetSettings`, `addWidget` (Bestehendes bleibt, reine Kachel-Plugins erscheinen als Widgets); Layout je Benutzer in `user_config`, Vorlage je Arbeitsplatz `ld_ordo_workspace.homeWidgets` (Migration 1795003900); „Jetzt zu tun“ Pflicht; Ordos Widgets inklusive Uhr, Countdown, Feiertage, Notiz und Wetter (Open-Meteo über den Server, nur Koordinaten des Betriebsorts, Schalter `weatherActive`); **1.31** (Entwurf, Schutz): `POST /roles/apply` lehnt mit 422 (`LD_ORDO__EXPANSION_MISSING`) ab, wenn für einen Rollenschlüssel einer verwalteten Rolle weder `expansion` noch der Server selbst (Ordo-Schlüssel, `order.viewer`) die Entity-Rechte kennt; bisher wurden dann Leserechte entfernt (Befund Umgebung 15.12.); **1.30** (Entwurf, nur ergänzt, Welle 5 „Korrekturen vor dem Neuaufbau“): neue Aufgabenart `supplier_question` „Rückfrage des Lieferanten“ für Antworten des Typs `error` aus LieferLotse (eine Aufgabe je Rückfrage, nur von Hand erledigt; `supplier_order_failed` gilt ab 1.30 nur noch für Sendefehler, 5.1); Grundrechte verwalteter Rollen zusätzlich mit den Leserechten auf Erweiterungen anderer Plugins an der Bestellansicht (z. B. `mollie_subscription:read`, 5.14.2); **1.29** (Entwurf, nur ergänzt, KONZEPT-STATIONEN §11.13, Entscheidung des Benutzers 15.12.): zentraler Arbeitstage-Kalender mit Ordo als Eigentümer (5.19): Tagesarten `work`, `production`, `shipping`, `delivery` (je Versanddienstleister), `orders`; gesetzliche Feiertage je Bundesland, Wochenende je Art, eigene Tage und Zeiträume (`ld_ordo_calendar_entry`); Lesedienst `ordo.work_calendar` (`isDay`, `nextDay`, `addDays`, `countDays`, `days`) für alle Plugins, Rückfall ohne Ordo Wochenende plus gesetzliche Feiertage; Admin-Routen `calendar/days` (jeder Admin-Benutzer, Kalender-Overlay §11.12) und `calendar/setup|settings|entry` (`ld_ordo.setup`); Ordo-Einstellungen `complaintHolidayRegion`/`complaintExtraHolidays` gehen in den Kalender über (Migration 1795003800); **1.28** (Fehlerbehebung, Befunde Umgebung 15.12. aus den Sandbox-Tests): automatische Zahlungsaufforderung nach Bestelleingang erst nach 10 Minuten (`PaymentRequestMessage` mit Verzögerung), nicht während die Zahlung läuft (`in_progress`, `unconfirmed`) und nicht bei „bezahlt“ nach 5.3.1; vor der Mail „Zahlungsinformation“ wird der Zahlstatus erneut gelesen (5.5); Grundrechte jeder verwalteten Rolle zusätzlich Shopwares `order.viewer`, damit die Akte sich öffnen lässt (5.14); nur ergänzt bzw. Fehler behoben; **1.27** (Freigabe durch Umgebung (Regel 13.12.) 2026-12-14, Welle 1 „Korrekturen vor dem Neuaufbau“, 5.18): „Als bezahlt markieren“ nur Chef oder `ld_pecunia.payment` (**Bruch, vom Benutzer freigegeben 14.12. „JA“**), Erinnern/Zahlungsinformation/Zahlungsaufforderung auch für Buchhaltung und Chef; eine Zahlstatus-Zuordnung für alle Plugins (5.3.1) mit Anzeige `paid_partially`, Nachweis bestätigen überschreibt keine Teilzahlung; Chefin startet im Leitstand (`fullBackend` unverändert); Übergangsrecht `ld_ordo.admin` für die Einrichtung entfällt; `invoice/retry` und automatisches Schließen der Aufgabe `invoice_failed`; `stations/counts` mit `ld_ordo_position:read`; INTERN ohne Positionen, die noch in die Lagerprüfung gehören; Rollengruppen: `ordo.goods_in`/`ordo.partial_delivery` = `logistics`, Gesamt-Startseite des Chefs nur `chef`; Kundenservice-Bearbeiten bekommt `ld_pecunia.handover`; Migration 1795003700; **1.26** (Freigabe durch Umgebung (Regel 13.12.) 2026-12-14, abgestimmt mit Pecunia, Vectura, Proba, Admin-Design): Stationen Stufe 6 „Kundenservice“ (5.17): Angebote nachfassen (`closed`, `offers?open=1`, Wiedervorlage optional automatisch `offerFollowUpDays`, Station `ordo.offers_open`, Angebot → Auftrag in der Akte), pflegbare Textbausteine `ld_ordo_text_template` mit Platzhaltern (ersetzt die festen Bausteine, `contact/{context}/{id}`), Datenservice nachberechnen nur von Hand (`ld_ordo_charge`, Recht `ld_ordo.charge`, Pecunia `OrderChargeService`, optional `proba.artwork.data_service_suggested`), Retouren `ld_ordo_return` (`RT-{n}`, Vectura `vectura.return_label`/`vectura.return.received`, Regulierung über Pecunia `settle`), Kundenanfragen `ld_ordo_inquiry` (`AF-{n}`, Dienst `ordo.inquiry_customer`, Store-API 0.4, Selbstbedienungs-Hinweise, Telefon immer sichtbar), neue Aufgaben, Ereignisse `ordo.return.*`/`ordo.inquiry.*`/`ordo.order.charge_added`, Stationstypen `ordo.offers_open`/`ordo.returns`/`ordo.inquiries`; Migrationen ab 1795003200; nur ergänzt; **1.25** (Freigabe durch Umgebung (Regel 13.12.) 2026-12-13, abgestimmt mit Admin-Design, Proba, Opus, Vectura, Pecunia, Mensura): Stationen Stufe 5 „Startseiten, Statistik, Akte im Rahmen“ (5.16): `fullBackend` in `stations/mine` und Akte im Arbeitsplatz-Rahmen (Admin-Design 4.2, `registerFramedRoute`, neues Fenster), Knöpfe „Mail“ (`mailto:`) und „Anrufen“ (`tel:`) mit `contact`/`contact-log` und Baustein `lo-contact-buttons` (E17), Startseiten `GET /home` mit Kacheln und Server-Ereignis `ordo.home_tiles.collect` für alle Plugins, Rollengruppen, Chef-Statistik (`statistics/*`, Station `ordo.statistics`), Nachkalkulation erster Teil (`costing`, Vectura-Lesedienst `vectura.shipping_costs`, Kostensätze je Station vorbereitet), `stepLabel` in der Sprache des Admin-Benutzers, Mahnhinweis aus `pecunia.customer_dunning` ausgelöst; nur ergänzt; **1.24** (vom Benutzer freigegeben 2026-12-13, abgestimmt mit Vectura, Opus, Pecunia): Stationen Stufe 4 „Versand und Zahlungsalltag“ (5.15): Freigabe auf Nachweis (`payment/proof`, Beleg Pflicht, Recht `ld_ordo.payment_release`, Zahlstatus „Nachweis, unbestätigt“, Bestätigen/Ablehnen durch die Buchhaltung mit `ld_pecunia.payment`, Frist mit Aufgabe), Zahlstatus je Zahlart (`paymentStatus`), Teillieferung mit Pflichtgrund und Versandkosten-Entscheidung (`partialDeliveries`, `ordo.order.partial_delivery_released`), Sammelhinweis (`shipping/bundle-hints`), eine Rechnung am Ende (`ordo.order.fully_shipped`, Rechnung nach der letzten Sendung), Lieferstatus ohne Vectura, Lesedienst `ordo.shipping_overview`, Übergabekorb (`handover`, `ld_pecunia.handover`), Stationstypen `ordo.payment_proof`/`ordo.handover`/`ordo.partial_delivery`, `dueDate` in Stationslisten, Statusfelder ausgegraut; keine automatische Sperre; Migration ab 1795003000; nur ergänzt; **1.23** (vom Benutzer freigegeben 2026-12-13): Stationen Stufe 3 „Rechte“ (5.14): Ordo setzt die Alltagsrechte aus den Arbeitsplätzen einer Rolle, aber nur in Rollen „von Ordo verwaltet“ (Entity `ld_ordo_role`, Häkchen „Rolle von Hand pflegen“), und ersetzt dabei nur den eigenen Teil; nie automatisch `*.purchase`, `*.admin`, `ld_ordo.setup`, `ld_pecunia.refund`, `ld_pecunia.setup_flow` und Pecunias übrige Funktionsrechte (`payment`, `dunning`, `account`, `export`, `invoice_check`; mit Pecunia „Rechte je Funktion 1.0“ abgestimmt), `ld_pecunia.editor`, `ld_ordo.payment_release` sowie schreibende Rechte auf Benutzer, Rollen und Einstellungen; Rechte je Station `view`/`edit`/`levels` (neu `addListPrivileges`, Zusatzstufen Proba „Bearbeiten + Übergeben“ = `ld_proba.release`, Pecunia `payment`/`dunning`; abgestimmt mit Proba und Pecunia); neues Recht `ld_ordo.setup` (bündelt die `*.admin` der Plugins; `ld_ordo.admin` als Übergang); Routen `role`, `roles/apply`, `stations/setup` erweitert; Vertretung mit Enddatum über die Aufgabe `ld_ordo.role_expiry`; Felder `ld_ordo_workspace_role.levels`/`privileges`; E18 Hilfemodus aus Admin-Design; Migration ab 1795002900; nur ergänzt; **1.22** (vom Benutzer freigegeben 2026-12-13): Stationen Stufe 2 „Eine Akte, ein Weg, gleiche Knöpfe“ (5.13): Auftragsweg je Position aus Abschnitten (Server-Ereignis `ordo.position_path.collect`, Route `order/{id}/path`), Aktionen Regelweg/Ausnahmen (`order/{id}/actions`, `position/{id}/action/{key}`, Ausführen beim Eigentümer über `ordo.position_path.execute`), Kennzeichen „Weg verlassen“ (`offPath`, `offPathInfo`), Anfrage an die Datenprüfung (`ordo.artwork.request` / `proba.artwork.request_decided`), Problem melden, Wiedervorlage und Zuständigkeit (`ld_ordo_task` + `workspaceId`, `assignedUserId`, `offerId`), Ordo-Typen Lieferant/INTERN, Bestellen, Wareneingang (`goodsIn`), Lagerprüfung (`stockCheck`), Aufgaben, Weg verlassen; Protokoll über alle Stationen (E19); Akte = Shopware-Bestellansicht mit `lo-order-panel`; Bestellstatus setzt Ordo; Ereignisse `ordo.position.path_action|path_left|step_skipped|path_returned|goods_received`, `ordo.task.problem_reported`; Migrationen ab 1795002800; nur ergänzt; **1.21** (vom Benutzer freigegeben 2026-12-13): Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (KONZEPT-STATIONEN Fassung 2): Entities `ld_ordo_station`, `ld_ordo_workspace`, `ld_ordo_workspace_station`, `ld_ordo_workspace_role` (FK nur auf `acl_role`), Server-Ereignis `ordo.station_types.collect` (`addType`, `addOffer`, `addListWorkspace`), Typ „Liste“ `list:<route>/<eintrag>` und Übergangstyp `opus.station`, Admin-Routen `stations/mine`, `stations/setup`, `station`, `workspace`; Rollen in Stufe 1 nur Sichtbarkeit; nur ergänzt (5.12); **1.20** (vom Benutzer freigegeben 2026-12-12): Seitenleiste „Auftrag“ als globaler Admin-Baustein `lo-order-panel` (Props `order-id`, `line-item-id`; Event `changed`) für die Akten von Proba, Opus und Vectura (5.11, Bedienung Runde 2, A2), dazu „Nur ansehen“ und Zähler des Ordo-Arbeitsplatzes (5.11.4, Admin-Design 2.2.0/2.3.0); nur ergänzt, keine neue Route und kein neues Feld, der Baustein nutzt die Routen und Entities dieses Vertrags; **1.19** (vom Benutzer freigegeben 2026-12-11, Fehlerbehebung aus der Generalprobe 11.12., Auftrag 260163): Kundenstand nach der Druckfreigabe und bei neuer Datei (5.2): neuer kundensichtbarer Stand `prepress_approved` „Druckdaten freigegeben“ mit Auslöser `proba.artwork.status_changed` [`approved`] (bisher `prepress_approval`), Migration 1795002600; setzt Ordo den internen Stand `prepress_manual_review`, sieht der Kunde `prepress_check` „Prüfung“ statt des letzten sichtbaren Stands; **1.18** (vom Benutzer freigegeben 2026-12-11, Fehlerbehebung aus der Generalprobe 11.12.): Teilerstattung (`refunded_partially`, z. B. Preisnachlass aus einer Reklamation) gilt am Zahlungstor als bezahlt und nimmt die Klärung nicht mehr zurück (5.3); bei voll erstatteter Zahlung (`refunded`) keine Zahlungserinnerung (5.4); **1.17** (vom Benutzer freigegeben 2026-12-10, nur ergänzt, Quelle Pecunia 0.9.0 main d825a80): Mahnwesen von Pecunia nur lesend in der Akte (5.10): Protokolltypen `dunning_sent`, `dunning_collection`, `invoice_blocked`, `invoice_unblocked` aus `pecunia.dunning.sent|collection` und `pecunia.customer.invoice_blocked|unblocked` (Automatik, ohne doppelte Einträge), lesendes Feld `invoiceBlocked` an `ld_ordo_order` je Kunde (mit `orderNumber` der sperrenden Bestellung); **1.16** (vom Benutzer freigegeben 2026-12-09, nur ergänzt, mit Partnerportal abgestimmt): Kundendienst der Reklamationen (5.7.13): Eingabefehler mit `code` und `field`, `complainable`/`notComplainableReason` je Position in `options`, `create` lehnt nicht reklamierbare Positionen ab (5.7.13a); **1.15** (vom Benutzer freigegeben 2026-12-09, mit Mensura abgestimmt): Angebote in Ordo (KONZEPT E23, Benutzer 09.12. „In Ordo, sofort“): Entity `ld_ordo_offer`, Nummernkreis `ld_ordo_offer`, Store-API `ld-ordo/offer` aus dem Warenkorb und `offer/{code}/restore`, Link zum gespeicherten Warenkorb, PDF ohne Shopware-Dokumentart, Mail `ld_ordo_offer`, Admin-Routen `offers`, Migration 1795002500 (5.9); **1.14** (vom Benutzer freigegeben 2026-12-09, mit LieferLotse abgestimmt; Bau nach der Testphase): Kommunikation in der Akte (KONZEPT E26, LieferLotse-E3b/E3c): Entity `ld_ordo_message`, Eingang über `SupplierMailReceivedEvent`, Ausgang über `SupplierMailService::send`, Routen `messages`, `message`, `message/{id}/assign`, Ereignisse `SupplierMailReceivedEvent`/`SupplierMailSentEvent` von LieferLotse, Aufgaben `mail_unassigned`/`mail_send_failed`, Protokolltypen `message_*` (5.8); **1.13** (Entwurf, nur Namen, Runde 34 a): Statusnamen der Positionen nach dem Begriffsverzeichnis (Admin-Design 7.16): `released` „Für Produktion frei“/“Released for production” (bisher „Freigegeben“), `artwork_rejected` „Neue Daten nötig“/“New files needed” (bisher „Daten fehlerhaft“), `awaiting_approval` „Warten auf Kundenfreigabe“/“Awaiting customer approval” (bisher „Warten auf Freigabe“); technische Schlüssel unverändert, Migration 1795002400 ändert nur unveränderte Vorgaben; wer Namen fest eingebaut hat (Flow, Texte), zieht nach; **1.12** (Entwurf, nur ergänzt, Benutzer 08.12.2026): Zahlungsaufforderung über die Nachrichtenwarteschlange, idempotent mit `paymentRequest.key`, danach einmal die Mail „Zahlungsinformation“ (F30 a, 5.5); Lieferanten-Positionen in einer Vectura-Sendung auf „Komplett versendet“ (V3, 3.); Reklamationsfristen ohne gesetzliche Feiertage, Einstellungen `complaintHolidayRegion` und `complaintExtraHolidays` (F32 a, 5.7.3); **1.11** (Entwurf, nur ergänzt): Statuswechsel aller Positionen einer Akte in einer Anfrage (Runde 26, F31 a): Route `GET /order/{ordoOrderId}/transitions` (2.); die Route je Position bleibt; **1.10** (Entwurf, mit allen Plugins abgestimmt): Reklamationen (Runde 25, F29 a, 5.7): Entität `ld_ordo_complaint` mit Positionen `REKLA[n]_<Best.-Nr. - Pos.>` (Zähler im Präfix), Beträge netto und brutto, Status von `submitted` bis `resolved` mit Historie, Fristen, Fotos (Upload in Stücken, privat), Kommentare, Mängelrüge und Ersatzbestellung über LieferLotse, Neuproduktion über Opus, Regulierung über Pecunia, Ersatzsendung und Schadensmeldung mit Vectura, Ereignisse `ordo.complaint.*`, Rechte `ld_ordo.complaint`/`ld_ordo.complaint_decide`, Kundendienst `ordo.complaint_customer`; **1.9** (Entwurf): Nummern (Runde 24, 5.6): „Best.-Nr. - Pos.“ je Position (`positionNumber`, `positionIndex`, F27 a), Suche `search`, Auftragsnummer des Lieferanten je Position (`supplierReference`, Route `supplier-reference`, F28 a), Bestellnummer mit Jahr (Task `ld_ordo.order_number_year`, Route `order-number-year`, Aufgabe `number_range_full` ohne Auftrag, umg-nummernkreis a); **1.8** (Entwurf): Zahlungsaufforderung bei Vorkasse (F26, KONZEPT E31, mit Pecunia abgestimmt): Beleg `ld_pecunia_payment_request` nach Bestelleingang bzw. bei geändertem Betrag, Feld `paymentRequest` an der Akte, Route `payment/request`, Protokolltyp `payment_request_created`, Anhang an die Ordo-Zahlungsmails (5.5); **1.7** (Entwurf): „Komplett versendet“ (F25 a): Status `shipped` und Stand `shipping_shipped` heißen „Komplett versendet“/„Fully shipped“ (Migration 1795001800), weitere Pakete ohne Menge nur ins Protokoll (`parcel`, 3.), Route `reset-partially-shipped` (2., 5.2); **1.6** (Entwurf): Lieferanten-Teilmengen über alle Versandmeldungen zusammengezählt, `supplier_order_shipped.lineItemQuantities` (3., Frage 24 a); **1.5** (Entwurf): Teilversand (KONZEPT E34): Stand `shipping_partially_shipped` „Teilweise versendet“ mit Auslöser `ld_vectura.shipment.shipped` [`partial`], Mengen je Position für alle Positionen, Mehrmenge begrenzt (3., 5.2, Regel 7); `payment.methodName` in der Sprache der Bestellung (5.3); **1.4** (Entwurf): Stand je Position – kein Rücksprung nach dem Versand (5.2, Regel 7); **1.3** (Entwurf): Interne Positionen automatisch auf „Versendet“ (KONZEPT E33): Protokolltyp `shipment_reported` (3.), Stände `shipping_collect_waiting` und `shipping_pickup_ready` mit Auslösern `opus.step.collect_waiting` und `opus.shipment.pickup_ready` (Opus-Vertrag 0.12, 5.2); **1.2** (Entwurf): Zahlungserinnerungen bei Vorkasse (KONZEPT E32): Ereignisse `ordo.payment.reminder_due` und `ordo.payment.info_requested`, Routen `payment/remind` und `payment/resend-info`, `reminder` in `GET …/payment`, Felder `paymentReminderLevel`/`paymentReminderAt`, Aufgabe `payment_open`, Protokolltypen `payment_reminder_sent`/`payment_info_sent` (5.4); **1.1**: Zahlungstor bei Vorkasse (KONZEPT E30, mit Proba 0.12 abgestimmt): Lesedienst `ordo.payment_clearance`, Ereignisse `ordo.order.payment_cleared`/`_withdrawn`, Routen `payment`, Recht `ld_ordo.payment_release`, Freigabe-Tor nach E30, Stand „Wartet auf Zahlung“ (5.3); **1.0**: Opus Umleiten (Opus 0.8: `opus.step.rerouted` nur ins Protokoll `opus_rerouted` je Position, kein Stand; Kennzeichen „verlässt den geplanten Weg“ aus dem Protokoll; `eventId` bei `opus.*`, 5.2); **0.9**: Opus-Stände „Wird entgittert“, „Übertragungspapier wird aufgebracht“, „Wird sortiert“ (Produktion, intern, 5.2); **0.8**: Sendungen je Position (LieferLotse 0.20.2 `items[].trackingCodes`, `externalId` `ordo:<replyId>:<n>`, `handover.shipments[]`, `lineItemTracking`); **0.7**: Kennzeichen „Nachbestellung“ (`ld_ordo_position.reorder`, `ld_ordo_order.isReorder`, Proba Q49); **0.6**: Versandmeldungen der Lieferanten an Vectura (`handover`, Aufgabe `shipment_handover_failed`, KONZEPT E27); **0.5**: „Abgeschlossen“ über `ordo.order.completed`, wenn alle Positionen fertig sind (5.2); **0.4**: Statuskatalog und Stand je Position (5.2, KONZEPT E25), mit `ordo.position.state_changed` und Lesedienst fürs Partnerportal; **0.3**: Antworten der Lieferanten (LieferLotse 0.19.0) in `supplier-orders` und Aufgaben; **0.2**: Aufgabenliste 5.1 im Kern umgesetzt; sonst Ist-Stand nach Fahrplan-Schritt 6a (main 4a034a3).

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
| `GET /order/{ordoOrderId}/transitions` (ab 1.11) | `ld_ordo_position:read` | – | `{positions: {<positionId>: [{action, to}]}}` erlaubte Wechsel aller Positionen der Akte in einer Anfrage, gleiche Regeln wie die Route je Position; Positionen ohne Wechsel mit `[]`; 404, wenn die Akte fehlt | Akte (`lo-order-file`) statt einer Anfrage je Position |
| `POST /position/{positionId}/transition/{action}` | `ld_ordo_position:update` | `{reason?}` (Pflicht bei `hold` und `move_*`) | `{stateId}` | `lo-transition-modal` |
| `POST /position/{positionId}/assign` | `ld_ordo.editor` und ab 1.53.1 zusätzlich `ld_ordo.service` oder `ld_ordo.chef` („Lieferant wechseln“ nur Kundenservice und Chef, Benutzer 25.12.; angehalten durch eine Verschiebung löst der Wechsel den Halt) | `{target, supplierId?, reason}` (`reason` Pflicht ab Z3) | 204; 400 mit Text bei gesperrter Position (`locked`, Umleiten nur mit Storno) oder fehlendem Grund | `lo-assignment-modal` (Akte) |
| `GET /order/{ordoOrderId}/supplier-candidates` | `ld_ordo_position:read` | – | `cancelAvailable` (Storno-Dienst im LieferLotse vorhanden, ab Z4); je Position-ID: `cancelable`, `supplierOrderId`, `supplierOrderNumber`, `supplierOrderSupplier` (ab Z4), `target`, `source`, `supplierId`, `supplierName`, `internal`, `redirected`, `locked`, `changeable` (= nicht `locked`), `standardSupplierId`/`-Name` (E20), `suggested` (Mensura), `materialId`, `candidateSource` (`material`/`resolver`/`none`), `purchaseTotal` (nur mit EK-Recht), `candidates[]` `{supplierId, name, number, active, internal, standard, mensura, materialDefault, priority}` – Standard zuerst, dann Lieferanten des Materials bzw. SupplierResolver, INTERN zuletzt (ab Z3) | Akte |
| `POST /position/{positionId}/cancel-redirect/preview` | `ld_ordo.editor`, ab 1.53.1 zusätzlich `ld_ordo.service` oder `ld_ordo.chef` | `{reason?}` | `{available, supplierOrderId, number, supplierId, supplierName, positions, remaining, complete, mode, manual, manualMessage, phone, portalUrl, path, manualText, interfaceName, mail}`; `available` = LieferLotse ab 0.18.0 vorhanden; `mode` `send`/`portal`/`phone`/`blocked` (nach `manualTask`/`manualRequired` des LieferLotse, Portal trotz `available: true` von Hand); `manual` = `mode` ≠ `send`, dann kein Senden; `phone` nur bei `phone`, `portalUrl`/`path`/`manualText` (Storno-Text zum Übernehmen) nur bei `portal`; `mail` = LieferLotse `previewCancel` (`recipients`, `cc`, `senderName`, `subject`, `html`, `text`), nur mit Grund und bei `send` | `lo-assignment-modal` (Z4) |
| `POST /position/{positionId}/cancel-redirect/send` | `ld_ordo.editor`, ab 1.53.1 zusätzlich `ld_ordo.service` oder `ld_ordo.chef` | `{target, supplierId?, reason}` (`reason` Pflicht) | `{success, message, number, complete, mode, phone, portalUrl, path}`; `success` nur, wenn LieferLotse `cancel()` `success` meldet (dann umgeleitet), sonst Position unverändert und `mode`/`phone`/… aus den `details`; 400 mit Text, wenn nicht storno-fähig, Storno nicht verfügbar, gleicher Lieferant, von Hand zu stornieren (Portal/Telefon, mit Nummer) oder kein Grund | `lo-assignment-modal` (Z4) |
| `GET /order/{ordoOrderId}/supplier-orders` | `ld_ordo_order:read` | – | Gruppen je Lieferant, `internal` (offene interne Positionen, gehen an Opus, nie in eine Lieferantenbestellung; ab Z2), gespeicherte Bestellungen `orders[]`; je Bestellung `status` `sent`/`confirmed`/`failed`/`cancelled` (`confirmed` = Lieferant hat bestätigt, gilt sonst wie `sent`) und ab 0.3 `confirmedAt`, `confirmedDeliveryDate` (JJJJ-MM-TT, nur Anzeige; Termine Schritt 7), `supplierReference`, `replies[]` `{type: confirmation/shipment/error, at, reference, deliveryDate, carrier, trackingCodes[], lineItemIds[], errorCode, errorText, note, matchedBy, handover}` (Antworten aus LieferLotse, älteste zuerst; ab 0.6 `handover` bei Versandmeldungen mit Vectura: `{status: registered|failed, externalId, shipmentId, trackingUrls[], created, warnings[]}` bzw. bei `failed` `{status, externalId, errorCode, error}`, ohne Vectura `null`; ab 0.8 zusätzlich `status` `partial` (nicht alle Sendungen übergeben), `shipmentIds[]` (alle übergebenen), `trackingUrls[]`/`warnings[]` aller Sendungen, `externalId`/`shipmentId`/`created` der ersten übergebenen Sendung und `shipments[]` je Sendung `{n, lineItemIds[], trackingCodes[], status, externalId, …}` wie oben; ab 0.8 `lineItemTracking` `{lineItemId: trackingCodes[]}` (Sendungsnummern je Position, bei anderen Antworten leer); `matchedBy` `number` bzw. `fallback` = über die letzte Bestellung des Lieferanten zugeordnet, dann beginnt `note` mit „Zugeordnet über letzte Bestellung des Lieferanten“). Sendungsnummern stehen nur hier und im Protokoll, nicht in `order_delivery` (Vectura) | Akte |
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
| `GET /order/{ordoOrderId}/payment` | `ld_ordo_order:read` | – | Zahlungstor der Bestellung (ab 1.1, 5.3): `{cleared, reason, at, payment: {transactionId, state, methodId, methodName, technicalName, deferred} \| null (ab 1.5 `methodName` in der Sprache der Bestellung, Rückfall Sprachkette des Aufrufers, dann Systemsprache; gilt auch für die Antworten der Aktionen), release, withdrawal, markedPaid, withdrawable, blockingPositions[]}`, ab 1.2 `reminder` (5.4) | Akte, Arbeitsplatz (Knöpfe folgen) |
| `POST /order/{ordoOrderId}/payment/release` | `ld_ordo.payment_release` | `{reason}` (Pflicht) | wie `GET …/payment`; 400 ohne Grund, wenn schon geklärt oder schon freigegeben; Protokoll `payment_released` (5.3) | Arbeitsplatz |
| `POST /order/{ordoOrderId}/payment/withdraw` | `ld_ordo.payment_release` | `{reason}` (Pflicht) | wie `GET …/payment`; 400 ohne Grund, ohne aktive Freigabe von Hand oder wenn eine Position hinter dem Tor ist (Text nennt die Positionen); Protokoll `payment_release_withdrawn` | Arbeitsplatz |
| `POST /order/{ordoOrderId}/payment/mark-paid` | ab 1.27: Chef oder `ld_pecunia.payment` (ohne Pecunia `ld_ordo.payment_release`); bis 1.26 `ld_ordo.payment_release` | `{reason}` (Pflicht) | wie `GET …/payment`; setzt die letzte Shopware-Zahlung über die Zustandsmaschine auf `paid` (Aktion `paid`, bei `in_progress`/`reminded`/`unconfirmed` usw. wie Shopware erlaubt); 400 ohne Grund, ohne Zahlung, wenn schon `paid` oder der Übergang nicht erlaubt ist; Protokoll `payment_marked_paid` | Arbeitsplatz |
| `POST /order/{ordoOrderId}/payment/remind` | `ld_ordo.payment_release`; ab 1.27 auch Chef und `ld_pecunia.payment` | `{reason}` (optional) | ab 1.2: wie `GET …/payment`; sendet die nächste Zahlungserinnerung (Stufe 1, sonst 2 = letzte; zählt als diese Stufe; nach Stufe 2 noch einmal die letzte ohne neue Stufe und ohne zweite Aufgabe) über `ordo.payment.reminder_due`; 400, wenn die Zahlung geklärt, die Bestellung storniert ist oder es keine Zahlung gibt; Protokoll `payment_reminder_sent` (5.4) | Arbeitsplatz |
| `POST /order/{ordoOrderId}/payment/resend-info` | `ld_ordo.payment_release`; ab 1.27 auch Chef und `ld_pecunia.payment` | `{reason}` (optional) | ab 1.2: wie `GET …/payment`; „Zahlungsinformation erneut senden“ über `ordo.payment.info_requested`; 400, wenn die Zahlung schon `paid`/`authorized`, die Bestellung storniert ist oder es keine Zahlung gibt; Protokoll `payment_info_sent` (5.4) | Arbeitsplatz |
| `POST /order/{ordoOrderId}/payment/request` | `ld_ordo.payment_release`; ab 1.27 auch Chef und `ld_pecunia.payment` | `{reason?}` | wie `GET …/payment`; 400 `LD_ORDO__INVALID`, wenn der Belegtyp fehlt (Pecunia nicht installiert), die Zahlung schon eingegangen ist oder die Bestellung keine Zahlung hat | Akte (ab 1.8, F26): „Zahlungsaufforderung erzeugen“, siehe 5.5 |
| `POST /position/{positionId}/stage` | `ld_ordo.stage` | `{stageId, reason}` (Grund Pflicht, Stand aktiv) | `{stageId, stageSetAt, customerStageId, customerStageSetAt}`; 400 `LD_ORDO__INVALID` ohne Grund, bei inaktivem/unbekanntem Stand oder wenn der Stand schon gesetzt ist; Protokoll `stage_changed` (5.2) | Akte, Arbeitsplatz (Stand-Leiste) |
| `POST /position/{positionId}/reset-partially-shipped` | `ld_ordo.editor` | `{reason}` (Pflicht) | `{stateId, stageId}`; 400 `LD_ORDO__INVALID`, wenn die Position weder `shipped` ist noch auf `shipping_shipped` steht, der Stand `shipping_partially_shipped` fehlt bzw. inaktiv ist oder der Grund fehlt | Akte (ab 1.7, F25 a): „Auf Teilweise versendet zurücksetzen“, siehe 5.2 |
| `POST /position/{positionId}/supplier-reference` | `ld_ordo.editor` | `{supplierReference, reason?}` (`null` oder leer = entfernen, max. 128 Zeichen) | `{supplierReference, supplierReferenceSource}`; 400 bei mehr als 128 Zeichen | Akte (ab 1.9, F28 a), siehe 5.6 |
| `GET /search?term=` | `ld_ordo_order:read` | `term` (mind. 2 Zeichen) | `{ordoOrderIds[], positionIds[]}` (je höchstens 200), ab 1.41 dazu `hits[]` (höchstens 20) | Auftrags- und Positionslisten (ab 1.9), siehe 5.6; ab 1.41 Suche für alles in der Leiste, 5.6.1 |
| `GET /deadlines?positionIds=` | `ld_ordo_position:read` | `positionIds` (Komma-Liste oder Array, höchstens 200) | `{deadlines: {positionId: deadline}}` | Liefertermin-Ampel (ab 1.41), siehe 5.24.2 |
| `GET /order/{ordoOrderId}/customer` | `ld_ordo_order:read` | – | Kunde auf einen Blick, 404 bei unbekannter Akte | Akte (ab 1.41), siehe 5.24.3 |
| `GET /order/{ordoOrderId}/dispatch-notes` | `ld_ordo_order:read`, `order:read` | – | Versandangaben des Kunden, 404 bei unbekannter Akte | Akte (ab 1.42), siehe 5.25 |
| `GET /order/{ordoOrderId}/delivery-note` | `ld_ordo_order:read`, `order:read` | – | Lieferschein des Kunden als Datei (`inline`), 404 ohne Lieferschein | Akte (ab 1.42), siehe 5.25 |
| `GET /order-number-year` | `ld_ordo.admin` | – | `{active, year, target, ranges[{id, salesChannelIds[], pattern, start, lastValue, next, raised}], history[]}` | Einstellungen (ab 1.9), siehe 5.6 |

## 3. Entities (nur lesen)
- `ld_ordo_position` (ab 1.9 zusätzlich `positionNumber`, `positionIndex`, `supplierReference`, `supplierReferenceSource`, 5.6): `stateMachineState` (technicalName), `target` (`supplier`/`internal`), `supplierId`,
  `assignmentSource`, `holdReason`, `orderLineItem`, `ordoOrder.order.orderCustomer`, `ordoOrderId`.
- `ld_ordo_order`, `ld_ordo_event` (Protokoll), `state_machine_state` (Namen für `ld_ordo_position.state`).
  Protokolltypen der Lieferanten-Antworten (0.3, Automatik): `supplier_order_confirmed` (`payload` `number`, `supplier`,
  `reference`, `deliveryDate`), `supplier_order_shipped` (`carrier`, `trackingCodes`, `positions` = versendet, `alreadyShipped`
  = waren schon versendet, nur vermerkt, `partial`, `skipped`; ab 0.6 mit Vectura `shipmentId`, `trackingUrls`; ab 0.8 `shipmentIds` und alle `trackingUrls` der Meldung, `lineItemTracking` = Nummern je Position, daraus die Sendungsnummern am Stand), `supplier_order_rejected` (`errorCode`, `errorText`; `message` = Fehlertext). Alle drei mit `matchedBy`
  (`fallback`: `message` beginnt mit „Zugeordnet über letzte Bestellung des Lieferanten“, `requestedNumber` = Nummer der Meldung).
  Ab 0.6, nur mit Vectura (Übergabe per `ShipmentService::registerExternal`, `externalId` `ordo:<supplierReplyId>`, Vertrag
  sw6-vectura `docs/contract/sendungen.md` schema 1): `vectura_shipment_warnings` (`externalId`, `shipmentId`, `warnings[]` wie
  von Vectura: `quantity_exceeded`, `tracking_code_invalid`, `carrier_unknown`, `duplicate_tracking` (Vectura sendungen.md 5.3: Sendung mit diesen Nummern schon vorhanden, `created` = false, keine neue Sendung und keine Mail; Felder `shipmentId`, `externalId`, `trackingCodes`, `addedLineItems[{orderLineItemId, quantity}]`; Übergabe gilt als `registered`, keine Aufgabe); `message` = lesbarer Text) und
  `vectura_shipment_failed` (`externalId`, `errorCode` aus `ShipmentException`, z. B. `delivery_not_found`, sonst `error`;
  `error`, `lineItemIds`, ab 0.8 `trackingCodes`). Ordos eigene Übernahme (Status, Sendungsnummern) läuft in beiden Fällen unverändert.
  **Versand interner Positionen (ab 1.3, KONZEPT E33):** `ld_vectura.shipment.shipped` (Vectura sendungen.md §6: intern aus
  Opus mit `origin` `internal`, `externalId` `opus:<groupId>`; ebenso Paketschein oder manuell) schaltet Positionen mit
  `target` `internal` **ohne** Lieferantenbestellung auf `shipped`, eigene Übergaben (`externalId` `ordo:…`) ausgenommen.
  Je gemeldeter Position zuerst Protokolltyp `shipment_reported` (Automatik; `positionId`; `payload` `eventId`, `shipmentId`,
  `origin`, `externalId`, `trackingCodes`, `quantity` = diese Meldung, `total` = Summe aller Meldungen, `positionQuantity`,
  `decision` `ship`/`partial`/`finished`/`not_switchable`, `state` = Status vorher). **Teilmengen:** umgeschaltet wird erst,
  wenn `total` die Positionsmenge erreicht; fehlt `quantity`, gilt die noch offene Menge; dieselbe `eventId` zählt nur
  einmal. Umgeschaltet wird nur aus `released`, `in_production` und `ready_to_ship` (Aktion `ship` bzw. `move_shipped`, Grund
  z. B. „Vectura: versendet (opus:4711), 2 von 2 Stück“, eigenes Protokoll `state_changed`); andere Status (z. B. `on_hold`)
  und schon fertige Positionen werden nur protokolliert. Danach wie jeder Statuswechsel: Stand „Komplett versendet“ (bis 1.6 „Versendet“), „Abgeschlossen“
  und Rechnung (E31) folgen.
  **Teilversand (ab 1.5, KONZEPT E34):** `shipment_reported` gibt es für **jede** gemeldete Position mit Ordo-Akte (auch
  Lieferanten-Positionen und solche ohne Ziel; umgeschaltet werden weiter nur interne, sonst `decision` `not_internal`). **Ab 1.12 (V3):** auch Lieferanten-Positionen (mit Lieferantenbestellung) aus `supplier_ordered` und `ready_to_ship` (Aktion `ship`); ausgenommen bleiben die eigenen Übergaben (`ordo:…`) und Ersatzsendungen von Reklamationen. Hat LieferLotse die Position schon versendet (`supplier_order_shipped`), wird nur protokolliert, und umgekehrt (wer zuerst meldet, schaltet). `not_internal` heißt seither: weder interne Position noch Lieferantenbestellung.
  `total` ist auf die Positionsmenge begrenzt (keine Anzeige „2 von 1“); `reported` = ungekürzte Summe, `excess` = Mehrmenge
  (> 0 nur bei Mehrmenge, dann im Text „Mehrmenge gemeldet (2 statt 1)“). Den **Stand** zu `ld_vectura.shipment.shipped`
  setzt Ordo je Position aus dieser Summe: unter der Menge Schlüssel `partial` („Teilweise versendet“), sonst ohne Schlüssel
  („Versendet“); ebenso bei Versandmeldungen der Lieferanten (`ordo:…`), deren Positionen mit Teilmenge (gemeldete Menge unter
  der bestellten) „Teilweise versendet“ bekommen – der Status bleibt dort wie bisher.
  **Lieferanten-Teilmengen zusammengezählt (ab 1.6, Frage 24 a):** `supplier_order_shipped` trägt zusätzlich
  `lineItemQuantities` {orderLineItemId: {positionId, `quantity` = diese Meldung, `total` = Summe begrenzt auf die
  Positionsmenge, `reported` = ungekürzte Summe, `excess`, `positionQuantity` (bestellte Menge aus der Lieferantenbestellung,
  sonst Bestellposition), `decision` `ship`/`partial`/`already_shipped`/`skipped`}}. Die Summe läuft über alle
  Versandmeldungen derselben Lieferantenbestellung (jede `messageId` einmal; ältere Einträge ohne `lineItemQuantities` zählen 0).
  Erreicht sie die Menge, `ship` → „Versendet“; darunter „Teilweise versendet“, Status bleibt. Ohne Stückzahl gilt wie bisher
  die ganze offene Menge. Schon versendete Positionen: nur Protokoll. Mehrmenge im Text „Mehrmenge gemeldet (550 statt 500)“.
  `partial` zählt ab 1.6 die Positionen, die nach der Summe noch Teilmenge sind (vorher: Teilmenge dieser Meldung).
  **Weitere Pakete (ab 1.7, F25 a):** Eine Meldung ohne Stückzahl (Vectura: „Menge unbekannt“, `quantity` fehlt oder `null`)
  gilt weiter als „komplett versendet“ (ganze offene Menge). Ist die Position aber schon fertig (`shipped`, `delivered`,
  `cancelled`), zählt sie **0** und kommt nur mit Sendungsnummer ins Protokoll: in `shipment_reported` bzw.
  `lineItemQuantities` `quantity` 0, `parcel: true`, `excess` 0, Stand und Status bleiben; Text z. B. „Weiteres Paket
  gemeldet (opus:4711): 00340434… – Position ist schon „Komplett versendet“, Menge unverändert“. Mit Stückzahl zählt eine
  Meldung zu einer fertigen Position wie bisher (nur Protokoll, ggf. Mehrmenge). `parcel` fehlt in älteren Einträgen (= `false`).
  Vectura (vec-22-1 b, sendungen.md §1–3) meldet ein solches Paket als `{orderLineItemId, quantity: null, quantityUnknown:
  true}`; Ordo übernimmt `quantityUnknown` in `shipment_reported` (fehlt = `false`) und ergänzt den Text um „Menge unbekannt“,
  z. B. „Weiteres Paket gemeldet (opus:4711, Menge unbekannt): 00340434 – …“. Gezählt wird wie ohne Stückzahl.
  **Nach dem Zurücksetzen (ab 1.7):** Steht die Summe früherer Meldungen schon auf der Positionsmenge, die Position aber nicht
  mehr auf einem fertigen Status (Route `reset-partially-shipped`, 5.2), schaltet die **nächste** Meldung – mit oder ohne
  Stückzahl – wieder um (`ship`, „Komplett versendet“), `total` = Positionsmenge, `excess` 0, `resumed: true` im Eintrag.
  **Sendungen je Position (ab 0.8, LieferLotse 0.20.2 `items[].trackingCodes[]`, mit Vectura abgestimmt):** (1) Hat keine
  Position eigene Nummern, ein Aufruf `ordo:<supplierReplyId>` mit allen Nummern der Meldung. (2) Sonst bilden Positionen mit
  gleicher Nummernliste (Reihenfolge egal) eine Sendung `ordo:<supplierReplyId>:<n>`, n = 1, 2, … in der Reihenfolge der
  items; mehrere Pakete einer Position sind eine Sendung. (3) Positionen ohne eigene Nummer sind eine weitere Sendung (letztes
  n) mit den Nummern der Meldung ohne alle `items[].trackingCodes`; bleibt nichts übrig, ohne Nummer. (4) n ist bei derselben
  Meldung stabil. Warnungen und Fehler je Sendung wie oben; die Aufgabe `shipment_handover_failed` erledigt sich erst, wenn
  alle Sendungen der Meldung übergeben sind. Doppelte Versandbestätigungen erkennt Vectura (Vectura-Frage 6).
  `ld_ordo_order.completedAt` (Abschluss: alle Positionen versendet, geliefert oder storniert; Beginn der
  Aufbewahrungsfrist), `archiveKeep`/`archiveKeepReason` („nicht löschen“) – ändern nur über `archive-keep`.
- `ld_ordo_archive_file` (Recht `ld_ordo_archive_file:read` über `ld_ordo.archive`): Archiveinträge, Bestellung und
  Position lose per `orderId`/`orderLineItemId`. Dateien nur über die Download-Route, nie über Pfade.
- `ld_ordo_task` (Recht `ld_ordo_task:read` in `ld_ordo.viewer`, also jede Ordo-Rolle; schreibt nur der Kern, 5.1):
  Felder wie 5.1, dazu Assoziationen `ordoOrder` und `position`. Offene Aufgaben: `status = open` und (`snoozedUntil`
  leer oder ≤ jetzt); Zähler je Bereich per Aggregation `terms` auf `area`.
- `ld_ordo_stage` (Statuskatalog, übersetzbar) und `ld_ordo_stage_trigger` (Auslöser), Felder in 5.2. Lesen mit
  `ld_ordo_stage:read`/`ld_ordo_stage_trigger:read` (in `ld_ordo.viewer`); pflegen über die DAL mit `ld_ordo.admin`
  (`create`/`update`/`delete`). Am `ld_ordo_position` ab 0.4 `stageId`/`stageSetAt`/`stageSource` (aktueller Stand)
  und `customerStageId`/`customerStageSetAt`/`customerStageSource` (letzter kundensichtbarer Stand; `…Source` =
  Ereignisname oder `manual`), Assoziationen `stage` und `customerStage`;
  ändern nur über `POST /position/{positionId}/stage` bzw. die Automatik.
- **Nachbestellung** (ab 0.7, Proba Q49; nur lesen, schreibt nur der Kern): `ld_ordo_position.reorder` (JSON oder `null`)
  `{sourceOrderId, sourceOrderNumber, sourceLineItemId, artworkReused, sameTarget, changed[], fileName, artworkId, versionId,
  versionNumber, portalEventId, source, markedAt}` – `artworkReused: true` aus `proba.artwork.reused` (Druckdaten übernommen,
  `sameTarget`/`changed[]` wie Proba, z. B. `materialId`), `false` aus `ld_partnerportal.reorder.placed` ohne Übernahme
  (Quelle aus `data.mapping` {neu: alt} bzw. `data.sourceOrderId`; `sourceOrderNumber` dann oft `null`); `source` =
  Ereignisname, `markedAt` ISO 8601. Dieselbe `artworkId` + `versionId` noch einmal ändert nichts, eine neue Version ersetzt
  das Kennzeichen; `reorder.placed` setzt nur, wenn noch keins da ist (nie von übernommen zurück auf nicht übernommen).
  Das Kennzeichen bleibt bei Stand- und Statuswechseln stehen. `ld_ordo_order.isReorder` (bool) = mindestens eine Position
  mit Kennzeichen, für den Filter „Nachbestellung“ der Auftragsliste (`equals isReorder true`); in der Positionsliste
  `not(equals reorder null)`. Protokoll `reorder_marked` an der Position (Automatik): `message` lesbar, z. B.
  „Nachbestellung aus Bestellung 10057 – Druckdaten übernommen (schild.pdf), geändert: materialId“, `payload` = Kennzeichen
  + `updated` (bool). Anzeige als Chip „Nachbestellung“: Arbeitsplatz, später.
- **Zahlungstor** (ab 1.1, nur lesen, schreibt nur der Kern über die Routen `payment/*`): `ld_ordo_order.paymentRelease`
  (JSON oder `null`, aktive Freigabe von Hand `{at, userId, userName, reason}`), `paymentWithdrawal` (letzte Rücknahme
  `{at, userId, userName, reason, releasedAt}` oder `null`), `paymentMarkedPaid` (`{at, userId, userName, reason,
  transactionId}` oder `null`). Ob die Zahlung geklärt ist, steht **nicht** in der Akte: nur `GET …/payment` bzw. der
  Lesedienst rechnen es aus (5.3). Ab 1.2 `paymentReminderLevel` (int, 0 = keine, 1, 2 = letzte Erinnerung gesendet) und
  `paymentReminderAt` (Zeitpunkt der letzten Erinnerung oder `null`), 5.4. Ab 1.8 `paymentRequest` (JSON oder `null`,
  letzte Zahlungsaufforderung `{documentId, documentNumber, amount, currencyIsoCode, createdAt, source, count}`), 5.5.
- Zähler je Status: Aggregation `terms` auf `stateMachineState.technicalName` (wie heute in `lo-workspace`).

## 4. Kern-Komponenten und Konstanten (nutzen, nicht ändern)
| Was | Zweck |
|---|---|
| `lo-order-file` (Prop `ordo-order-id`, Event `loaded`) | die Akte, auch im Arbeitsplatz eingebettet |
| `lo-transition-modal` (Props `position`, `transitions`, `action`, `state-names`; Events `close`, `done`) | Statuswechsel mit Grund |
| `lo-position-state` (Prop `state`) | Status-Chip |
| `lo-archive-files` (Prop `ordo-order-id`) | Archiv der Akte (in `lo-order-file` mit `ld_ordo.archive`) |
| `lo-order-panel` (Props `order-id`, `line-item-id`; Event `changed`, ab 1.20) | Seitenleiste „Auftrag“ für die Akten anderer Plugins (5.11); **öffentlich**, Name, Props und Event nur erweitern |
| `constants.js`: `AREAS` (Bereich → Recht, Icon, Status), `COMPLETE` (Status → „Abschließen“-Aktion), `designState` | Bereiche und Schritte des Arbeitsplatzes; Änderungen daran sind Kern-Sache (Rechte, Status-Maschine) |
| Rahmen, Guard, Erklärkarte | aus ld-admin-design (`lo-workspace-frame`, `workspace.js`, `lo-info-card`, DESIGN.md 7.12) |

## 5. Offen (Wünsche des Arbeitsplatzes hier eintragen)
| Thema | Bedarf | Kern-Schritt |
|---|---|---|
| Aufgabenliste | Aufgaben je Bereich anlegen, erledigen, zurückstellen (5.1) | Kern umgesetzt (kern/aufgabenliste, Routen in 2); Arbeitsplatz-UI offen (arbeitsplatz/aufgabenliste) |
| Kommunikation | Mails mit Lieferanten in der Akte, zuordnen, schreiben (5.8, ab 1.14) | Kern und Arbeitsplatz nach der Testphase |
| Termine und Ampel | Liefertermin je Position, Ampel nach Termin | Fahrplan Schritt 7 (Vectura) |
| Versand-Sicht | Sendungen, Labels | Fahrplan Schritt 9 |
| Statuskatalog | Pflege-Seite für Stände und Auslöser, Stand-Leiste in Akte, Auftragsliste, Chefansicht (5.2) | Kern 0.4 (kern/statuskatalog); Oberfläche Arbeitsplatz, Muster „Stand-Leiste“ im Admin-Design |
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
| `ordoOrderId`, `positionId?` | Auftrag, ggf. Position (IDs lose wie überall); ab 1.9 ist `ordoOrderId` bei `number_range_full` `null` (Aufgabe ohne Auftrag) |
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
| `shipment_handover_failed` (ab 0.6) | Versandmeldung eines Lieferanten nicht an Vectura übergeben (`vectura_shipment_failed`); `sourceRef` = `supplierReplyId`, `data` {`supplierId`, `supplier`, `number`, `message`, `errorCode`, `externalId`, `messageId`, ab 0.8 `externalIds` (alle gescheiterten Sendungen)}; je Auftrag + Lieferant | `service` | eine spätere Übergabe für diesen Lieferanten gelingt, bei mehreren Sendungen alle (ab 0.8) |
| `payment_open` (ab 1.2) | „Zahlung klären“: letzte Zahlungserinnerung (Stufe 2) gesendet, Zahlung weiter nicht geklärt (5.4); `sourceRef` = `eventId` der Erinnerung, `data` {`level`, `orderNumber`}; je Auftrag | `service` | Zahlung geklärt (`ordo.order.payment_cleared`) oder Bestellung storniert |
| `supplier_order_failed` | `ld_ordo_supplier_order` mit Status `failed`; von 0.3 bis 1.29 auch Fehler/Ablehnung des Lieferanten (ab 1.30 `supplier_question`) | `service` | Bestellung dieses Lieferanten später `sent`, bestätigt oder versendet |
| `supplier_question` (ab 1.30) | Antwort des Lieferanten vom Typ `error` (Rückfrage, Ablehnung, Problem; `data.source = supplier_reply`, `errorCode`, `errorText`, `messageId`) | `service` | nur von Hand (nicht durch Bestätigung oder Versand) |
| `supplier_cancel` (ab 1.40) | Position storniert (in Ordo oder über den Shopware-Storno, 1.37), die „Beim Lieferanten bestellt“ war, mit gesendeter bzw. bestätigter Lieferantenbestellung, in der sie noch nicht storniert ist; `sourceRef` = `supplierOrderId`, `data` {`supplierOrderId`, `supplierOrderNumber`, `supplierId`, `supplierName`}; je Position | `service` | nur von Hand (Ordo storniert beim Lieferanten nie von selbst) |
| `shipment_problem` (ab 1.40) | Vectura `ld_vectura.shipment.exception` (nicht zustellbar, Rücklauf) einer Sendung ohne `complaintId`; `source` `vectura`, `sourceRef` = `shipmentId`, `data` {`shipmentId`, `trackingStatus`, `trackingCodes`, `carrierName`, `eventId`}; Schlüssel `shipment:<shipmentId>` | `service` | `ld_vectura.shipment.delivered` derselben Sendung oder von Hand |
| `return_replacement` (ab 1.40) | Retoure mit Entscheidung „Ersatz“ (die Retoure ist damit abgeschlossen, 5.17.5); `sourceRef` = Retouren-ID, `data` {`returnId`}; je Retoure | `service` | nur von Hand |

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
- `supplier_question` (ab 1.30): Schlüssel `question:<supplierOrderId>:<sha1(messageId), 16 Zeichen>`, also eine Aufgabe je
  Rückfrage; dieselbe Nachricht legt keine zweite an, eine neue Rückfrage eine neue. `sourceRef` = ID der Lieferantenbestellung.
  Erledigt wird sie nur von Hand; Bestätigung und Versand schließen weiterhin nur `supplier_order_failed`.
- Position storniert → alle offenen Aufgaben der Position erledigt (Automatik).
- Protokoll (`ld_ordo_event`): `task_created`, `task_done` (`payload.automatic`), `task_snoozed` (`payload.until`), jeweils
  mit `taskId`, `type`; Automatik ohne Benutzer. Texte der Arten für die Akte: Snippet `ld-ordo.tasks.types.<type>` (Kern).
- Alle vier Arten der ersten Stufe haben den Bereich `service`. Unbekannte Aufgabe → 404.

### 5.2 Statuskatalog und Stand je Position (KONZEPT E25, Entwurf Kern 2026-12-03)

Zwei Ebenen: Der **technische Positionsstatus** (`ld_ordo_position.state`) bleibt fest und steuert Tor, Point of no
Return, Aufgaben und Bestellung. Dazu kommt der **Stand**: frei pflegbar aus dem Statuskatalog, gesetzt von Ereignissen
der Plugins oder von Hand, jede Änderung im Protokoll. Der Stand ändert nie den technischen Status und umgekehrt nur
über Auslöser (siehe `ordo.position.state_changed` unten).

**Entity `ld_ordo_stage` (Statuskatalog)**

| Feld | Inhalt |
|---|---|
| `technicalName` | stabiler Schlüssel, `^[a-z0-9_.-]{1,64}$`, eindeutig; nach dem Anlegen nicht ändern (Snippets, Partnerportal) |
| `name` | übersetzbar (de-DE, en-GB), Pflicht – Anzeige für Mitarbeiter |
| `customerText` | übersetzbar, optional – Text für den Kunden (Kundenkonto, Partnerportal); leer → `name` |
| `visibility` | `customer` (Kunde sieht ihn) oder `internal` (nur Mitarbeiter) |
| `area` | `order` Bestellung, `prepress` Druckvorstufe, `production` Produktion, `shipping` Versand, `done` Abschluss |
| `position` | Reihenfolge innerhalb des Bereichs (aufsteigend) |
| `colorKey` | semantische Farbe: `neutral`, `info`, `progress`, `success`, `warning`, `danger` (Vorgabe `neutral`). Kein Hex-Wert – die Farben ordnet das Admin-Design bzw. das Theme zu |
| `icon` | optional: Icon-Schlüssel (Bezeichner, keine Grafik), z. B. `regular-truck` (Meteor-Icon der Administration) |
| `active` | inaktive Stände setzt weder die Automatik noch die Hand; gesetzte bleiben stehen |
| `triggers` | Auslöser (unten) |

Löschen nur, solange keine Position den Stand trägt (sonst DAL-Fehler `RESTRICT_DELETE`) – sonst deaktivieren.

**Entity `ld_ordo_stage_trigger` (Auslöser)**

| Feld | Inhalt |
|---|---|
| `stageId` | Stand, der gesetzt wird |
| `eventName` | Ereignisname, auf den Ordo hört (Liste unten), höchstens 128 Zeichen |
| `matchKey` | optional, höchstens 64 Zeichen: Schlüssel im Ereignis (Tabelle unten). Leer = jeder Schlüssel (Rückfall) |
| `active` | inaktive Auslöser zählen nicht |

Je `eventName` + `matchKey` höchstens ein Auslöser (in der Datenbank gesichert). Zuordnung: zuerst der aktive Auslöser mit
genau diesem `matchKey`, sonst der aktive ohne `matchKey`; ist dessen Stand inaktiv, passiert nichts.

**Ereignisse, auf die Ordo hört, und ihr `matchKey`** (lose, nur nach Namen; fehlt ein Plugin, kommt das Ereignis nie):

| `eventName` | `matchKey` | Positionen | `eventId` / Zeit |
|---|---|---|---|
| `checkout.order.placed` (Shopware) | – | alle Positionen der Bestellung | – |
| `state_enter.order_transaction.state.<status>` (Shopware, `paid`, `authorized`, `paid_partially`, `refunded`, `cancelled`, `failed`) | – | alle Positionen der Bestellung | – |
| `state_enter.order_delivery.state.<status>` (Shopware, `shipped`, `shipped_partially`, `returned`, `cancelled`) | – | alle Positionen der Bestellung | – |
| `state_enter.order.state.cancelled` (Shopware, ab 1.37; kein Stand, sondern Auslöser: jede noch offene Position wechselt mit `cancel` auf `cancelled`, Grund „Bestellung in Shopware storniert“; danach Stand und Ereignisse wie bei jedem Storno) | – | alle offenen Positionen der Bestellung | – |
| `proba.artwork.status_changed` | Proba-Status (`getArtwork()['status']`) | `lineItemId` | – |
| `opus.job.created`, `opus.job.started`, `opus.job.finished`, `opus.step.ready`, `opus.step.started`, `opus.step.finished`, `opus.step.skipped` | `statusKey` (Opus 0.6) | `lineItemId` | `eventId` (ab Opus 0.8, wenn vorhanden), `occurredAt` |
| `opus.step.blocked`, `opus.step.unblocked`, `opus.step.problem_reported` | `blockReasonCode` | `lineItemId` | `eventId` (ab Opus 0.8, wenn vorhanden), `occurredAt` |
| `opus.job.cancelled` | `cancelReasonCode` | `lineItemId` | `eventId` (ab Opus 0.8, wenn vorhanden), `occurredAt` |
| `opus.step.rerouted` (ab 1.0, Opus 0.8) | – (**kein Stand**, nur Protokoll, siehe unten) | `lineItemId` | `eventId` (wenn vorhanden), `occurredAt` |
| `ld_vectura.shipment.<key>` (Vectura schema 1 sendet nur `shipped` und `cancelled`, Vectura main 3be7516; bei `cancelled` sind `reasonCode`, `reason` und `customerActionRequired` Pflicht. `packed`, `in_transit`, `delivered`, `exception` hört Ordo weiter, damit der Betrieb sie anlegen kann, wenn Vectura sie später sendet; ab 0.6 werden Ereignisse mit `externalId` `ordo:…` (eigene Übergabe) **nicht** ausgewertet: Status und Stand hat Ordo bei der Versandmeldung schon gesetzt, Teilmengen bewusst nicht) | `reasonCode` | `lineItems[].orderLineItemId` | `eventId`, `occurredAt`; `trackingCodes` (Sendungsnummern, siehe Stand) |
| `ordo.position.state_changed` (Ordo selbst, nach jedem technischen Statuswechsel, siehe unten) | neuer technischer Status (`to`) | die Position | – |
| `ordo.order.completed` (Ordo selbst, ab 0.5; kein eigenes Ereignis, nur Auslöser: nach einem Statuswechsel, wenn **alle** Positionen des Auftrags `shipped`, `delivered` oder `cancelled` sind, dieselbe Prüfung wie `completedAt` im Archiv) | – | alle Positionen des Auftrags (stornierte bekommen keinen Stand, Regel 6) | –; `reason` „Alle Positionen versendet, geliefert oder storniert“ |
| `ld_partnerportal.reorder.placed` (Partnerportal, `getPayload()`) | – | `lineItemIds` (leer = ganze Bestellung, dann `orderId`) | `eventId`, `occurredAt` |

Andere `eventName` lassen sich im Katalog anlegen, wirken aber erst, wenn Ordo darauf hört (Liste in
`StageEvents::NAMES`; der Arbeitsplatz zeigt bei anderen Namen „Ordo hört (noch) nicht auf dieses Ereignis“).
`opus.step.rerouted` hört Ordo (Protokoll), es setzt aber nie einen Stand: `StageEvents::isKnown` ist dafür false, die
Pflegeseite zeigt einen Auslöser darauf wie bei anderen Namen als „Ordo hört (noch) nicht auf dieses Ereignis“.

**Regeln der Automatik** (`StageService::apply`), je Position:
1. Kein passender aktiver Auslöser → nichts.
2. Gleiche `eventId` schon verarbeitet (Protokoll `stage_changed` der Position mit dieser `eventId`) → nichts.
3. Stand schon gesetzt → nichts (kein Protokoll).
4. Ereignis älter als der aktuelle Stand (`occurredAt` < `stageSetAt`) → nichts (verspätete Meldung). `stageSetAt` ist
   die Ereigniszeit (`occurredAt`, in UTC) der Meldung, die den Stand gesetzt hat; nur ohne `occurredAt` (Proba,
   Shopware, von Hand) die Verarbeitungszeit. Verglichen wird auf die Millisekunde in UTC, nur **strikt kleiner** ist
   veraltet: Ereignisse derselben Opus-Aktion tragen dieselbe Zeit (z. B. `opus.step.ready` wie das `opus.step.finished`
   davor, `rerouted` und `ready` beim Umleiten); ab Opus 0.8 hat das nächste Ereignis eines Jobs immer ein späteres
   `occurredAt` als das, das den letzten Stand gesetzt hat (Opus main 61a321a, „Zeitfolge“).
5. Position im Bereich `done` → nichts; Stände des Bereichs `order` nur, solange die Position keinen Stand oder einen
   Stand des Bereichs `order` hat (z. B. Zahlungseingang nach der Datenprüfung setzt den Stand nicht zurück).
6. Stornierte Position (technischer Status `cancelled`) → nichts.
7. **Kein Rücksprung nach dem Versand** (ab 1.4, Skip-Grund `after_shipped`, Opus-Test 10011/10350: `opus.job.finished`
   kam nach Vecturas „Versendet“ und setzte „Übergabe an Versand“): Ist die Position technisch `shipped` oder
   `delivered` oder steht sie auf einem End-Stand des Versands (`shipping_shipped` Komplett versendet, `shipping_pickup_ready`
   Abholbereit, ab 1.5 `shipping_partially_shipped` Teilweise versendet), setzt die Automatik nur noch `shipping_shipped` oder einen Stand des Bereichs `done` – keinen früheren
   Versand-Stand (Verpackung, Wartet auf andere Positionen, Übergabe an Versand) und keinen aus Produktion oder Vorstufe,
   auch wenn das Ereignis neuer ist. Grundlage sind die technischen Namen, nicht die Sortierung im Katalog: der Betrieb
   darf sortieren, und „Wartet auf andere Positionen“ ↔ „Verpackung“ darf im Versand hin und her gehen. Übersprungen wird
   ohne Protokoll an der Position (wie Regeln 1–6), mit Log-Eintrag (info) „Stand nach dem Versand nicht zurückgesetzt“.
Von Hand gilt nur: Stand aktiv, Grund Pflicht, nicht der schon gesetzte. Alles in einer Sperre je Position.

**Kundensichtbarer Stand:** Ist der neue Stand `customer`, wird er auch `customerStageId`/`customerStageSetAt`. Ein
`internal`-Stand ändert nur `stageId`; der Kunde sieht weiter den letzten sichtbaren (Store-API 0.2, docs/contract/README.md). **Ausnahme ab 1.19** (Generalprobe 260163: nach Ablehnung mit neuer Datei stand beim Kunden weiter „Bitte geben Sie den Korrekturabzug frei“): Für einen internen Stand mit Ersatzstand in `StageRules::CUSTOMER_STAND_IN` – vorbelegt nur `prepress_manual_review` → `prepress_check` „Prüfung“ – wird der Ersatzstand zum Kundenstand, wenn er im Katalog vorhanden und aktiv ist und der Kunde ihn nicht schon sieht (`customerChanged: true` im Protokoll und in `ordo.position.stage_changed`). Gilt von Hand und automatisch; `stageId` bleibt der interne Stand.

**Nur Protokoll, kein Stand** (Partnerportal, `getPayload()` wie oben, Feld `data` unverändert übernommen):
`ld_partnerportal.commission.changed` → Protokolltyp `partnerportal_commission_changed`,
`ld_partnerportal.order.reference_changed` → `partnerportal_reference_changed`; je Meldung ein Eintrag am Auftrag (ohne
Position), `payload` `{eventId, name, lineItemIds, actorType, actor, occurredAt, data}`, gleiche `eventId` nur einmal.
Nutzlast der Portal-Ereignisse: `{eventId, name, orderId, lineItemIds, actorType: customer, actor, occurredAt, data}`.

**Opus Umleiten (ab 1.0, Opus 0.8 main 61a321a, KONZEPT E28):** `opus.step.rerouted` → je Position ein Eintrag
`opus_rerouted` (mit `positionId`), `message` „Umgeleitet von <stationName> nach <toStationName>: <reason>“ (fehlende Teile
entfallen; ohne `reason` der Hinweis `note`). `userId`/`userName` = Benutzer aus `actor` (`type user` mit `userId`), sonst
leer (Automatik). `payload` `{eventId, name, occurredAt, actor, jobId, jobNumber, stepId (= `reroute.fromStepId`, sonst `stepId`), fromStepId (`reroute.fromStepId`, ohne null), stationId, stationName, toStepId,
toStationId, toStationName, reasonCode (reprint, data_error, other_machine, packing_error, other), reason, toDataCheck,
fromStatusKey, toStatusKey, versionId (Proba-Version, nur bei `toDataCheck`, sonst null), newStepIds, skippedStepIds}`. Opus bricht den
Job beim Umleiten nicht ab und legt keinen neuen an (kein `opus.job.cancelled`/`created`). Kein Stand und kein Statuswechsel: der Stand kommt aus
`opus.step.started` an der Zielstation, bei `toDataCheck` von Proba; der technische Status bleibt „In Produktion“.
Doppelt: gleiche `eventId` an der Position (bei `opus.step.rerouted` Pflicht, 32 Hex klein, dieselbe Zustellung = dieselbe `eventId`), ohne `eventId` (vor Opus 0.8) gleicher `stepId` und `toStepId` → kein zweiter Eintrag.
**Kennzeichen „verlässt den geplanten Weg“** (`offRoute`, wie Opus `JobStatusProvider` 0.8): Ordo liest den Provider nicht
und speichert keine Spalte; der Arbeitsplatz leitet es ab: Position hat mindestens einen Eintrag `opus_rerouted`
(`ld_ordo_event` Filter `type` + `positionId`); Anzahl und letztes Umleiten aus denselben Einträgen. Es bleibt bis zum Ende
stehen. Snippets `ld-ordo.events.opus_rerouted`, `ld-ordo.reroute.title`/`help`/`count`/`toDataCheck`/`reasonCodes.<code>`.

**Protokoll `stage_changed`** (`ld_ordo_event`, mit `positionId`): `message` = Name des neuen Stands (de-DE), `userId`/
`userName` = Benutzer bei Hand, leer bei Automatik. `payload`: `stageId`, `technicalName`, `area`, `visibility`, `setAt`,
`previousStageId`, `previousTechnicalName`, `customerChanged` (bool), `source` (`manual`/`automatic`), `reason` (Hand:
Grund; Automatik: Grund aus dem Ereignis, falls vorhanden), `eventName`, `matchKey`, `eventId`, `occurredAt`, `actor`
(Automatik: Akteur aus dem Ereignis, z. B. `{type: user, name}` aus Opus, sonst `null`), `trackingCodes` (nur wenn das
Ereignis Sendungsnummern trägt, z. B. `ld_vectura.shipment.shipped`).

**Recht `ld_ordo.stage`** (Stand von Hand setzen): in den Rollenvorschlägen Chef, Kundenservice, Datenprüfung, Produktion,
Versand; neu angelegte Rechte bekommen bestehende Rollen mit diesen Namen per Migration. Katalog pflegen: `ld_ordo.admin`.

**Ordo-Ereignis `ordo.position.stage_changed`** (Flow Builder mit `order` und `stage`), nach dem Speichern und Protokollieren;
andere Plugins hören lose auf den Namen und lesen `getValues()['stage']`: `{positionId, lineItemId, orderId, stageId,
key, technicalName, area, visibility, customerText, previousStageId, previousTechnicalName, customerChanged, source,
reason, eventName, matchKey, eventId}` (`key` = `technicalName`; `customerText` in de-DE, sonst Systemsprache, kann
`null` sein). Ordo hört nicht auf sein eigenes Ereignis (keine Schleife).

**Ordo-Ereignis `ordo.position.state_changed`** (Flow Builder mit `order` und `position`; für Opus 0.6): nach jedem
gespeicherten und protokollierten Wechsel des **technischen** Positionsstatus (dort, wo intern `PositionStateChangedEvent`
kommt), auch bei Automatik. `FlowEventAware`, `OrderAware`, `ScalarValuesAware`; andere Plugins hören lose auf den Namen
und lesen `getValues()['position']`: `{positionId, lineItemId, orderId, from, to, reason, actor}` – `from`/`to` technische
Status, `reason` Grund des Wechsels oder `null`, `actor` Name des Benutzers bzw. `system` bei Automatik (wie
`ordo.position.target_changed`). Opus bricht bei `to = cancelled` den Job ab, ohne `ld_ordo_position` zu lesen.

**Lesend für andere Plugins** (Partnerportal, Proba, Opus): `Lohndruckerei\Ordo\Service\PositionStageProvider`
(öffentlicher Dienst, lose mit `on-invalid="null"`). Ein **Stand** ist immer
`{id, key, name, customerText, area, sort, colorKey, icon, visibility, since, source, trackingCodes}`: `key` = `technicalName`, `name`
und `customerText` (darf `null` sein) in der Sprache des Kontexts mit Rückfall auf die Systemsprache, `sort` = `position`
im Bereich, `since` ISO 8601, `source` = Ereignisname oder `manual`. `trackingCodes` (`string[]`, ab 0.4, kann leer sein)
nur in den Bereichen `shipping` und `done`, sonst immer leer: die Sendungsnummern aus den Ereignissen der Position
(Protokoll `stage_changed`); fehlen sie dort, die aus der Lieferung (`order_delivery.trackingCodes`, über die Positionen der
Lieferung, ohne Zuordnung für alle Positionen) und aus den Versandmeldungen der Lieferanten (`supplier_order_shipped`,
je Bestellung). Im Verlauf (`historyForOrder`) nur die aus dem Ereignis des Eintrags. `$visibility` ist `customer` (Vorgabe: nur
kundensichtbare Stände, also der letzte sichtbare; interne kommen nie heraus) oder `internal` (alle Stände, aktueller
Stand); andere Werte → `\InvalidArgumentException`.

| Methode | Ergebnis |
|---|---|
| `forLineItem(string $lineItemId, Context $ctx, string $visibility = 'customer'): ?array` | Stand der Position oder `null` (kein Stand, keine Ordo-Position) |
| `forOrder(string $orderId, Context $ctx, string $visibility = 'customer'): array` | `lineItemId → Stand\|null`; ohne Akte leer |
| `forOrders(array $orderIds, string $visibility = 'customer', ?Context $ctx = null): array` | bis 25 Bestellungen (mehr → `\InvalidArgumentException`); `orderId → {orderStage: Stand\|null, positions: {lineItemId → Stand\|null}}`; Bestellungen ohne Akte fehlen. `orderStage` = Stand der Position, die am weitesten zurück ist (kleinster Bereich in der Reihenfolge `order` … `done`, dann kleinstes `sort`); stornierte Positionen und Positionen ohne Stand zählen nicht |
| `historyForOrder(string $orderId, string $visibility = 'customer', ?Context $ctx = null): array` | `lineItemId → list<Stand>`, älteste zuerst, aus dem Protokoll `stage_changed`; bei `customer` nur kundensichtbare Stände. Ein inzwischen gelöschter Stand erscheint mit `key` als `name` |

`$ctx` null = Systemsprache.

**Vorbelegung** (Migration, nur wenn `ld_ordo_stage` leer ist; danach pflegt der Betrieb):

| Bereich | `technicalName` – Name (Sichtbarkeit) | Auslöser `eventName` [`matchKey`] |
|---|---|---|
| order | `order_received` Eingang Ihrer Bestellung | `checkout.order.placed` |
| | `payment_received` Zahlung eingegangen | `state_enter.order_transaction.state.paid` |
| | `order_review` Prüfung Ihrer Bestellung | von Hand |
| | `order_question` Rückfrage | von Hand |
| | `order_clarification` In Klärung | von Hand |
| | `order_reorder` Nachbestellung | `ld_partnerportal.reorder.placed` |
| prepress | `prepress_received` Eingang Druckvorstufe | `proba.artwork.status_changed` [`in_work`] |
| | `prepress_check` Prüfung | `proba.artwork.status_changed` [`checking`] |
| | `prepress_manual_review` Manuelle Prüfung (**intern**) | `proba.artwork.status_changed` [`manual_review`] |
| | `prepress_approval` Druckfreigabe | `proba.artwork.status_changed` [`awaiting_approval`] (bis 1.18 auch [`approved`]) |
| | `prepress_approved` Druckdaten freigegeben (ab 1.19) | `proba.artwork.status_changed` [`approved`] |
| | `prepress_awaiting_data` Warten auf neue Daten | `proba.artwork.status_changed` [`customer_action`] |
| | `prepress_error` Fehler | `opus.step.blocked` [`data_error`] |
| | `prepress_question` Rückfrage | `proba.artwork.status_changed` [`question`] |
| | `prepress_clarification` In Klärung | `proba.artwork.status_changed` [`exchange_requested`] |
| production | `production` Produktion | `proba.artwork.status_changed` [`released`], `opus.step.started` (ohne Schlüssel = unbekannte Station), `ordo.position.state_changed` [`supplier_ordered`] |
| | `production_rip` Rastern/Vorstufe | `opus.step.started` [`rip_started`] |
| | `production_printing` Im Druck | `opus.step.started` [`print_started`] |
| | `production_laminating` Laminieren | `opus.step.started` [`lamination_started`] |
| | `production_cutting` Zuschnitt | `opus.step.started` [`cutting_started`] |
| | `production_weeding` Wird entgittert (**intern**, ab 0.9) | `opus.step.started` [`weeding_started`] |
| | `production_application_tape` Übertragungspapier wird aufgebracht (**intern**, ab 0.9) | `opus.step.started` [`application_tape_started`] |
| | `production_sorting` Wird sortiert (**intern**, ab 0.9) | `opus.step.started` [`sorting_started`] |
| shipping | `shipping_packing` Verpackung (**intern**) | `opus.step.started` [`packing_started`] (Station Verpacken) |
| | `shipping_collect_waiting` Wartet auf andere Positionen (**intern**, ab 1.3) | `opus.step.collect_waiting` (Opus 0.12, Sammelversand) |
| | `shipping_handover` Übergabe an Versand | `opus.job.finished`, `opus.step.finished` [`shipping_ready`], `ordo.position.state_changed` [`ready_to_ship`] |
| | `shipping_pickup_ready` Abholbereit (ab 1.3) | `opus.shipment.pickup_ready` (Opus 0.12; eine Meldung je Versandgruppe, gilt für alle Positionen aus `shipmentGroup.lineItemIds`) |
| | `shipping_partially_shipped` Teilweise versendet (ab 1.5) | `ld_vectura.shipment.shipped` [`partial`] – Schlüssel setzt Ordo je Position (gemeldete Summe unter der Menge), nicht Vectura |
| | `shipping_shipped` Komplett versendet (bis 1.6 „Versendet“) | `ld_vectura.shipment.shipped`, `ordo.position.state_changed` [`shipped`] |
| done | `done` Abgeschlossen | `ordo.order.completed` (ab 0.5, für bestehende Kataloge per Migration 1795000800), `ordo.position.state_changed` [`delivered`] |

Die drei Opus-Stände ab 0.9 kommen in bestehende Kataloge per Migration 1795001000: nur fehlende Stände und Auslöser,
nichts vom Betrieb Angelegtes wird geändert oder verschoben; Position direkt nach „Zuschnitt“, sonst am Ende der Produktion.
Ebenso die zwei Versand-Stände ab 1.3 per Migration 1795001500: „Wartet auf andere Positionen“ nach „Verpackung“,
„Abholbereit“ nach „Übergabe an Versand“ (sonst nach „Verpackung“, sonst am Ende des Versands); ein Auslöser bleibt, wenn
für dasselbe Ereignis ohne Schlüssel schon einer angelegt ist.
„Teilweise versendet“ ab 1.5 per Migration 1795001600 vor „Versendet“ (nach „Abholbereit“, sonst „Übergabe an Versand“, sonst
„Verpackung“), Auslöser `ld_vectura.shipment.shipped` [`partial`] nur, wenn für diesen Schlüssel noch keiner da ist. Fehlt der
Auslöser mit `partial`, gilt der ohne Schlüssel (dann „Versendet“ auch bei Teilmenge, wie vor 1.5).
Ab 1.7 (F25 a) heißt `shipping_shipped` „Komplett versendet“/„Fully shipped“ und der Status `shipped` der Maschine
`ld_ordo_position.state` ebenso. Migration 1795001800 ändert nur Namen, die noch der alten Vorgabe entsprechen
(„Versendet“/„Shipped“ je Sprache); vom Betrieb geänderte Namen bleiben. Alte Protokolltexte bleiben unverändert.
„Druckdaten freigegeben“ ab 1.19 per Migration 1795002600 direkt nach „Druckfreigabe“ (sonst am Ende der Vorstufe); den Auslöser `proba.artwork.status_changed` [`approved`] hängt sie nur dann auf den neuen Stand um, wenn er noch auf `prepress_approval` zeigt (Vorbelegung); fehlt er, legt sie ihn an. Ein vom Betrieb umgehängter Auslöser bleibt. Alte Stände an Positionen ändert sie nicht.

**Auf Teilweise versendet zurücksetzen** (ab 1.7, F25 a, Route `POST /position/{positionId}/reset-partially-shipped`):
Für Positionen, die als komplett versendet gelten, obwohl noch etwas fehlt. Erlaubt nur, wenn die Position technisch
`shipped` ist oder auf `shipping_shipped` steht; Grund Pflicht. Ablauf in dieser Reihenfolge, jeweils mit Protokoll:
(1) Status: bei `shipped` Übergang `move_supplier_ordered` (Position mit Lieferantenbestellung bzw. Ziel `supplier`) oder
`move_ready_to_ship` (sonst), Grund „Auf Teilweise versendet zurückgesetzt: <Grund>“; danach wie jeder Statuswechsel
(`ordo.position.state_changed`, Flow-Ereignis), `completedAt` der Akte wird geleert. Steht die Position schon auf einem
dieser beiden Status, bleibt er. (2) Stand von Hand `shipping_partially_shipped` mit demselben Grund (Quelle `manual`).
(3) „Abgeschlossen“ des Auftrags zurücknehmen: Andere Positionen desselben Auftrags mit Stand im Bereich `done` bekommen
von Hand `shipping_shipped` zurück (Grund „Abschluss zurückgenommen: Position … auf Teilweise versendet zurückgesetzt“);
stornierte bleiben ohne Stand. Protokolltyp der Aktion: `shipping_reset` an der Position (`payload` `from`, `to`, `stageId`,
`reopened` = Zahl der Positionen aus (3)). Die nächste Versandmeldung (Vectura oder Lieferant, mit oder ohne Stückzahl,
Abschnitt 3) schaltet wieder auf `shipped` und „Komplett versendet“, danach folgt „Abgeschlossen“ wie gewohnt.

Farben der Vorbelegung (`colorKey`): `info` für Eingänge, Prüfung und Nachbestellung, `success` für Zahlung eingegangen,
Druckdaten freigegeben (ab 1.19), Komplett versendet und Abgeschlossen, `warning` für Rückfrage, In Klärung, Druckfreigabe und Warten auf neue Daten, `danger` für
Fehler, `progress` für Produktion und Übergabe an Versand, `neutral` für interne Stände.

Versand (Entscheidung des Benutzers zu Vectura f1, 2026-12-03: „Es braucht eigentlich nur "Versendet" und eine
Sendungsnummer. Der genaue Status von den Versanddienstleistern muss nicht einfließen.“): nur Verpackung (intern),
Übergabe an Versand und Versendet mit `trackingCodes`. **Nicht vorbelegt** sind Stände und Auslöser für
`ld_vectura.shipment.packed`, `.in_transit`, `.delivered`, `.exception` und `.cancelled`. Die Aufgabe bei `exception` kommt
**später**, wenn Vectura den Zustellstatus sendet.

Abschluss (ab 0.5): Den Status `delivered` meldet seit Vectura f1 niemand mehr automatisch. „Abgeschlossen“ setzt deshalb
`ordo.order.completed`, sobald alle Positionen des Auftrags fertig sind (z. B. eine versendet und eine storniert), an allen
nicht stornierten Positionen. Ein Teilversand schließt nichts ab. Wird der Auftrag später wieder offen (z. B. Rücksendung),
bleibt „Abgeschlossen“ stehen (Regel 5); `completedAt` im Archiv wird dagegen geleert. Reihenfolge: zuerst der Stand aus dem
Statuswechsel selbst (z. B. „Versendet“), dann „Abgeschlossen“.

Die Opus-Schlüssel `rip_started`, `print_started`, `lamination_started`, `cutting_started`, `packing_started`, `shipping_ready` sind
Vorschläge; Opus pflegt sie frei an der Station (`statusOnStart`/`statusOnFinish`), der Katalog muss dazu passen.
Bewusst ohne Auslöser: `opus.job.started` (kommt nach `opus.step.started` und würde „Laminieren“ auf „Produktion“
zurücksetzen) und `ordo.position.state_changed` [`in_production`] aus demselben Grund; `opus.step.problem_reported`
(kommt nur bei „Problem melden“ direkt nach `opus.step.blocked` mit denselben Werten, ein eigener Auslöser wäre doppelt;
wer ihn trotzdem anlegt, bekommt bei gleichem Stand nichts, Regel 3) und `opus.step.blocked` [`exchange`] (den Stand
beim Datentausch setzt Proba mit `exchange_requested`, nicht Opus; Opus-Vertrag 0.6). Kundentexte de/en stehen in der
Migration; der Betrieb ändert sie im Katalog.
`opus.step.blocked` mit dem Systemgrund `data_missing` (REKLA- oder ND-Job ohne freigegebene Daten,
`customerActionRequired: false`, ab Opus 0.14) übergeht Ordo: kein `prepress_error`, kein Stand, keine Kundenaufgabe,
höchstens ein Protokolleintrag. Opus gibt den Schritt selbst frei, sobald Proba freigibt.

**Offen für den Arbeitsplatz:** Pflege-Seite (Stände je Bereich sortieren, Auslöser, Warnung bei unbekanntem
`eventName`), Stand-Leiste (fünf Bereiche, aktueller Stand hervorgehoben, letzter Kundenstand markiert), Verlauf aus
dem Protokoll. Neues Muster „Stand-Leiste“ im Admin-Design.

### 5.3 Zahlungstor bei Vorkasse (KONZEPT E30, Entwurf Kern 2026-12-05, mit Proba Admin-API 0.12 abgestimmt)

Bei Zahlarten, die auf den Zahlungseingang warten (nicht in E29), beginnt die Druckdaten-Prüfung erst, wenn die Zahlung
**geklärt** ist. Die Entscheidung gilt für die ganze Bestellung. Ordo rechnet sie aus; Proba hält die Positionen bis dahin
im Eingang (`paymentHold`, Proba 0.12). Zahlungserinnerungen, „Zahlungsinformation erneut senden“ und Rechnungen (E31)
gehören nicht dazu.

**Geklärt** ist eine Bestellung, wenn eine der Regeln zutrifft (in dieser Reihenfolge, die erste bestimmt `reason`):

| `reason` | Regel | `at` |
|---|---|---|
| `marked_paid` | letzte Zahlung `paid` oder `refunded_partially` (ab 1.18) und Ordo hat sie über `payment/mark-paid` gesetzt (`paymentMarkedPaid.transactionId` = diese Zahlung) | `paymentMarkedPaid.at` |
| `paid` | letzte Zahlung `paid`, `authorized` oder `refunded_partially` (ab 1.18: Geld eingegangen, ein Teil erstattet) | Zeitpunkt des Wechsels laut `state_machine_history`, sonst `order_transaction.updatedAt` |
| `deferred_method` | Zahlart der letzten Zahlung in der Einstellung E29 und Zahlung nicht `failed`, `cancelled`, `refunded`, `chargeback` (`refunded_partially` zählt ab 1.18 als `paid`) | Bestelldatum |
| `manual_release` | aktive Freigabe von Hand (`paymentRelease`), unabhängig vom Zahlungsstatus | `paymentRelease.at` |
| – | Bestellung unbekannt, ohne Zahlung oder Fehler beim Lesen → `cleared: true`, `reason: null`, `at: null` (nie blockieren, wenn Ordo es nicht weiß) | – |

Sonst `cleared: false`, `reason: null`, `at: null`. „Letzte Zahlung“ = neueste `order_transaction` der Live-Version.

**Lesedienst** (öffentliche Service-ID `ordo.payment_clearance`, Klasse `Lohndruckerei\Ordo\Service\PaymentClearance`;
andere Plugins holen ihn nur mit `container->has()`/`get()` und rufen ihn ohne Ordo-Klassen auf):

| Methode | Ergebnis |
|---|---|
| `forOrder(string $orderId): array` | `{cleared: bool, reason: ?string, at: ?string}` (`at` ISO 8601). Rechnet bei jedem Aufruf neu aus Zahlung, Einstellung E29 und Freigabe von Hand; braucht keine Ordo-Akte (Proba fragt schon in `createForOrder`, evtl. vor Ordo). Wirft nie |

**Ereignisse** (nach Namen, Flow Builder mit `order`, Werte in `getValues()['payment']`):

| Name | Wann | Werte |
|---|---|---|
| `ordo.order.payment_cleared` | Wechsel von nicht geklärt auf geklärt **nach** der Bestellung: Zahlung wird `paid`/`authorized` (Shopware-Zustandswechsel der `order_transaction`), „Zahlung freigeben“, „Als bezahlt markieren“ | `{orderId, eventId, occurredAt, cleared: true, reason, actor}` |
| `ordo.order.payment_withdrawn` | Wechsel von geklärt auf nicht geklärt: „Freigabe zurücknehmen“ oder ein Zustandswechsel der Zahlung, der die Klärung aufhebt (z. B. Rechnung → `failed`, `paid` → `refunded` ohne Freigabe von Hand) | `{orderId, eventId, occurredAt, cleared: false, reason: null, actor}` |

- Nur bei einem echten Wechsel: Ordo rechnet vor und nach der Änderung; gleich → kein Ereignis. Bei der Bestellung selbst
  kommt keins (Proba fragt den Lesedienst). „Als bezahlt markieren“ löst genau ein `payment_cleared` mit `reason`
  `marked_paid` aus (über den Zustandswechsel, nicht doppelt).
- `eventId` 32 hex klein, je Wechsel neu; `occurredAt` ISO 8601; `actor` `{type: user|system, userId, name}`.
- Protokoll an der Akte (Automatik bzw. Benutzer): `payment_cleared` (`message` z. B. „Zahlung geklärt: Freigabe von
  Hand“) und `payment_withdrawn` („Zahlung nicht mehr geklärt (Vorkasse, Zahlung „refunded“)“), `payload` `{cleared,
  reason, reasonBefore, eventId, trigger}`; nur mit Akte.
- Reihenfolge wie F16: erst gespeichert und protokolliert, dann Ordos eigene Folgen (Freigabe-Tor neu abgleichen, unten),
  dann das Ereignis, abgesichert (`logger->error`, kein Abbruch).
- Nicht erkannt werden (Abgleich beim nächsten Ereignis bzw. `ordo:order:sync --artwork`, kein Ereignis): Änderung der
  Einstellung E29 und eine neue Zahlung mit anderer Zahlart ohne Zustandswechsel (Zahlartwechsel im Kundenkonto).

**Freigabe-Tor nach E30** (ArtworkGate/ArtworkSync, nur mit Proba): Ist die Zahlung **nicht** geklärt, geht jede Position
vor dem Tor (`AUTOMATIC_FROM`, nie aus „Angehalten“) mit Proba-Eintrag auf `awaiting_payment`, egal welcher
Druckdaten-Status. Ist sie geklärt, folgt der Status wieder den Druckdaten wie bisher (`approved`/`released` → `released`).
Positionen ohne Proba-Eintrag ändert die Automatik nicht (Freigabe von Hand wie bisher). Nach `payment_cleared` und
`payment_withdrawn` gleicht Ordo die Bestellung sofort ab (Protokollgrund z. B. „Zahlung geklärt: Freigabe von Hand“ bzw.
„Zahlung nicht geklärt (Vorkasse, Zahlung „open“)“).

**Freigabe von Hand** (Recht `ld_ordo.payment_release`, neu; in den Rollenvorschlägen Chef und Kundenservice):
- „Zahlung freigeben“: setzt `paymentRelease`, Grund Pflicht, Protokoll `payment_released` (`message` = Grund, `payload`
  `{reason, clearedBefore, reasonBefore}`). Nicht, wenn die Zahlung schon geklärt ist.
- „Freigabe zurücknehmen“: nur, solange keine Position hinter dem Tor ist (Status `released` oder später, also nicht in
  `AUTOMATIC_FROM`, nicht `on_hold`, nicht `cancelled`); `withdrawable` und `blockingPositions[]` `{positionId,
  lineItemId, label, state}` in `GET …/payment`. Leert `paymentRelease`, setzt `paymentWithdrawal`, Protokoll
  `payment_release_withdrawn`.
- „Als bezahlt markieren“ (Zahlungsbeleg des Kunden): setzt `paymentMarkedPaid` und die letzte Zahlung über die
  Shopware-Zustandsmaschine auf `paid` (Shopware-Historie, Bestellstatus und Flows wie bei jedem Zahlungseingang);
  Protokoll `payment_marked_paid` mit Grund. Scheitert der Übergang, bleibt nichts gespeichert.

**Stand „Wartet auf Zahlung“** (Statuskatalog 5.2): neuer Stand `order_awaiting_payment` (Bereich `order`, kundensichtbar,
`warning`, Kundentext „Wir warten auf Ihre Zahlung“) mit Auslöser `ordo.position.state_changed` [`awaiting_payment`],
für bestehende Kataloge per Migration (nur, wenn noch nicht vorhanden; Position nach „Eingang Ihrer Bestellung“). Den
weiteren Stand setzen wie bisher Zahlung (`payment_received`) und Proba.
**Ab 1.34 (Testtag 15.12.):** Solange die Position im Status `awaiting_payment` ist und der Kunde „Wartet auf Zahlung“ sieht, setzen
die Proba-Stände `prepress_received`, `prepress_check`, `prepress_manual_review` (samt Ersatzstand) und `prepress_approved` nur den
internen Stand (`stage`); der Kundenstand (`customerStage`, Partnerportal, `ordo.position.stage_changed` mit `customerChanged: false`)
bleibt „Wartet auf Zahlung“. Stände, bei denen der Kunde handeln muss (`prepress_approval`, `prepress_awaiting_data`, `prepress_question`,
`prepress_clarification`, `prepress_error`), und `payment_received` gelten sofort auch für den Kunden.

**Offen für den Arbeitsplatz:** Knöpfe „Zahlung freigeben“, „Freigabe zurücknehmen“, „Als bezahlt markieren“ in Akte
und Arbeitsplatz (Grund Pflicht, Rücknahme ausgegraut mit `blockingPositions`), Chip „Wartet auf Zahlung“ in den Listen.


#### 5.3.1 Zahlstatus-Zuordnung für alle Plugins (ab 1.27, Welle 1 O7)
Eine Tabelle statt eigener Listen je Plugin. Ordo legt sie fest (`ArtworkGate::paymentGroup()`); Pecunia und Partnerportal übernehmen sie
(lose gekoppelt: als Tabelle, nicht als PHP-Klasse).

| Shopware `order_transaction.state` | Gruppe | Zahlungstor (Vorkasse) | Anzeige |
|---|---|---|---|
| `paid`, `authorized`, `refunded_partially` | `paid` | offen | „Bezahlt“ (`authorized` = Anbieter hat zugesichert, z. B. PayPal/Mollie; `refunded_partially` = Geld da, Teil erstattet, 1.18) |
| `paid_partially` | `partial` | **zu** | „Teilweise bezahlt“ (`paymentStatus: paid_partially`); Erinnerungen laufen weiter |
| `refunded` | `refunded` | zu | „Erstattet“; keine Erinnerung (1.18) |
| `failed`, `cancelled`, `chargeback` | `failed` | zu (auch bei Rechnungskauf, E29) | „Gescheitert“ |
| alle übrigen (`open`, `in_progress`, `reminded`, `unconfirmed` …) | `open` | zu | „Wartet auf Zahlung“ bzw. „Rechnungskauf, Rechnung offen“ |

„Nachweis, unbestätigt“ ist kein Shopware-Zustand, sondern Ordos Kennzeichen `paymentProof` (5.15.2). „Nachweis bestätigen“ setzt
ab 1.27 eine Teilzahlung (`paid_partially`) **nicht** stillschweigend auf `paid`; den Rest bucht die Buchhaltung mit „Als bezahlt markieren“.

### 5.4 Zahlungserinnerungen bei Vorkasse (KONZEPT E32, Entwurf Kern 2026-12-05) — **entfällt ab 1.45 (5.28), jetzt Pecunia**

Für Bestellungen, deren Zahlung am Tor nicht geklärt ist (5.3, `cleared` false bei vorhandener Zahlung), erinnert Ordo
den Kunden zweimal. Den Versand macht Shopware: Ordo löst Flow-Ereignisse aus, die mitgelieferten Flows schicken Mails
aus Shopware-Mail-Vorlagen; Text, Empfänger und Versand sind im Flow Builder bzw. unter „E-Mail-Vorlagen“ anpassbar.
**Keine automatische Stornierung.**

**Einstellungen** (Karte „Zahlungserinnerungen“): `LdOrdo.config.paymentReminderActive` (Automatik, Vorgabe an),
`paymentReminderDays1` (Tage bis zur 1. Erinnerung, Vorgabe 3), `paymentReminderDays2` (bis zur 2. = letzten, Vorgabe 7),
beide gezählt ab Bestellung; `paymentReminderFrom` (Datum: nur Bestellungen ab diesem Zeitpunkt; die Migration setzt ihn
auf ihren Lauf, damit alte offene Bestellungen nach dem Update keine Mails bekommen). Ungültige Werte: Stufe 1 mindestens
1 Tag, Stufe 2 mindestens 1 Tag nach Stufe 1.

**Automatik** (geplanter Task `ld_ordo.payment_reminder`, stündlich): je Bestellung mit Akte, nicht storniert, Bestellung
ab `paymentReminderFrom`, Zahlung nicht geklärt und nicht `refunded` (ab 1.18: nach voller Erstattung keine Erinnerung, auch nicht von Hand, und `next` ist `null`), `paymentReminderLevel` < 2:
- Stufe 1, sobald `paymentReminderDays1` Tage seit der Bestellung vergangen sind;
- Stufe 2, sobald `paymentReminderDays2` Tage seit der Bestellung **und** mindestens (Tage 2 − Tage 1, mindestens 1) Tage
  seit Stufe 1 vergangen sind (nachgeholte Erinnerungen kommen so nicht am selben Tag);
- je Lauf höchstens eine Stufe je Bestellung; jede Stufe einmal (die Stufe wird vor dem Ereignis gesetzt, gesichert gegen
  gleichzeitige Läufe). Nach Zahlung, Freigabe von Hand oder Stornierung kommt keine weitere; wird die Klärung später
  zurückgenommen, geht es mit der nächsten Stufe weiter.

**Von Hand** (Recht `ld_ordo.payment_release`): „Erinnerung senden“ (`payment/remind`, auch vor Ablauf der Tage und bei
ausgeschalteter Automatik) und „Zahlungsinformation erneut senden“ (`payment/resend-info`, z. B. für Bankverbindung, auch
bei Zahlarten aus E29). Grund optional, steht im Protokoll.
- „Erinnerung senden“ **zählt als nächste Stufe**: setzt `paymentReminderLevel` hoch und `paymentReminderAt`, damit die
  Automatik dieselbe Stufe nicht kurz danach noch einmal schickt (die nächste automatische richtet sich nach diesem
  Zeitpunkt, Regel oben).
- Ist die Stufe schon 2, geht die letzte Erinnerung **erneut** raus (`repeat` true): keine neue Stufe, keine weitere
  Aufgabe; nur `paymentReminderAt` wird nachgeführt.

**Ereignisse** (Flow Builder mit `order`, Empfänger Standard = Kunde der Bestellung; Werte unter dem Schlüssel `reminder`):

| Name | wann | `reminder` |
|---|---|---|
| `ordo.payment.reminder_due` | Erinnerung fällig (Automatik oder „Erinnerung senden“) | `{orderId, ordoOrderId, eventId, occurredAt, level (1\|2), final (bool, Stufe 2: Mail fragt „Möchten Sie Ihre Bestellung stornieren?“), manual (bool), repeat (bool, erneute letzte Erinnerung von Hand), daysSinceOrder, actor {type, userId, name}}` |
| `ordo.payment.info_requested` | „Zahlungsinformation erneut senden“ | wie oben mit `level` 0, `final` false, `manual` true, `repeat` false |

Mitgeliefert (Migration, aktiv, Vorhandenes bleibt unverändert): Mail-Typen `ld_ordo_payment_reminder` (eine Vorlage für
beide Stufen, Twig `{% if reminder.final %}`) und `ld_ordo_payment_info`, je de-DE/en-GB, und die Flows
„Ordo: Zahlungserinnerung an den Kunden“ und „Ordo: Zahlungsinformation an den Kunden“ (Aktion „E-Mail senden“).

**Aufgabe:** Wenn eine Erinnerung die Stufe 2 erreicht (Automatik oder von Hand), legt Ordo **einmal** die Aufgabe
`payment_open` „Zahlung klären“ (Bereich `service`) an; sie erledigt sich, wenn die Zahlung geklärt oder die Bestellung
storniert wird. Eine erneute letzte Erinnerung legt keine an. Ohne Erinnerungen entsteht keine Aufgabe; ist die Automatik
aus, legt sie nur die zweite Erinnerung von Hand an.

**Protokoll** (Automatik bzw. Benutzer): `payment_reminder_sent` (`message` z. B. „Zahlungserinnerung 1 gesendet“ bzw.
„Letzte Zahlungserinnerung (Stufe 2) gesendet – mit Frage nach Stornierung“, jeweils mit „(Automatik)“ bzw. „(von Hand)“,
erneut „Letzte Zahlungserinnerung (Stufe 2) erneut gesendet – …“, bei Hand mit Grund; `payload` {`level`, `final`,
`manual`, `repeat`, `eventId`, `reason`}) und `payment_info_sent` (`payload` {`eventId`, `reason`}).

**`GET …/payment`** ab 1.2 zusätzlich `reminder` {`level`, `lastAt`, `automatic` (Einstellung an), `next` {`level`,
`dueAt`} oder `null` (keine weitere fällig: geklärt, storniert, Stufe 2 erreicht oder Bestellung vor `paymentReminderFrom`)}.

**Offen für den Arbeitsplatz:** Knöpfe „Erinnerung senden“ und „Zahlungsinformation erneut senden“ (Akte), Anzeige der
Erinnerungsstufe und der nächsten Fälligkeit.

### 5.5 Zahlungsaufforderung bei Vorkasse (ab 1.8, F26, KONZEPT E31, mit Pecunia abgestimmt) — **entfällt ab 1.45 (5.28), jetzt Pecunia**

Bei Vorkasse bekommt der Kunde nach der Bestellung eine **Zahlungsaufforderung** (ohne Rechnungsnummer, mit Bankdaten,
„Zahlbar bis“ = Bestelldatum + 7 Tage und GiroCode). Den Beleg baut **Pecunia** als Shopware-Belegtyp
`ld_pecunia_payment_request`; Ordo **erzeugt** ihn nur – über Shopwares `DocumentGenerator` mit dem technischen Namen als
String, im Kontext der Bestellung (Sprache der Bestellung, dann Systemsprache). Ordo nutzt keine Pecunia-Klassen. Pecunia
verschickt keine Mail; sein Flow-Ereignis `pecunia.payment_request.created` ist nur für Dritte.

**Wann (Automatik):**
- Nach Bestelleingang (`checkout.order.placed`, nach dem Anlegen der Akte; ab 1.28 mit 10 Minuten Verzögerung, damit Online-Zahlarten im Kassenschritt erst bezahlen; nicht bei `in_progress`/`unconfirmed` und nicht bei „bezahlt“ nach 5.3.1, und nach dem Erzeugen des Belegs wird vor der Mail erneut geprüft), wenn die Zahlung am Tor auf den
  Zahlungseingang wartet: Zahlung vorhanden, Zahlart **nicht** aus E29 (`deferred` false), Status weder bezahlt
  (`paid`/`authorized`) noch gescheitert/storniert/erstattet, nicht „als bezahlt markiert“. Eine Freigabe von Hand ändert
  daran nichts (die Zahlung ist trotzdem offen).
- **Neu**, wenn sich der Bestellbetrag ändert (`order.written` der Live-Version, z. B. Bestellung im Admin bearbeitet) und
  schon eine Aufforderung erzeugt wurde: verglichen wird `amountTotal` (auf Cent) und Währung mit `paymentRequest`. Ist die
  Zahlung inzwischen eingegangen, entsteht keine neue.
- Fehlt der Belegtyp (Pecunia nicht installiert) oder Shopwares `DocumentGenerator`, lässt Ordo still aus – Log (info),
  kein Protokoll, kein Fehler für den Kunden. Fehler beim Erzeugen: Log (error), die Bestellung läuft weiter.

**Im Hintergrund (ab 1.12, F30 a):** Die Automatik (nach Bestelleingang, bei geändertem Betrag) erzeugt den Beleg nicht im Request, sondern über die Nachricht `PaymentRequestMessage` (Transport `async`). Idempotent über eine Sperre je Bestellung und den Schlüssel `payment_request:<orderId>:<Anlass>` (Anlass `order_placed`, bzw. `amount_changed:<Cent>:<Währung>`), gespeichert in `paymentRequest.key` und im `payload` des Protokolls (`key`, `queued`). Nach Bestelleingang geht danach genau einmal die Mail „Ordo: Zahlungsinformation“ mit dem Beleg hinaus (`payment_info_sent`, Automatik); die Bestellbestätigung enthält die Aufforderung nicht mehr. Bei geändertem Betrag entsteht nur ein neuer Beleg, ohne Mail. Ohne Message-Bus sofort.

**Von Hand** (`POST …/payment/request`, Recht `ld_ordo.payment_release`, Grund optional): erzeugt immer einen neuen Beleg,
auch bei gleichem Betrag und auch bei Zahlarten aus E29; nicht, wenn die Zahlung schon eingegangen ist.

**Akte und Protokoll:** Der Beleg hängt in Shopware an der Bestellung (Belege der Bestellung). Ordo merkt sich den letzten
in `ld_ordo_order.paymentRequest` und schreibt `payment_request_created` (Automatik bzw. Benutzer; `message` z. B.
„Zahlungsaufforderung erzeugt (Automatik): 123,45 EUR“, „Zahlungsaufforderung neu erzeugt – Betrag geändert (100,00 →
123,45 EUR)“, „… (von Hand): <Grund>“; `payload` {`documentId`, `documentNumber`, `amount`, `currencyIsoCode`,
`previousAmount`, `reason`, `manual`}).

**Mails:** Shopware hängt bei „Dokumente anhängen“ je Belegtyp nur den jüngsten Beleg an. Ordo trägt den Belegtyp in die
Aktion „E-Mail senden“ der mitgelieferten Flows „Ordo: Zahlungserinnerung an den Kunden“ und „Ordo: Zahlungsinformation an
den Kunden“ ein (`documentTypeIds`) – per Migration 1795001900, und falls Pecunia erst später kommt, beim ersten Erzeugen –
**nur bei unverändertem Flow** (genau die mitgelieferte Aktion, `documentTypeIds` leer, Empfänger Standard). Geänderte
Flows bleiben; dort trägt der Betrieb den Beleg im Flow Builder selbst ein.

**Offen für den Arbeitsplatz:** Knopf „Zahlungsaufforderung erzeugen“ und Anzeige/Download des letzten Belegs in der Akte.

### 5.6 Nummern (ab 1.9, Runde 24: F27 a, F28 a, umg-nummernkreis a)

**„Best.-Nr. - Pos.“ (F27 a).** Jede Position hat eine Nummer aus Bestellnummer und Position in der Kundenbestellung,
geschrieben mit Leerzeichen um den Bindestrich: „269453 - 1“.
- **Regel (gemeinsam mit LieferLotse `positionReference` ab 0.21.0):** Pos. = `order_line_item.position` der obersten
  Bestellposition (bei einer Kindposition die des obersten Elternteils), Live-Version. Shopware zählt ab 1 lückenlos über
  alle obersten Positionen, auch Zuschläge (Testshop: 41 Bestellungen geprüft; z. B. 10364: 1, 2 Produkte, 3 Verpackung) –
  so stimmt die Nummer mit Bestellung und Rechnung überein. Ist `position` leer oder < 1, gibt es keine Pos. (`positionIndex`
  `null`, `positionNumber` = nur die Bestellnummer). Stornierte Positionen behalten ihre Nummer (die Zeile bleibt).
- **Keine eigene Speicherung:** Ordo bildet die Nummer beim Lesen (Dienst `PositionNumber`). Am `ld_ordo_position` kommen
  `positionNumber` (string) und `positionIndex` (int oder `null`) als Laufzeitfelder bei jedem Lesen über die DAL mit, auch
  als Assoziation (Akte, Listen, Aufgaben mit `position`). Filtern/Sortieren über die DAL geht damit **nicht** – dafür
  `orderLineItem.position` bzw. die Suche unten.
- **Protokoll:** Einträge an einer Position beginnen ab 1.9 mit der Nummer, z. B. „269453 - 1: Versand gemeldet …“;
  `payload.positionNumber` dazu. Alte Einträge bleiben unverändert.
- **Mails:** `ordo.position.state_changed` (`position`) und `ordo.position.stage_changed` (`stage`) tragen
  `positionNumber` und `positionIndex`; die Zahlungsmails (`ordo.payment.reminder_due`, `ordo.payment.info_requested`)
  `reminder.positions[]` = `{positionId, positionNumber, positionIndex, label, quantity}` aller nicht stornierten Positionen
  nach `positionIndex`. Die mitgelieferten Vorlagen „Ordo: Zahlungserinnerung“ und „Ordo: Zahlungsinformation“ bekommen per
  Migration 1795002000 eine Liste „Ihre Positionen“ – nur, wenn ihr Text (je Sprache, HTML und Text) noch genau der
  mitgelieferte ist; geänderte Vorlagen bleiben, der Betrieb kann die Variable selbst einsetzen.

**Suche (`GET /search?term=`).** Findet Aufträge und Positionen; der Arbeitsplatz filtert damit seine Listen
(`equalsAny id`). Leerzeichen am Rand egal, Groß/klein egal.
- „269453 - 1“ und „269453-1“ (auch „269453 -1“, „269453- 1“ und mit Gedankenstrich „269453 – 1“) → die Position 1 der
  Bestellung 269453 und ihr Auftrag.
- „269453“ → der Auftrag (genaue Bestellnummer) und alle seine Positionen.
- Sonst Teiltreffer (mind. 2 Zeichen) in der Auftragsnummer des Lieferanten: Position (`supplierReference`) und
  Lieferantenbestellung (`ld_ordo_supplier_order.supplierReference`), z. B. „com-409914“ → Auftrag und betroffene Positionen.
- Eine Bestellnummer mit Bindestrich wird zuerst als ganze Nummer gesucht, dann als „Nummer - Pos.“.
- **Nummernschema Stand 2** (o25-1 b, Opus): `[ART[n]_]270001 - 1[-Version][_Datei]`. Ein Präfix aus 2–6 Buchstaben mit
  optionalem Zähler ab 2 und `_` (z. B. `REKLA_`, `REKLA2_`, `ND_`) und eine Datei-Endung `_a` werden abgeschnitten; eine
  Version `-2` direkt hinter der Pos. (ohne Leerzeichen) zählt nicht. Beispiele: „REKLA2_270001 - 1-3_a“, „ND_270001 - 1“,
  „270001 - 1-2“, „270001-1“ → 270001, Pos. 1; „REKLA_270001“ → Bestellung 270001. Nur „270001-1-2“ ohne jedes Leerzeichen
  ist uneindeutig: Ordo sucht nach der ganzen Nummer zuerst als (270001-1, Pos. 2), dann als (270001, Pos. 1).

#### 5.6.1 Eine Suche für alles (ab 1.41, W1)
Dieselbe Route `GET /search?term=` (Recht `ld_ordo_order:read`), nur ergänzt; `ordoOrderIds`/`positionIds` behalten ihre Bedeutung.
Reihenfolge der Suche:
1. **Laufzettel-Code** `LD:<Bestellnummer>[:<Pos.>]` (Opus-Laufzettel, Proba-Auftragsblatt; der Handscanner tippt wie eine
   Tastatur) wird zu „<Bestellnummer> - <Pos.>“ bzw. „<Bestellnummer>“; Groß/klein und Leerzeichen egal, „Ö“ statt „:“ (US-Scanner an
   deutscher Tastatur) geht auch. Danach wie bisher die **Nummern** (Abschnitt oben); ein Nummerntreffer beendet die Suche.
2. **Auftragsnummer des Lieferanten** (wie bisher, Teiltreffer).
3. **Sendungsnummer**: Teiltreffer ab 5 Zeichen in `order_delivery.tracking_codes` (Vectura spiegelt dort jede Sendung; LieferLotse-
   Sendungen über die Versandmeldung, 0.6/0.8).
4. **Kunde**: Kundennummer genau, Mailadresse genau, ab 3 Zeichen Teiltreffer in Firma und Name („Müller“, „Max Müller“, „Müller Max“).
5. **Opus** (nur wenn 1.–4. nichts finden und Opus 0.29 `JobStatusProvider::findByCode` anbietet): Job-ID (QR), Jobnummer
   (Strichcode), Grundnummer; je Eintrag die Position über `lineItemId`.

Treffer über Kunde oder Sendung bringen alle Positionen der Bestellung in `positionIds` (Listen filtern damit).
Neu `hits[]` (höchstens 20, Nummern- und Opus-Treffer zuerst, sonst neueste Bestellung zuerst):
`{ordoOrderId, orderId, orderNumber, orderDate, customer, customerNumber, match, matchText, positionId, opusJobId}` –
`match` = `order` | `position` | `opus` | `tracking` | `supplier` | `customer` (Fundstelle), `matchText` = was gefunden wurde
(Nummer, Sendungsnummer, Kunde mit Kundennummer), `positionId` nur bei genau einer getroffenen Position, `opusJobId` nur bei `opus`.
Ein Treffer → die Leiste öffnet die Akte direkt; mehrere → kurze Liste.

**Auftragsnummer des Lieferanten je Position (F28 a).** `ld_ordo_position.supplierReference` (max. 128 Zeichen oder `null`)
und `supplierReferenceSource` (`lieferlotse`, `manual` oder `null`).
- **Automatisch** aus Antworten von LieferLotse (Bestätigung und Versandmeldung): `items[].supplierReference` (ab
  LieferLotse 0.21.0, main 314220a) setzt die Position; sonst setzt
  `reference` der Meldung alle Positionen dieser Lieferantenbestellung, die noch **keine** Nummer haben. Eine von Hand
  gesetzte Nummer (`manual`) wird nie automatisch überschrieben; eine automatische kann eine neuere `items[]`-Nummer ersetzen.
- **Zuordnung der items (ab 0.21.0, gilt auch für Mengen und Sendungsnummern):** zuerst `items[].orderLineItemId` (LieferLotse
  löst sie aus der zurückgeschickten `items[].positionReference` „269453 - 1“ auf, sonst `null`), dann wie bisher
  `items[].position` bzw. Produktnummer. `positionReference` liest Ordo nur mit.
- **Von Hand** (`POST /position/{positionId}/supplier-reference`, `ld_ordo.editor`): setzen, ändern, leeren; Quelle danach
  `manual` (geleert: `null`, dann darf die Automatik wieder).
- **Protokoll** `supplier_reference_set` an der Position (Automatik bzw. Benutzer): „269453 - 1: Auftragsnummer des
  Lieferanten com-409914 (vorher: –)“, `payload` {`from`, `to`, `source`, `reason`, `messageId`}.
- Die bisherige `ld_ordo_supplier_order.supplierReference` bleibt unverändert.

**Bestellnummer mit Jahr (umg-nummernkreis a).** Einstellung `LdOrdo.config.orderNumberYear` (bool, Vorgabe aus, Karte
„Bestellnummern“, Hilfetext mit Beispiel). Geplanter Task `ld_ordo.order_number_year` (stündlich, am 1.1. bekommt höchstens die erste Stunde noch alte Nummern):
- Für jeden Nummernkreis des Typs `order` mit Muster `{n}`: Ziel = JJ0001 des laufenden Jahres (2027 → 270001). Ist das
  größer als `start`, setzt Ordo `start` auf das Ziel – **nur anheben, nie senken**; andere Muster bleiben.
- Shopware vergibt die nächste Nummer als max(`last_value` + 1, `start`) (IncrementSqlStorage, im Test geprüft): Im neuen Jahr
  beginnt es also bei JJ0001, sonst läuft es normal weiter.
- Log (notice) und Verlauf in `LdOrdo.orderNumberYear.history` (letzte 20: `{at, year, numberRangeId, from, to}`); ohne
  Auftrag gibt es kein Akte-Protokoll.
- Ab JJ9900 (`last_value` ≥ JJ9900 im laufenden Jahr) legt Ordo **einmal je Jahr** die Aufgabe `number_range_full`
  „Nummernkreis fast voll“ an (Bereich `chef`, `ordoOrderId` `null`, `data` {`year`, `lastValue`, `numberRangeId`}).
- Den Startwert 260001 im Testshop setzt die Umgebung, nicht Ordo.

**Offen für den Arbeitsplatz:** Anzeige der Nummer in Akte, Listen und Aufgaben, Suche über `search`, Feld
„Auftragsnummer des Lieferanten“ mit Protokoll, Einstellung und Anzeige „Bestellnummer mit Jahr“, Aufgaben ohne Auftrag.

### 5.7 Reklamationen (ab 1.10, Runde 25: F29 a, 29-1 a, 29-2 a, 29-3 c, 29-4 b; Entwurf zum Gegenlesen)

Grundlage: `fragenkatalog/VORSCHLAG-REKLAMATION.md` (Entscheidungen Runde 25) und `VORMERKUNG-AUSWERTUNGEN.md`. Ordo führt
die Reklamation; Partnerportal und Storefront-Kundenkonto (Formular, Liste, Detail), Opus (`REKLA_`-Job), LieferLotse
(Mängelrüge, Ersatzbestellung), Pecunia (Gutschrift, Erstattung) und Vectura (Ersatzsendung, Schadensmeldung) koppeln nur
lose (Dienste mit `on-invalid="null"`, Ereignisse, IDs ohne Fremdschlüssel). Ohne die anderen Plugins bleibt die
Reklamation in Ordo voll nutzbar: Mängelrüge, Neuproduktion und Regulierung dann „von Hand“ (Aufgabe).
Die Schnittstellen der anderen Plugins sind mit deren Sitzungen abgestimmt (5.7.15).

#### 5.7.1 Begriffe und Nummern
- **Reklamation** (`ld_ordo_complaint`) gehört zu einer Akte (`ordoOrderId`, `orderId`) und umfasst **eine oder mehrere
  Positionen** mit Menge (`ld_ordo_complaint_position`).
- **Referenz je Position** (Nummernschema Stand 2, o25-1 b): `REKLA[n]_<Best.-Nr. - Pos.>` mit der Nummer aus 5.6. Die
  erste Reklamation einer Position heißt `REKLA_270001 - 1`, die zweite `REKLA2_270001 - 1`, dann `REKLA3_…` – **der Zähler
  steht im Präfix**, gezählt über alle Reklamationen der Position (intern oder beim Lieferanten). „-2“ hinter der Pos. ist
  die Datenversion von Proba und gehört nicht zur Reklamation. Ordo vergibt die fertige Referenz; Opus übernimmt sie
  unverändert als `jobNumber` und zählt nicht selbst. Die Referenz ist fest (beim Anlegen gebildet und gespeichert).
  `counter` (1, 2, …) steht zusätzlich als Feld an der Reklamationsposition.
- **Nummer der Reklamation** (`number`) = Referenz der ersten betroffenen Position (kleinste Pos.); weitere Positionen
  stehen mit ihrer eigenen Referenz in `positions[]` (keine Anzeige „(+n)“).
- **Stabile Schlüssel** (für Auswertungen, nie umbenennen, Anzeigenamen nur über Snippets):
  - `problemType` (gemeinsame Liste mit LieferLotse und Vectura): `transport_damage` (Transportschaden), `print_error`
    (Druckfehler), `wrong_item` (falsche Ware), `wrong_quantity` (falsche Menge), `other` (Sonstiges) – das ist LieferLotses
    Satz –, dazu Ordos Ergänzung `wrong_config` (falsche Konfiguration, z. B. falsches Material oder Format). Ordo gibt den
    Schlüssel unverändert weiter; LieferLotse kennt ab 0.22.1 (d165f8a) alle sechs Werte (mit 0.22.0 erscheint
    `wrong_config` nur als Schlüssel). **Erweiterbar:** neue Schlüssel nur
    hinzufügen; Leser behandeln unbekannte Schlüssel wie `other` (Anzeige des Schlüssels).
  - `proposalType` (Vorschlag des Kunden): `reproduction`, `price_reduction` (mit Betrag **oder** `proposalPercent`),
    `credit_full`; `null` erlaubt (von Hand erfasst ohne Vorschlag).
  - `resolution` (Entscheidung): `reproduction`, `price_reduction` (mit Betrag oder `decisionPercent`), `credit_full`,
    `rejected`.
- **Beträge** (Vorschlag, Entscheidung, Regulierung) nach außen immer als `{net, gross, currency}` (Money-Format des
  Portals; der Shop ist B2B, Portal und Kundenkonto zeigen netto). Intern speichert Ordo netto **und** brutto
  (`…AmountNet`, `…AmountGross`, `currencyIsoCode`). Eingabe netto (Kunde) bzw. netto oder brutto (Kundenservice); Ordo
  rechnet mit dem Steuersatz der betroffenen Positionen um (mehrere Steuersätze anteilig nach Positionswert). An Pecunia
  geht brutto (`amount`), die Regulierung kommt aus Pecunias `amountNet`/`amountGross`/`currencyIsoCode`.
  - `origin`: `portal`, `storefront`, `staff`; `channel` (wie kam es herein): `portal`, `storefront`, `phone`, `mail`,
    `other` (bei `staff` Pflicht, sonst = origin).

#### 5.7.2 Status und Ablauf
| `state` | Bedeutung | Kunde sieht (`customerStatus`) |
|---|---|---|
| `submitted` | eingegangen | `submitted` |
| `supplier_notified` | Mängelrüge an den Lieferanten gesendet bzw. von Hand als gemeldet vermerkt (nur wenn mindestens eine Lieferanten-Position betroffen ist) | `in_review` |
| `supplier_decided` | Antwort des Lieferanten vom Kundenservice eingetragen | `in_review` |
| `in_review` | Ordo prüft | `in_review` |
| `waiting_for_customer` | Fotos bzw. genauerer Schadensbericht angefordert (Mail und Portal) | `waiting_for_customer` |
| `decided` | entschieden (`resolution`), Recht `ld_ordo.complaint_decide` | `accepted` bzw. `rejected` |
| `executing` | Ausführung läuft (Opus-Job, Ersatzbestellung, Pecunia) | `accepted` |
| `resolved` | erledigt | `resolved` (bzw. `rejected` bei `rejected`) |

Erlaubte Wechsel (alles andere 400 `LD_ORDO__INVALID`):
```
submitted ──notify_supplier──► supplier_notified ──supplier_decision──► supplier_decided ──review──► in_review
submitted ──review──► in_review                      (auch mit Lieferanten-Position, Grund Pflicht: „ohne Mängelrüge“)
in_review ──request_info──► waiting_for_customer ──Antwort des Kunden bzw. resume──► in_review
in_review | supplier_decided ──decide──► decided
decided ──(Automatik bzw. „Neuproduktion anstoßen“ / „Regulierung anstoßen“)──► executing ──(Rückmeldungen bzw. resolve)──► resolved
decided (rejected) ──► resolved   (sofort, beide Zeitpunkte gespeichert)
resolved ──reopen──► in_review    (Recht ld_ordo.complaint_decide, Grund Pflicht; Entscheidung bleibt bis zur neuen stehen)
jeder Status außer resolved ──resolve──► resolved (von Hand, Grund Pflicht, z. B. „Kunde zieht zurück“; `closeReason`)
```
- `decided` → `executing` automatisch, sobald eine Ausführung angestoßen ist (siehe 5.7.6/5.7.7); `executing` → `resolved`
  automatisch, wenn alle Ausführungen fertig sind: Neuproduktion = Ersatz versendet (`ld_vectura.shipment.shipped` mit
  `complaintId` bzw. Versandmeldung der Ersatzbestellung), Regulierung = `settle()` bzw. `pecunia.complaint.settled` mit
  `refundState` `done` bzw. danach `pecunia.refund.completed`. Ohne Plugin: von Hand `resolve`.
- **Jeder Wechsel** schreibt eine Zeile in `ld_ordo_complaint_history` (`fromState`, `toState`, `at`, `userId`, `userName`,
  `actorType` `staff|customer|automatic`, `reason`, `source` = Route bzw. Ereignisname) und ins Akte-Protokoll
  (`complaint_state_changed`, Text „REKLA_270001 - 1: in Prüfung → entschieden (Neuproduktion) – <Grund>“), und Ordo
  sendet `ordo.complaint.state_changed`.
- Zeitpunkte zusätzlich als Felder an der Reklamation (für Listen und Auswertungen): `submittedAt`, `supplierNotifiedAt`,
  `supplierDecidedAt`, `reviewStartedAt`, `decidedAt`, `executionStartedAt`, `resolvedAt` (jeweils das **erste**
  Erreichen; `reopen` setzt `resolvedAt` zurück, die Historie behält alles) und `stateChangedAt`.

#### 5.7.3 Fristen (29-3 c)
- Einstellungen (Karte „Reklamationen“): `LdOrdo.config.complaintDeadlineTransportDays` (int, Vorgabe **1**, „unverzüglich“)
  für `transport_damage`; `LdOrdo.config.complaintDeadlinePrintDays` (int, Vorgabe **2**) für `print_error`,
  `wrong_item`, `wrong_config`, `wrong_quantity`. `other` und unbekannte Schlüssel: keine Frist.
- Gezählt in **Werktagen** (Mo–Fr; bis 1.11 zählten Feiertage als Werktage; **ab 1.12, F32 a:** ohne gesetzliche Feiertage. `LdOrdo.config.complaintHolidayRegion` (Vorgabe `DE` = nur bundesweite Feiertage, sonst Bundesland mit dessen Feiertagen) und `LdOrdo.config.complaintExtraHolidays` (optionale Liste weiterer freier Tage, z. B. Betriebsferien)) ab `receivedAt` („erhalten am“,
  Datum, Pflicht für Kunden): Frist endet am Ende des n-ten Werktags danach (deutsche Zeit). Beispiel: erhalten Freitag
  4.12., Druckfehler → Frist bis Dienstag 8.12., 23:59.
- `deadlineAt` (Datum) und `late` (bool) setzt Ordo beim Anlegen aus `receivedAt` und `submittedAt`. Nach der Frist wird die
  Reklamation **trotzdem angenommen**, mit `late: true`; der Kunde sieht den Hinweis („Ihre Reklamation ging nach der
  Meldefrist ein; der Kundenservice prüft sie trotzdem.“), Bestätigungsmail und Portal zeigen ihn. Beim Ändern von
  `receivedAt`/`problemType` durch den Kundenservice rechnet Ordo neu (Protokoll).

#### 5.7.4 Fotos und Dateien (29-2 a)
- Kunden: **mindestens 1** Datei beim Anlegen (Hinweis „Je mehr Fotos, umso besser“); höchstens **10 je Einreichung**
  (Anlegen bzw. Antwort auf Rückfrage), **30 je Reklamation**; je Datei **20 MB**; Formate **JPG, PNG, HEIC/HEIF, PDF**
  (Prüfung am Inhalt, nicht nur an der Endung). Kundenservice: gleiche Grenzen, kein Mindestwert.
- Upload in Stücken wie Proba: `upload` (anmelden: `fileName`, `size`, `mimeType?`) → `{uploadId, chunkSize (5 MiB),
  chunks}` → `chunk/{index}` (0-basiert, beliebige Reihenfolge, wiederholbar) → `{received, missing[]}` → `complete` →
  `{uploadId, fileName, size, mimeType}`. 413 zu groß, 415 Format. Nicht verwendete Uploads löscht Ordo nach 24 h.
- Gespeichert als Shopware-Medien, **privat** (`private: true`, Ordner „Ordo Reklamationen“), verknüpft über
  `ld_ordo_complaint_media` (`mediaId`, `source` `customer|staff`, `commentId?`, `uploadedAt`). Ausgabe nur über Ordos
  Routen bzw. den Kundendienst (Prüfung der Zugehörigkeit), nie über öffentliche URLs.

#### 5.7.5 Kommentare (F29 a)
- `ld_ordo_complaint_comment`: `visibility` `internal|customer`, `authorType` `staff|customer|system`, `message` (max. 5000),
  `createdAt`, `authorUserId`/`authorCustomerId`. Dem Kunden zeigt Ordo nur `customer`-Kommentare; als Absender von
  `staff` steht **„Lohndruckerei“** (nie ein Mitarbeitername). Rückfrage (`request_info`) und Entscheidung mit Nachricht
  erzeugen je einen `customer`-Kommentar; Antworten des Kunden sind `customer`-Kommentare mit `authorType: customer`.

#### 5.7.6 Lieferanten-Positionen (F29 a, Anmerkung des Benutzers)
- Ist mindestens eine Position beim Lieferanten (`target: supplier`), geht die Reklamation **zuerst an den Lieferanten**:
  Aktion „Mängelrüge senden“ (`notify_supplier`) je Lieferant; danach Aufgabe `complaint_supplier_answer` (Kundenservice),
  bis die Antwort eingetragen ist (`supplier_decision`: `result` `accepted|partial|rejected`, `text`, optional
  `supplierReference` des Lieferanten für die Reklamation). Erst danach `review` und `decide` in Ordo.
- **Mängelrüge – mit LieferLotse abgestimmt (LieferLotse 0.22.0):** Ordo ruft lose (`$container->has()`)
  `Lohndruckerei\LieferLotse\Service\Complaint\SupplierComplaintService::notify(array $request, Context): TransportResult`.
  - `$request`: Pflicht `supplierId`, `orderId`, `reference` (`REKLA_270001 - 1`, Referenz der ersten Position dieses
    Lieferanten), `positions[{orderLineItemId, quantity, positionReference?, supplierReference?, label?}]`, `problemType`,
    `text` (Beschreibung des Kunden plus Hinweis des Kundenservice); optional `complaintId`, `mediaIds[]` (Fotos der
    Reklamation), `replyTo`, `recipients[]`, `cc[]`, `deadline` (YYYY-MM-DD; Ordo übergibt `deadlineAt` der Reklamation).
    Eine unvollständige Anfrage ergibt `failure` (nichts gesendet, Aufgabe `complaint_execute`). Es gibt kein
    `previewComplaint`/`sendComplaint` und kein `$options` an `build()`; die Mängelrüge läuft nur über `notify`.
  - LieferLotse wählt die Empfänger (Ansprechpartner „support“, dann „sales“, allgemeine E-Mail, E-Mail-Schnittstelle),
    Vorlage `ld_supplier_complaint` in der Sprache des Lieferanten; LieferLotse speichert nichts.
  - **Mindeststand LieferLotse 0.22.0** (sw6-lieferlotse main 53521a9); ältere Stände: nur `mode: manual`.
  - `details.mailMessageId` ist **derzeit immer `null`** – nicht darauf bauen. Schlüssel für Antworten ist die
    Reklamationsnummer im Betreff; LieferLotses Positionsleser versteht das Nummernschema (`REKLA2_270001 - 1`,
    `ND_270001 - 3-2_a`).
  - **Erfolg:** Ordo vermerkt `recipients`, `cc`, `subject`, `attachments` aus `details` in
    `supplierNotices` (Protokoll `complaint_supplier_notified`), Status `supplier_notified`, Aufgabe `complaint_supplier_answer`.
  - **`manualTask: complaint_by_phone_or_portal`** (kein Empfänger): nichts gesendet, Status bleibt `submitted`, Aufgabe
    `complaint_execute` „Mängelrüge telefonisch bzw. im Lieferantenportal melden“; danach vermerkt der Kundenservice
    `notify-supplier` mit `mode: manual` → `supplier_notified`.
  - **Fotos zusammen über 15 MB:** nichts gesendet, 400 mit Hinweis „Bitte weniger oder kleinere Fotos auswählen“
    (`mediaIds` in der Anfrage wählbar).
  - **`internal: true`** (Lieferant ist intern): keine Mängelrüge; Ordo behandelt die Position wie eine interne (Opus).
  - Ohne LieferLotse: nur `mode: manual`.
  Antworten des Lieferanten zur Mängelrüge trägt der Kundenservice ein (kein automatischer Eingang in 1.10).
- **Ersatzbestellung** bei `resolution: reproduction` an Lieferanten-Positionen (**mit LieferLotse abgestimmt**): Ordo
  bestellt wie eine Folgebestellung (normale Folgenummer, z. B. `270001-COMDATEK-3`, **kein** `REKLA_` in der
  Lieferantennummer), bestätigt mit LieferLotse 0.22.0:
  1. `build($order, $supplierId, $context, [lineItemIds])` – nur die reklamierten Positionen dieses Lieferanten;
  2. je Item `SupplierOrderItem::setQuantity(<reklamierte Menge>)` (mindestens 1, sonst `InvalidArgumentException`);
  3. `setNumber(<Folgenummer>)` und `setComplaintReference('REKLA_270001 - 1')` (Referenz der Reklamationsposition,
     ggf. `REKLA2_…`);
  4. `send()`.
  LieferLotse druckt „Ersatzlieferung … ohne Berechnung“ in Mail/XML/CSV/JSON; `positionReference` bleibt die der
  ursprünglichen Position. Fehlt `setQuantity` (`method_exists`, LieferLotse älter als 0.22.0): keine Automatik, nur
  Aufgabe `complaint_execute` „Ersatz beim Lieferanten bestellen“. Antworten ordnet der Eingang wie bisher über die
  Folgenummer zu. Ordo speichert die Ersatzbestellung in `ld_ordo_supplier_order`
  mit neuem Feld `complaintId` und **ändert den Status der Original-Position nicht**; ihre Versandmeldung setzt
  `replacement.shippedAt` der Reklamationsposition statt Status/Stand der Position (keine Mehrmenge).

#### 5.7.7 Neuproduktion intern (Opus) und Regulierung (Pecunia)
- **Neuproduktion:** Einstellung `LdOrdo.config.complaintReplacementAuto` (bool, **Vorgabe aus**): an = bei `decide` mit
  `reproduction` sofort anstoßen; aus = Knopf **„Neuproduktion anstoßen“** (`replacement`); bei `decide` kann
  `startReplacement: true|false` die Einstellung je Fall übersteuern. Ordo sendet je Position
  `ordo.complaint.replacement_requested` (5.7.9); Opus legt nur bei `target: internal` mit Mensura-Konfiguration einen
  `REKLA_`-Job an (express), Lieferanten-Positionen bestellt Ordo selbst nach 5.7.6. Ohne Opus bei interner Position (bzw.
  ohne `opus.job.created` mit dieser `complaintId`): Aufgabe `complaint_execute` (von Hand).
- **Ersatz zurücknehmen:** Wird eine Reklamation nach `replacement_requested` umentschieden (`reopen` + andere Entscheidung)
  oder per `resolve` ohne Ersatz geschlossen, sendet Ordo je betroffene Position `ordo.complaint.replacement_cancelled`;
  Opus storniert einen noch nicht gestarteten Job, sonst nur Warnung. Eine Ersatzbestellung beim Lieferanten storniert
  Ordo nicht automatisch (Aufgabe `complaint_execute` „Ersatzbestellung beim Lieferanten stornieren“).
- **Regulierung** (`price_reduction`, `credit_full`) – **mit Pecunia abgestimmt** (sw6-pecunia main 2377618,
  docs/INTEGRATION.md, Vertrag Reklamation 1.2): Ordo ruft nach `decide` (bzw. Knopf „Regulierung anstoßen“ nach einem
  Fehler) lose den Dienst `Lohndruckerei\Pecunia\Service\Complaint\ComplaintSettlementService` (öffentlich, als `object`
  über die ID, `on-invalid="null"`, ohne Pecunia-Klassen):
  `settle(string $complaintId, string $orderId, array $positions [{orderLineItemId, quantity}], string $type
  (price_reduction|credit_full), ?float $amount (brutto, Währung der Bestellung), ?float $percent (0 < p ≤ 100), string $reason,
  Context $context, ?string $complaintNumber = null)` – Einzelparameter; Ordo übergibt immer die Reklamationsnummer
  (`number`, z. B. `REKLA_270001 - 1`). Bei `price_reduction` genau eines von `amount`/`percent`,
  bei `credit_full` beide `null`.
  - Rückgabe (= Daten von `pecunia.complaint.settled`): `{documentId, documentNumber, documentType (credit_note|storno|null),
    documentTechnicalName (z. B. credit_note, zugferd_credit_note, zugferd_embedded_credit_note, storno, …), amountGross,
    amountNet, currencyIsoCode, refund (none|offset|mollie|transfer_pending), refundState (done|pending|failed)}`. Ordo
    speichert sie als `settlement` (Protokoll `complaint_settled`) und setzt `executing`.
  - **Idempotent je `complaintId`.** **Exception** = nichts gebucht: Reklamation bleibt `decided` (nicht `executing`),
    Protokoll, Aufgabe `complaint_execute` „von Hand regulieren bzw. erneut anstoßen“; „Regulierung anstoßen“ ist gefahrlos.
    Ohne Pecunia genauso. `$complaintNumber` = `number` der Reklamation.
  - `refund` `none`/`offset` (immer `done`) → Regulierung erledigt, **keine** Aufgabe, `resolved`. `pending` (Mollie bis zur
    Freigabe, pec-rekla2 b; Überweisung `transfer_pending`) bzw. `failed` → Aufgabe `complaint_refund_open` (Bereich
    `chef`; Link auf Pecunias Regulierungsseite: `data.releaseRoute` = `"ld.pecunia.settlement"`, `data.releaseUrl` =
    `#/ld/pecunia/settlement?state=pending&complaint=<number URL-kodiert>`, bei `refundState` `failed` `state=failed`;
    Seite ab Pecunia 0.8.0, Rechte `ld_pecunia.viewer` oder `ld_pecunia.refund` – die Administration zeigt den Link nur,
    wenn `$router.resolve` die Route kennt, sonst ohne Link), Reklamation bleibt
    `executing`. Ein erneutes `pecunia.complaint.settled` (z. B. `failed` → `transfer_pending`) überschreibt `settlement`;
    die Aufgabe bleibt eine (dedupeKey je Reklamation).
  - Ereignisse (Ordo hört nur auf die Namen): `pecunia.complaint.settled` (auch erneut, z. B. Mollie lehnt ab →
    `transfer_pending`; Ordo aktualisiert `settlement`), `pecunia.refund.released` (Protokoll `complaint_refund_released`),
    `pecunia.refund.completed` {complaintId, orderId, amountGross, currencyIsoCode, method mollie|transfer} → Protokoll,
    Aufgabe `complaint_refund_open` erledigt, `resolved`.
  - Gibt es eine Zahlungsaufforderung und ist noch nicht bezahlt, erzeugt Ordo nach `settle()` eine neue (5.5).
- Die Kundenmail zur Entscheidung schickt Ordo (5.7.10) nach dem Aufruf von `settle()`; der Beleg hängt **über seine
  `documentId`** an (nicht über den Belegtyp, der je nach Rechnung wechselt), siehe 5.7.10.

#### 5.7.8 Vectura
Mit Vectura abgestimmt (Vectura-Entwurf a530294, sendungen.md Abschnitt 7):
- **Transportschaden:** Beim Anlegen mit `problemType: transport_damage` (und bei Änderung darauf) sendet Ordo
  `ordo.complaint.transport_damage`; die Werte stehen **unter `getValues()['complaint']`** (wie bei den übrigen
  `ordo.complaint.*`): {complaintId, complaintNumber, orderId, positions[{orderLineItemId, positionReference, quantity}],
  shipmentIds[] (aus Vecturas `forOrder` nach `orderLineItemId`, sonst leer), receivedAt, eventId}. Vectura liest
  `complaint` (die oberste Ebene nur als Rückfall), zeigt Frist und Datenblock.
- `ld_vectura.damage.reported` {complaintId, shipmentId, reportedAt, carrierReference, Bezug (orderId, orderLineItemIds),
  eventId, actor} speichert Ordo als `damageReports[]` an der Reklamation (Protokoll `complaint_damage_reported`);
  Duplikate erkennt Ordo an der `eventId`.
- **Ersatz aus Neuproduktion versenden (ab 1.38.2, Testtag R-1):** Meldet Opus `opus.job.finished` für den Ersatz-Job, setzt Ordo
  `replacement.readyAt` (versandbereit, Protokoll „Ersatz-Job fertig, versandbereit“). Die Original-Position ändert sich nicht. Vectura
  liest die offenen Ersatzteile über `ordo.shipping_overview::replacementsReady` (5.15.7), zeigt sie in „Zu versenden“ und legt die
  Sendung an der ursprünglichen Bestellung mit `complaintId`/`complaintNumber` an; `ld_vectura.shipment.shipped` schließt den Ersatz ab
  (unten). Opus legt dafür keine Sendung selbst an.
- **Ersatzsendung:** Ordo (Ersatzbestellung beim Lieferanten) bzw. Opus melden die Sendung über `registerExternal` mit
  `complaintId` und `complaintNumber` an der **ursprünglichen** Bestellung. `ld_vectura.shipment.shipped` und
  `ld_vectura.shipment.cancelled` tragen dann `complaintId` und zählen nicht zum Lieferstatus. Ordo ordnet sie **der
  Reklamation** zu (`replacement.shippedAt`, Sendungsnummern an der Reklamationsposition; `cancelled` nur Protokoll) und
  zählt sie **nicht** zur Menge der Position (keine Mehrmenge, kein Stand, Regel 7).

#### 5.7.9 Ereignisse (Flow Builder, `ScalarValuesAware` wie die übrigen `ordo.*`)
Die Werte stehen je Ereignis unter einem Schlüssel von `getValues()`: `complaint` bei `created`, `state_changed`,
`info_requested`, `decided` und `transport_damage`; `replacement` bei `replacement_requested` und `replacement_cancelled` (also `getValues()['complaint']` bzw.
`getValues()['replacement']`; die oberste Ebene nur als Rückfall).
Jedes Ereignis trägt eine `eventId` (für Duplikate beim Empfänger).
| Ereignis | Daten | Wofür |
|---|---|---|
| `ordo.complaint.created` | `complaint` {id, number, orderId, orderNumber, origin, channel, problemType, late, deadlineAt, receivedAt, proposalType, positions[{orderLineItemId, positionNumber, reference, label, quantity, target}]} | Bestätigungsmail an den Kunden, Mail an Mitarbeiter, Portal |
| `ordo.complaint.state_changed` | `complaint` + `fromState`, `toState`, `customerStatus`, `resolution`, `reason` | Portal („Wartet auf Sie“), Auswertung |
| `ordo.complaint.info_requested` | `complaint` + `message` (an den Kunden) | Mail „Bitte weitere Fotos/Angaben“ |
| `ordo.complaint.decided` | `complaint` + `resolution`, `decisionAmount`, `decisionPercent`, `message` (an den Kunden, optional), ab 1.39 `replacementDueDate` (`YYYY-MM-DD`, Ersatztermin bei `reproduction`, sonst `null`) | Mail mit Entscheidung; ab 1.39 „Die Lieferung ist voraussichtlich am …“ |
| `ordo.complaint.replacement_requested` | `replacement` je Position: `eventId`, `complaintId`, `complaintNumber`, `orderId`, `orderLineItemId`, `positionNumber`, `baseNumber` (Best.-Nr. - Pos., z. B. `270001 - 1`), `reference` (fertige Referenz mit Zähler, z. B. `REKLA2_270001 - 1`; Opus übernimmt sie als `jobNumber`), `counter`, `quantity` (**Stück**), `reason` (Text), `problemType`, `target` (`internal` \| `supplier`), `dueDate` (YYYY-MM-DD oder `null` = Termin der Originalposition), `requestedAt` | Opus (`REKLA_`-Job, nur `internal` mit Mensura-Konfiguration), Dritte |
| `ordo.complaint.replacement_cancelled` | `replacement`: `eventId`, `complaintId`, `orderLineItemId`, `reference`, `reason` | Opus storniert einen noch nicht gestarteten Job, sonst Warnung (5.7.7) |
| `ordo.complaint.transport_damage` | siehe 5.7.8 | Vectura |
Ordo hört (nur Namen als String, ohne Plugin nie aufgerufen): `opus.job.created|started|finished|cancelled` und
`opus.step.blocked|problem_reported` – ab Opus 0.14 tragen alle `opus.*`-Ereignisse mit Jobbezug `baseNumber`, `kind`,
`counter`, `version`, `jobId` und `complaintId`. Opus-Jobnummern sind nur unter den nicht abgebrochenen Jobs eindeutig
(nach einem Abbruch bekommt ein neuer Job wieder `270001 - 1`); Ordo ordnet deshalb über `jobId` zu, nie nur über die
Nummer, bei Reklamationen über `complaintId` + `jobId` (Protokoll; `created` verknüpft `jobId` und `jobNumber`
mit `replacement`, `cancelled` → Aufgabe `complaint_execute`), `ld_vectura.shipment.shipped|cancelled` (5.7.8),
`ld_vectura.damage.reported`, `pecunia.complaint.settled`, `pecunia.refund.released`, `pecunia.refund.completed`.

#### 5.7.10 Mails (Flow Builder, Mail-Vorlagen wie 5.4)
Mitgeliefert (Migration, Vorlagen de/en, Flows aktiv): „Ordo: Reklamation eingegangen“ (Kunde, mit Nachfrist-Hinweis
bei `late`), „Ordo: Reklamation – Rückfrage“ (Kunde, Nachricht + Link ins Konto/Portal), „Ordo: Reklamation entschieden“
(Kunde, Ergebnis + Nachricht, ggf. Gutschrift), „Ordo: Neue Reklamation“ (Mitarbeiter, Empfänger ab 1.43.4 das Postfach
des Shops aus den Stammdaten `core.basicInformation.email`, ohne Adresse wie bisher Shop-Admin; im Flow änderbar). Nicht sichtbare Reklamationen (`visibleToCustomer: false`) bekommen keine Kundenmails.
**Beleg als Anhang (Pecunia 1.1):** Die Flow-Aktion „Mail senden“ hängt über `documentTypeIds` nur den jüngsten Beleg je
Typ an. Für „Reklamation entschieden“ gibt Ordo deshalb die `documentId` aus `settle()` gezielt mit: Ordo löst
`ordo.complaint.decided` mit einem Context aus, der Shopwares Erweiterung `MailSendSubscriberConfig` (Name
`SendMailAction::MAIL_CONFIG_EXTENSION`) mit `documentIds = [documentId]` trägt – so hängt Shopwares `SendMailAction`
genau diesen Beleg an (derselbe Weg wie Shopwares „Beleg senden“). Der mitgelieferte Flow hat keine `documentTypeIds`.
Ohne Beleg (`documentId` `null`) keine Anlage. Die Daten des Ereignisses tragen zusätzlich `documentIds[]`,
`documentNumber` und `documentTechnicalName` (für Texte in der Vorlage).

#### 5.7.11 Aufgaben (5.1)
`complaint_review` „Reklamation prüfen“ (Bereich `service`, je Reklamation; erledigt bei `decide`/`resolve`),
`complaint_supplier_answer` „Antwort des Lieferanten eintragen“ (`service`, nach `notify_supplier`),
`complaint_execute` „Reklamation ausführen“ (`service`, ohne Opus/Pecunia oder bei Fehlern), `complaint_refund_open`
„Erstattung offen“ (`chef`, bei `refundState` `pending`/`failed`, mit `data.releaseRoute` `ld.pecunia.settlement` und `data.releaseUrl` wie 5.7.7, Pecunia ab 0.8.0). Schlüssel je Reklamation (`dedupeKey` `complaint:<complaintId>`), Aufgaben hängen an der Akte.
Ab 1.40 (B1, 5.23) legt Ordo `complaint_execute` zusätzlich an: Entscheidung „Neuproduktion“ ohne angestoßenen Ersatz (`data.step` `replacement_start`,
erledigt beim Anstoßen); `opus.step.problem_reported` eines Ersatz-Jobs (`data.step` `replacement_opus_problem`, `jobId`; erledigt durch
`opus.step.unblocked` desselben Jobs); Vectura `ld_vectura.shipment.cancelled` einer Ersatzsendung (`replacement_shipment_cancelled`, erledigt beim
nächsten `shipped`) und `ld_vectura.shipment.exception` einer Ersatzsendung (`replacement_shipment_exception`, Protokoll `complaint_replacement_shipment_exception`).
Eine schon offene `complaint_execute` derselben Reklamation bleibt (eine je Reklamation).

#### 5.7.12 Admin-Routen (Präfix `/api/_action/ld-ordo`)
Neue Rechte: `ld_ordo.complaint` („Reklamationen bearbeiten“: anlegen, ändern, kommentieren, Mängelrüge, Rückfrage,
ausführen, abschließen) und `ld_ordo.complaint_decide` („Reklamationen entscheiden“, ohne Betragsgrenze, setzt
`ld_ordo.complaint` voraus). Lesen: `ld_ordo_complaint:read` (in `ld_ordo.viewer`).
| Methode, Pfad | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /order/{ordoOrderId}/complaint-options` | `ld_ordo_complaint:read` | – | `{positions[{positionId, orderLineItemId, positionNumber, label, quantity, target, supplierId, complained (Menge in offenen Reklamationen)}], problemTypes[{key, label}], proposalTypes[{key, label}]` (Anzeigenamen in der Sprache des Context, de-DE/en-GB)`, deadlineDays{transport, print}, deadlines[{problemType, until, late}]` (nur mit `?receivedAt=`)`, limits{maxFiles, maxFilesTotal, maxSize, types[]}}` – `types[]` = kleingeschriebene Dateiendungen ohne Punkt (`jpg`, `jpeg`, `png`, `heic`, `heif`, `pdf`), keine MIME-Typen (Klarstellung 1.50.4, Volltest 3 W-16) |
| `POST /order/{ordoOrderId}/complaint` | `ld_ordo.complaint` | `{positions[{positionId, quantity}], problemType, description, receivedAt?, channel, proposal?{type, amountNet?\|amountGross?, percent?}, uploadIds[], visibleToCustomer? (Vorgabe true), comment?}` | Reklamation (wie `GET`) |
| `GET /complaint/{complaintId}` | `ld_ordo_complaint:read` | – | Reklamation mit `positions`, `media[{id, fileName, mimeType, size, source, uploadedAt}]`, `comments`, `history`, `allowedActions[]`, `settlement`, `damageReports`, `replacements` |
| `POST /complaint/{complaintId}/update` | `ld_ordo.complaint` | Teilmenge von `{problemType, description, receivedAt, visibleToCustomer, proposal}`, `reason` | Reklamation; Protokoll alt→neu |
| `POST /complaint/{complaintId}/comment` | `ld_ordo.complaint` | `{visibility, message, uploadIds[]?}` | Kommentar |
| `POST /complaint/{complaintId}/notify-supplier` | `ld_ordo.complaint` | `{supplierId, mode: send\|manual, note?, mediaIds[]?}` (`send` über LieferLotse 0.22.0, `manual` = von Hand gemeldet; 400 bei Fotos über 15 MB) | Reklamation |
| `POST /complaint/{complaintId}/supplier-decision` | `ld_ordo.complaint` | `{supplierId, result, text, supplierReference?}` | Reklamation |
| `POST /complaint/{complaintId}/review` | `ld_ordo.complaint` | `{reason?}` (Pflicht, wenn Mängelrüge übersprungen) | Reklamation |
| `POST /complaint/{complaintId}/request-info` | `ld_ordo.complaint` | `{message}` (Pflicht, an den Kunden) | Reklamation |
| `POST /complaint/{complaintId}/resume` | `ld_ordo.complaint` | `{reason}` | zurück zu `in_review` ohne Antwort des Kunden |
| `POST /complaint/{complaintId}/decide` | `ld_ordo.complaint_decide` | `{resolution, reason, amountNet?\|amountGross?, percent?, messageToCustomer?, startReplacement?, dueDate?}` | Reklamation |
| `POST /complaint/{complaintId}/replacement` | `ld_ordo.complaint` | `{reason?}` „Neuproduktion anstoßen“ | Reklamation |
| `POST /complaint/{complaintId}/settle` | `ld_ordo.complaint` | `{reason?}` „Regulierung anstoßen“ (erneut, nach Fehler) | Reklamation |
| `POST /complaint/{complaintId}/resolve` | `ld_ordo.complaint` | `{reason}` | Reklamation |
| `POST /complaint/{complaintId}/reopen` | `ld_ordo.complaint_decide` | `{reason}` | Reklamation |
| `POST /complaint/upload`, `PUT /complaint/upload/{uploadId}/chunk/{index}`, `POST /complaint/upload/{uploadId}/complete` | `ld_ordo.complaint` | wie 5.7.4 | wie 5.7.4 |
| `POST /complaint/{complaintId}/media` | `ld_ordo.complaint` | `{uploadIds[]}` | Reklamation |
| `GET /complaint/{complaintId}/media/{mediaId}` | `ld_ordo_complaint:read` | – | Datei (privat, `Content-Disposition`) |
Liste im Arbeitsplatz über die DAL (`ld_ordo_complaint`, Filter `state`, `problemType`, `resolution`, `late`, `origin`,
Assoziationen `positions`, `ordoOrder.order`); Suche über `search` (5.6) findet ab 1.10 auch `REKLA_…` und `REKLA2_…`
(Präfix wird abgeschnitten) sowie die Reklamationen der gefundenen Positionen.

#### 5.7.13 Kundendienst für Partnerportal und Storefront (29-1 a)
Öffentlicher Dienst `ordo.complaint_customer` (Alias, `on-invalid="null"` beim Aufrufer). Zugehörigkeit wie Proba: eine
Bestellung gehört dem Aufrufer, wenn `orderCustomer.customerId` in `$customerIds` liegt (Portal: Kunden des Firmenkontos;
Kundenkonto: der angemeldete Kunde). Rechte, Bereich und Konto prüft der Aufrufer. Fremde/unbekannte IDs → „nicht gefunden“.
- **Mit Partnerportal abgestimmt (Nachtrag 2026-12-06):** Portal und Storefront rechnen nichts selbst: Status, Fristen und
  Listen kommen fertig aus dem Dienst. Hersteller bzw. Lieferanten erscheinen nie (auch nicht `supplier_notified`/`_decided`,
  die als `in_review` gelten).
- `options(string $orderId, array $customerIds, Context, ?string $receivedAt = null)` → `{positions[{orderLineItemId,
  positionNumber, label, quantity, complained}], problemTypes[{key, label}], proposalTypes[{key, label}], deadlines[{problemType,
  until, late}]` (nur mit `receivedAt`; `until` = Datum oder `null` ohne Frist)`, limits{minFiles 1, maxFiles, maxFilesTotal,
  maxSize, types[]}, photoHint}` (`types[]` = kleingeschriebene Dateiendungen ohne Punkt, z. B. `jpg`, keine MIME-Typen; der Server
  prüft beim Hochladen ebenfalls die Endung) – Anzeigenamen in der Sprache des Context (de-DE/en-GB).
- **Ab 1.16** je Position zusätzlich `complainable` (bool) und `notComplainableReason` (`not_shipped` \| `cancelled` \|
  `fully_complained` \| `null`), siehe 5.7.13a.
- `deadline(string $problemType, string $receivedAt, Context)` → `{until, late}` (einzeln, z. B. beim Ändern im Formular).
  Die Werktagsrechnung gibt es nur in Ordo.
- `uploadStart(array $customerIds, array $file)`, `uploadChunk(string $uploadId, int $index, string $bytes, array $customerIds)`,
  `uploadComplete(string $uploadId, array $customerIds)` → wie 5.7.4.
- `create(array $customerIds, array $input, Context)` mit `{orderId, positions[{orderLineItemId, quantity}], problemType,
  description (Pflicht, 10–5000 Zeichen), receivedAt (**Pflicht**, Datum, nicht in der Zukunft, nicht vor dem Bestelldatum),
  proposal?{type, amountNet?|percent?}, uploadIds[] (mind. 1), origin portal|storefront, actor{customerId, name}}` →
  Kundenansicht. `createdBy` ist `actor.name` (Name des angemeldeten Portal-Benutzers bzw. Kunden); Kollegen des
  Firmenkontos sehen ihn.
- `list(array $customerIds, array $filter{status?, page, limit}, Context)` → `{items[{id, number, orderId, orderNumber,
  customerStatus, late, nextAction, positions[{reference, label}], createdAt, updatedAt}], total, page, limit}`; nur
  `visibleToCustomer`; `status` filtert nach **`customerStatus`** (nicht nach `state`).
- `view(string $complaintId, array $customerIds, Context)` → Kundenansicht: `{id, number, orderId, orderNumber,
  customerStatus (fertig zugeordnet: submitted|in_review|waiting_for_customer|accepted|rejected|resolved), deadline{until,
  late} (`until` = intern `deadlineAt`), problemType{key, label}, proposal{key, label, amount{net, gross, currency}?, percent?},
  receivedAt, description, resolution{key, label} (ab decided), decisionAmount{net, gross, currency}, decisionPercent,
  settlement{documentNumber, amount{net, gross, currency}, refund, refundState}, replacements[{reference, shippedAt,
  trackingCodes}], positions[{orderLineItemId, positionNumber, reference, label, quantity}], comments[] (nur customer,
  Absender „Lohndruckerei“ bzw. Name des Kunden), media[] (nur Dateien des Kunden und solche, die der Kundenservice an einen
  `customer`-Kommentar hängt), createdBy (Anzeigename; bei staff „Kundenservice“), origin, createdAt, updatedAt, nextAction (reply bei
  waiting_for_customer, sonst null)}`. Keine internen Notizen, keine Mitarbeiternamen, keine Preise außer den
  Regulierungsbeträgen.
#### 5.7.13a Eingabefehler und reklamierbare Positionen (ab 1.16, freigegeben 2026-12-09, mit Partnerportal abgestimmt)
Benutzer 09.12. (über Umgebung): „bis zum Test alles so weit wie möglich“. Nur ergänzt, bestehende Aufrufer laufen weiter.
- **Eingabefehler:** Der Dienst wirft weiter `\InvalidArgumentException` mit demselben Text, jetzt als Unterklasse
  `Lohndruckerei\Ordo\Service\ComplaintInputException` mit `getErrorCode(): string` und `getField(): ?string` (Pfad im
  Eingabe-Array, Punkte für Ebenen, z. B. `description`, `receivedAt`, `positions.0.quantity`, `uploadIds`,
  `proposal.amountNet`). Die Store-API antwortet 400 mit `{"errors":[{"code", "detail", "source":{"pointer":"/<field mit />"}}]}`.
  Codes:
  | Code | Feld | Wann |
  |---|---|---|
  | `LD_ORDO__COMPLAINT_REQUIRED` | jeweiliges Feld | Pflichtfeld fehlt |
  | `LD_ORDO__COMPLAINT_INVALID_VALUE` | jeweiliges Feld | Wert nicht erlaubt (Schlüssel, Format, Länge) |
  | `LD_ORDO__COMPLAINT_DESCRIPTION_TOO_SHORT` | `description` | weniger als 10 Zeichen |
  | `LD_ORDO__COMPLAINT_RECEIVED_IN_FUTURE` | `receivedAt` | Datum in der Zukunft |
  | `LD_ORDO__COMPLAINT_RECEIVED_BEFORE_ORDER` | `receivedAt` | vor dem Bestelldatum |
  | `LD_ORDO__COMPLAINT_POSITION_UNKNOWN` | `positions.<n>.orderLineItemId` | Position gehört nicht zur Bestellung |
  | `LD_ORDO__COMPLAINT_POSITION_NOT_COMPLAINABLE` | `positions.<n>.orderLineItemId` | Position (noch) nicht reklamierbar |
  | `LD_ORDO__COMPLAINT_QUANTITY_INVALID` | `positions.<n>.quantity` | Menge kleiner 1 oder größer als die Positionsmenge |
  | `LD_ORDO__COMPLAINT_UPLOAD_MISSING` | `uploadIds` | kein Foto (bei `create` mindestens eins) |
  | `LD_ORDO__COMPLAINT_UPLOAD_UNKNOWN` | `uploadIds.<n>` | Upload unbekannt, abgelaufen oder fremd |
  | `LD_ORDO__COMPLAINT_ACTOR_FOREIGN` | `actor.customerId` | Kunde gehört nicht zum Konto |
  Dieselben Codes gelten bei `reply` (Felder `message`, `uploadIds`, `uploadIds.<n>`).
  „Nicht gefunden“ (`\OutOfBoundsException`) und „nicht erlaubt“ (`\DomainException`, z. B. `reply` ohne Rückfrage) bleiben, wie sie sind.
- **Reklamierbar** ist eine Position beim Kunden, wenn sie versendet ist (Status `shipped` oder `delivered`, oder bei
  Teilversand mindestens ein Teil gemeldet) und nicht storniert. Gründe sonst: `not_shipped`, `cancelled`,
  `fully_complained` (die ganze Menge steckt schon in offenen Reklamationen). `create` lehnt nicht reklamierbare Positionen mit
  `LD_ORDO__COMPLAINT_POSITION_NOT_COMPLAINABLE` ab. Der Kundenservice im Admin legt weiter jede Position an (5.7.4).
- **`options` für den Knopf „Reklamieren“:** `options` geht ohne `receivedAt` (dann ohne `deadlines`) und ist billig genug für
  einen Aufruf je Detailansicht (zwei Abfragen je Bestellung). Portal und Shop nehmen `complainable` als einzige Regel.
  Bestellung ohne Ordo-Akte oder fremd: `\OutOfBoundsException` („Bestellung nicht gefunden“) wie bisher; dann gibt es keinen Knopf.
- Abgestimmt mit Partnerportal am 2026-12-09.

- Kommentare in der Kundenansicht: `comments[{id, message, createdAt, author}]` mit `author` „Lohndruckerei“ (Kundenservice)
  bzw. Name des Kunden; interne Kommentare nie.
- `reply(string $complaintId, array $customerIds, array $input{message, uploadIds[]}, Context)` → eigener Aufruf zum Nachreichen von Text und Fotos, nur in
  `waiting_for_customer`; setzt `in_review`, Kommentar und Fotos, Aufgabe `complaint_review` wieder offen.
- `media(string $complaintId, string $mediaId, array $customerIds, Context)` → `{stream, fileName, mimeType, size}`.
- **Storefront** (29-1 a): Ordo-eigene Store-API-Routen unter `/store-api/ld-ordo/account/complaint…` rufen denselben
  Dienst mit dem angemeldeten Kunden auf (store-api.yaml 0.3); Formular, Liste und Detail im Kundenkonto baut
  Ordo-Frontend.

#### 5.7.14 Datenmodell (Auswertbarkeit, VORMERKUNG-AUSWERTUNGEN)
- `ld_ordo_complaint`: `id`, `ordoOrderId`, `orderId`, `orderVersionId`, `number`, `problemType`, `description`,
  `receivedAt`, `deadlineAt`, `late`, `proposalType`, `proposalAmountNet`, `proposalAmountGross`, `proposalPercent`,
  `origin`, `channel`,
  `createdByCustomerId`, `createdByUserId`, `createdByName`, `visibleToCustomer`, `state`, `resolution`, `decisionReason`,
  `decisionAmountNet`, `decisionAmountGross`, `decisionPercent`, `currencyId`, `currencyIsoCode`, `decidedByUserId`, `closeReason`, Zeitpunkte aus 5.7.2,
  `replacementShippedAt`, `settlement` (JSON), `supplierNotices` (JSON je Lieferant `{supplierId, mode, sentAt, userId,
  result, text, decidedAt, supplierReference}`), `damageReports` (JSON), `customFields`, `createdAt`, `updatedAt`.
- `ld_ordo_complaint_position`: `id`, `complaintId`, `positionId`, `orderLineItemId`, `reference`, `counter` (int ≥ 1,
  Zähler im Präfix der Referenz: 1 → `REKLA_`, 2 → `REKLA2_`, …),
  `positionNumber`, `positionIndex`, `label` (Schnappschuss), `quantity`, `target`, `supplierId`, `shipmentIds` (JSON), `replacement` (JSON
  `{kind opus|supplier, jobId?, jobNumber?, supplierOrderId?, requestedAt, dueDate?, cancelledAt?, shippedAt?, shipmentIds[],
  trackingCodes[]}`), `lineTotalNet`, `lineTotalGross` (Schnappschuss für Auswertungen).
- `ld_ordo_complaint_comment`, `ld_ordo_complaint_media`, `ld_ordo_complaint_history` wie oben;
  `ld_ordo_supplier_order.complaintId` (neu, `null`).
- Durchlaufzeiten (z. B. eingegangen → entschieden, entschieden → erledigt) lassen sich aus den Zeitpunkten bzw. der
  Historie berechnen; Schlüssel statt Texte; Bezug über `positionNumber`/`orderLineItemId`.
- Migrationen ab 1795002100.

#### 5.7.15 Offen für den Arbeitsplatz und Abstimmung
Arbeitsplatz: Liste „Reklamationen“ (Filter, Chip „nach Frist“), Reklamation in der Akte (Anlegen von Hand mit Fotos,
Kommentare intern/an Kunden, Aktionen nach `allowedActions`), Einstellungen, Snippets. Gegenlesen: Partnerportal
(5.7.1–5.7.5, 5.7.13), Opus (5.7.7, 5.7.9, Opus 0.14), Pecunia (5.7.7, Pecunia 1.2), Vectura (5.7.8, a530294) und
LieferLotse (5.7.6, 0.22.0) haben gegengelesen; ihre Rückmeldungen sind eingearbeitet (2026-12-06).

### 5.8 Kommunikation in der Akte (ab 1.14, freigegeben 2026-12-09, KONZEPT E26, LieferLotse-E3b/E3c; Bau nach der Testphase)
Benutzer 2026-12-09: „Vertrag jetzt entwerfen (Empf.)“. Gebaut wird erst nach der Testphase. Grundlage:
LieferLotse `docs/KONZEPT-EINGANG.md`, Abschnitt „Umfang E3“ (freigegeben 2026-12-03, Variante a). Ordo liest kein
Postfach: LieferLotse holt die Mails ab, ordnet Lieferant und Bestellung zu und meldet jede Mail. Ordo hängt sie an die
Akte und schreibt aus der Akte an den Lieferanten, verschickt wird über LieferLotse. Kundenmails (Shopware-Mails aus
Flows) kommen in Teil B dazu. Nichts davon geht in die Store-API, Kunden sehen keine Lieferanten-Mails.

#### 5.8.1 Entity `ld_ordo_message` (nur lesen, Admin-API)
| Feld | Inhalt |
|---|---|
| `id`, `ordoOrderId` | Akte; `null`, solange die Mail nicht zugeordnet ist (`status` `unassigned`) |
| `positionIds` | Positionen, wenn bekannt (über `supplierOrderId` bzw. Positionsangabe „Best.-Nr. - Pos.“), sonst `[]` |
| `direction` | `in` \| `out` |
| `channel` | `mail` (weitere Kanäle später, z. B. `phone` als Notiz von Hand) |
| `counterpart` | `supplier` \| `customer` |
| `supplierId`, `supplierOrderId` | Lieferant (LieferLotse) und Ordo-Lieferantenbestellung, IDs ohne Fremdschlüssel |
| `subject`, `from`, `to[]`, `cc[]` | Kopfzeilen (Adressen als Text). `from`, `subject` und `textExcerpt` sind Fremdtext: die Akte zeigt sie nur als Text, nie als HTML |
| `occurredAt` | Datum der Mail, ISO 8601 mit Zeitzone |
| `textExcerpt` | Klartext, höchstens 2.000 Zeichen (von LieferLotse gekürzt bzw. aus dem gesendeten Text) |
| `attachments[]` | `{index, name, size, mimeType, evaluated, downloadable}`; `evaluated` = LieferLotse hat den Anhang als AB/Versandmeldung ausgewertet; `downloadable` = über `attachment()` abrufbar (nur pdf, png, jpg, jpeg, tif, tiff, gif, csv, xml, json, txt, zip, docx, xlsx, eml; andere Typen wie exe, js, bat, html `false`) |
| `source` | `lieferlotse` (Lieferanten-Mail ein und aus) \| `shopware` (Kundenmail, Teil B) \| `manual` (Notiz von Hand) |
| `externalMessageId` | `messageId` in `ld_supplier_message` (LieferLotse), eindeutig je Quelle, verhindert Doppelte |
| `mailMessageId`, `inReplyTo` | Mail-Header `Message-ID` bzw. `In-Reply-To`, ordnen Antworten einem Faden zu |
| `threadId` | gemeinsame ID eines Fadens (erste Mail des Fadens), für die Anzeige |
| `matchedBy` | wie LieferLotse zugeordnet hat (`number` \| `subject` \| `body` \| `sender_only` \| `none`), bei Ordo zusätzlich `thread` \| `manual` |
| `supplierMessageId` | bei E3a-Mails die Meldung (`SupplierMessageReceivedEvent`, AB/Versand), damit die Akte beides verbindet |
| `status` | `received` \| `unassigned` \| `sent` \| `failed` |
| `error` | Fehlertext beim Senden (`failed`), sonst `null` |
| `userId`, `userName` | wer gesendet bzw. zugeordnet hat; Eingang ohne Benutzer (Automatik) |
| `createdAt`, `updatedAt` | ISO 8601 |

#### 5.8.2 Eingang (E3b): `SupplierMailReceivedEvent` von LieferLotse
Ordo hört auf das Ereignis über den Klassennamen als Text `Lohndruckerei\LieferLotse\Event\SupplierMailReceivedEvent`
(wie bei `SupplierMessageReceivedEvent`, keine Klasse importiert; LieferLotse 2026-12-09) und liest die Felder aus
`getData()` bzw. den Gettern (`date` als ISO 8601 mit Zeitzone): `messageId`, `supplierId`, `orderId`,
`orderNumber`, `supplierOrderNumber`, `subject`, `from`, `to`, `date`, `textExcerpt`, `mailMessageId`, `inReplyTo`,
`matchedBy`, `attachments[]`, bei E3a zusätzlich `supplierMessageId`. Kein Dateipfad.

Zuordnung in dieser Reihenfolge (die erste, die passt, gilt):
1. **Faden:** `inReplyTo` (oder ein `References`-Eintrag) gehört zu einer Mail in `ld_ordo_message` → deren Akte und Faden (`matchedBy` `thread`).
2. **Bestellung:** `orderId` von LieferLotse (`matchedBy` `number`, `subject` oder `body`) → Akte dieser Bestellung.
3. **Lieferantenbestellung:** `supplierOrderNumber` → `ld_ordo_supplier_order` → deren Akte und Positionen.
4. Sonst `status` `unassigned` und Aufgabe **`mail_unassigned`** „Mail zuordnen“ (Bereich Kundenservice, 5.1), auch bei `matchedBy` `sender_only` bzw. `none`.

Gleiche `messageId` nur einmal (Wiederholung ändert nichts). Jede Mail auch ins Protokoll der Akte (Typ
`message_received`, mit Betreff, Absender, Anzahl Anhänge). Ein Fehler in Ordo bricht LieferLotse nie ab (nur Log).

#### 5.8.3 Ausgang (E3c): `SupplierMailService::send` von LieferLotse
Ordo ruft `send(supplierId, ?templateTechnicalName, subject, body, attachments, context, ?orderId, ?supplierOrderNumber, ?inReplyTo, ?to, ?cc)`.
- `to`, `cc`: Adressen oder Ansprechpartner-IDs aus `contacts()`; ohne Angabe der Standard-Ansprechpartner (Rolle Einkauf)
  bzw. die Schnittstellen-Adresse des Lieferanten.
- `attachments`: Liste `{name, mimeType, content}`, `content` als rohe Bytes (selber PHP-Prozess, kein Base64).
- `context`: Platzhalter für die Vorlage; den Text der Vorlage füllt LieferLotse beim Senden.
- `inReplyTo`: setzt LieferLotse als `In-Reply-To` und `References`.

LieferLotse setzt `<Bestellnr>-<Lieferantennr>` in den Betreff, erzeugt die `Message-ID` selbst (steht vor dem Versand
fest), verschickt über Shopware-Mail, protokolliert im Lieferanten-Verlauf und gibt zurück:
`{success, messageId, mailMessageId, error}`. Antworten erreichen das gemeinsame Postfach über `Reply-To`, das LieferLotse
mit dem Postfach (E3a) setzt. Ordo speichert die Mail als
`direction` `out`, `status` `sent` bzw. `failed`, schreibt ins Protokoll (`message_sent` bzw. `message_failed`) und legt
bei `failed` die Aufgabe `mail_send_failed` an. Neu gegenüber KONZEPT-EINGANG: `?inReplyTo` (Antwort im selben Faden)
und `mailMessageId` in der Rückgabe (damit die Antwort des Lieferanten über Schritt 1 zugeordnet wird).
Anhänge: Shopware-Dokumente der Bestellung (`documentId`) und Dateien aus dem Ordo-Archiv (`archiveFileId`); Ordo
übergibt sie als Inhalt mit Name und MIME-Typ, höchstens 10 MB zusammen.

Lesend von LieferLotse (Vorschlag `SupplierMailProvider`):
- `stream(messageId)`: die `.eml` (schon vereinbart),
- `attachment(messageId, index)`: ein Anhang als Datei (neu, für den Download in der Akte),
- `contacts(supplierId)`: Ansprechpartner `{id, name, email, role, isDefault}`,
- `templates(supplierId)`: Mailvorlagen `{technicalName, name, subject}` nur zur Auswahl (der Text bleibt bei LieferLotse),
- `preview(supplierId, templateTechnicalName, context)`: fertiger Betreff und Text zur Vorschau in der Akte.

**Eigene Mails von LieferLotse** (Bestellung, Mängelrüge, Ersatzbestellung) meldet LieferLotse mit
`Lohndruckerei\LieferLotse\Event\SupplierMailSentEvent` in derselben Feldform wie der Eingang. Ordo legt sie als
`direction` `out`, `status` `sent` an. Gleiche `messageId` nur einmal: Mails, die Ordo selbst über `send()` verschickt
hat, entstehen nicht doppelt.

#### 5.8.4 Routen (Präfix `/api/_action/ld-ordo`)
| Route | Recht | Inhalt |
|---|---|---|
| `GET /order/{ordoOrderId}/messages` | `ld_ordo.viewer` | Mails der Akte, neueste zuerst, als Fäden (`threadId`); `available: false` ohne LieferLotse |
| `GET /message/{id}/eml` | `ld_ordo.viewer` | `.eml` über `SupplierMailProvider::stream` (nur `source` `lieferlotse`) |
| `GET /message/{id}/attachment/{index}` | `ld_ordo.viewer` | Anhang als Download |
| `GET /order/{ordoOrderId}/message-options?supplierId=` | `ld_ordo.service` | Empfänger und Vorlagen aus LieferLotse, Dokumente und Archivdateien der Akte |
| `POST /order/{ordoOrderId}/message` | `ld_ordo.service` | Mail an den Lieferanten: `{supplierId, supplierOrderId?, templateTechnicalName?, subject, body, inReplyTo?, positionIds?, documentIds[], archiveFileIds[]}`; Antwort die gespeicherte Mail |
| `POST /message/{id}/assign` | `ld_ordo.service` | nicht zugeordnete Mail einer Akte zuordnen: `{ordoOrderId, positionIds?, reason}`; erledigt die Aufgabe `mail_unassigned`, Protokoll `message_assigned` |
| `GET /messages/unassigned` | `ld_ordo.service` | Liste der nicht zugeordneten Mails (für den Arbeitsplatz Kundenservice) |

Kein eigenes Recht: Lesen wie die Akte, Schreiben wie der Kundenservice (Editor und Admin dürfen immer, OrdoAcl).

#### 5.8.5 Teil B: Kundenmails (später, nach Teil A)
Mails, die Shopware an den Kunden einer Bestellung schickt (Flows, Ordo-Zahlungsmails, Versandmail), schreibt Ordo als
`direction` `out`, `counterpart` `customer`, `source` `shopware` mit (über das Mail-Ereignis von Shopware, Betreff,
Empfänger, Vorlage, Anhänge als Namen). Antworten der Kunden bleiben außen vor, bis es ein Kundenpostfach gibt.

#### 5.8.6 Abstimmung mit LieferLotse
Gegengelesen von LieferLotse am 2026-12-09: Ereignis über den Klassennamen, `send()` mit Empfängern und rohen Anhängen,
Vorlagen nur zur Auswahl plus `preview`, `downloadable` an Anhängen und eigene Mails über `SupplierMailSentEvent` sind
eingearbeitet. Die Reihenfolge der Zuordnung legt Ordo fest. Vom Benutzer freigegeben am 2026-12-09.

### 5.9 Angebote (ab 1.15, freigegeben 2026-12-09, KONZEPT E23; Mensura-Vorlage b95eb58, mit Mensura abgestimmt 2026-12-09)
Benutzer 2026-12-09: „In Ordo, sofort“. Angebote gehören zu Ordo, Mensura liefert nur die Preise. Für **alle Kunden,
auch Gäste**: Angebot als PDF per Mail und Link zum gespeicherten Warenkorb. Bestellen geht nur angemeldet. Nie
Einkaufspreise, nie Werte vom Client: Ordo rechnet den Shopware-Warenkorb im `SalesChannelContext` des Kunden bzw. Gasts neu;
Mensuras CartProcessor setzt dabei den Preis je Kundengruppe (netto in `lineItem.price`, kein EK im Payload).

#### 5.9.1 Entity `ld_ordo_offer` (Admin-API nur lesen)
| Feld | Inhalt |
|---|---|
| `id`, `number` | Nummer aus dem Shopware-Nummernkreis `ld_ordo_offer` (Format `AN-{n}`, fortlaufend) |
| `date`, `validUntil` | Angebotsdatum (Zeitzone des Shops) und freibleibend gültig bis: Datum + Einstellung `offerValidDays` (Standard 14) |
| `salesChannelId`, `languageId`, `currencyId` | aus der Sitzung; das PDF ist in der Sprache der Sitzung (de-DE/en-GB) |
| `customerId`, `customerGroupId` | Kunde nur bei Anmeldung (sonst `null`); Kundengruppe, für die gerechnet wurde (Gast: Standardgruppe des Kanals) |
| `email` | Empfänger der Mail (angemeldet: Mail des Kunden, Gast: Pflichtangabe) |
| `positions` | Abzug der Warenkorbpositionen nach `schema/offer.schema.json` (kommt mit 1.15 neu nach Ordo): Produkt, Menge, Gesamtpreis netto (`lineItem.price`), bei Mensura-Positionen zusätzlich aus dem Payload `ldMensura` (sw6-mensura INTEGRATION.md 1): `material` {id, key, name}, `format` {width, height, rotated}, `area` {piece, total, billed} in m², `motifs`, `perMotif`, `options[]` {group, groupName, value, valueName, input}, `delivery` und Termin aus `payload.ldDeliveryDate` (YYYY-MM-DD), `reference` (einzige Notiz je Position), `configuration`; Artikel ohne Mensura nur Produkt, Menge, Preis (`material`, `format`, `motifs`, `perMotif`, `area`, `delivery`, `configuration` `null`, `options`/`notes` `[]`). `delivery` = `{value, name, date}`: `value` technischer Name aus dem Payload, `name` aus `options[]` der Liefergruppe, sonst `null`, `date` aus `ldDeliveryDate` |
| `totals` | `{net, taxes[{rate, amount}], gross}` |
| `deepLinkCode` | Zufallscode (32 Zeichen) für den Link zum gespeicherten Warenkorb; nie die ID |
| `source` | `cart` \| `configuration` |
| `pdfPath` | intern: Pfad des PDF im privaten Dateisystem, beim Erstellen gespeichert; nicht in der API |
| `status` | `created` \| `sent` \| `opened` \| `ordered` |
| `expired` | beim Lesen berechnet (`validUntil` vor heute), nicht gespeichert |
| `orderId` | Bestellung, die aus dem Angebot entstand (sonst `null`) |
| `createdAt`, `updatedAt`, `sentAt`, `openedAt`, `orderedAt` | ISO 8601 mit Zeitzone |
| `history` | Verlauf (erstellt, gesendet, geöffnet, bestellt, erneut gesendet) für `GET /offer/{id}` |

#### 5.9.2 Store-API und Storefront
| Route | Inhalt |
|---|---|
| `POST /store-api/ld-ordo/offer` (Storefront `POST /ld-ordo/offer`, `frontend.ld-ordo.offer`) | Angebot aus dem **aktuellen Warenkorb** (`source` `cart`, Standard) oder aus einer einzelnen Mensura-Konfiguration (`source` `configuration`, Body wie Mensura `cart/add`; Ordo legt dafür einen eigenen Warenkorb an, der aktuelle bleibt). Body: `{source?, configuration?, email?, send?}` (`send` Standard true). Antwort: Inhalt nach `schema/offer.schema.json` plus `deepLink`; mit `Accept: application/pdf` das PDF. Leerer Warenkorb bzw. ungültige Konfiguration → 400, nichts gespeichert. Gast ohne `email` → 400 |
| `GET /store-api/ld-ordo/offer/{deepLinkCode}` | Angebot lesen (für die Seite hinter dem Link) mit `status`, `expired`, `deepLink`; ohne Kundendaten bei Gästen |
| `POST /store-api/ld-ordo/offer/{deepLinkCode}/restore` | Warenkorb wiederherstellen, Body `{replace?}`; Antwort `{restored, dropped, priceChanged, expired, offerNet, cartNet, messages[{code, message}]}` mit den Codes `ld-ordo.offer.price_changed`, `ld-ordo.offer.expired`, `ld-ordo.offer.items_dropped` (für Headless und Portal); setzt `openedAt`/`opened` |
| `GET /ld-ordo/offer/{deepLinkCode}` (`frontend.ld-ordo.offer.open`) | Storefront: fragt bei vollem Warenkorb nach, `?replace=1` ersetzt; Hinweise als Flash-Meldung, dann weiter zum Warenkorb |
| `GET /ld-ordo/offer/{deepLinkCode}/pdf` | PDF herunterladen |

**Preise beim Öffnen:** Der wiederhergestellte Warenkorb rechnet mit der Kundengruppe der Sitzung neu (Mensura). Rabattierte
Wiederverkäufer-Preise gibt es nur angemeldet; ohne Login, als Gewerbe-Kunde oder Gast gelten die nicht rabattierten
Preise. Weicht der Preis vom Angebot ab, ist das Angebot abgelaufen oder fehlt ein Artikel, meldet `restore` das einmalig
(Codes oben; Storefront als Flash-Meldung, keine Warenkorb-Fehler, weil die bei jeder Neuberechnung neu entstehen), nur
Hinweis, kein Sperren. Bestellen nur angemeldet (Shopware-Standard).

**Mail:** Vorlage `ld_ordo_offer` (de-DE/en-GB) mit PDF im Anhang und dem Link; danach `status` `sent`. Schutz gegen
Missbrauch: höchstens 10 Angebote je Stunde je Sitzung und je Mail-Adresse, sonst 429; gezählt über die Angebote in der
Tabelle (Hash des Kontext-Tokens, das Token selbst wird nie gespeichert).

**Bestellung aus dem Angebot:** Jede wiederhergestellte Position trägt im Payload `ldOrdoOffer` `{offerId, number}` (nicht
am Warenkorb: Erweiterungen gehen verloren, wenn sich ein Gast anmeldet und Shopware die Warenkörbe zusammenführt). Der
Payload landet in `order_line_item.payload`; beim Bestelleingang setzt Ordo daraus `orderId`, `orderedAt`, `status`
`ordered` und schreibt ins Protokoll der Akte „Aus Angebot AN-…“.

#### 5.9.3 PDF
**Keine Shopware-Dokumentart:** Shopware-Dokumente brauchen immer eine Bestellung, und eine eigene Art stünde in jeder
Bestellung unter „Dokument erstellen“. Ordo rendert das PDF selbst mit Shopwares Werkzeugen: Kopf, Fuß, Logo und
Firmendaten aus den Dokumenteinstellungen der Rechnung (`DocumentConfigLoader`, Art `invoice`), Shopwares Twig-Blöcke für
Logo und Fuß, Basis-CSS, `DocumentTemplateRenderer` und Dompdf mit `shopware.dompdf.options`; keine eigene Vorgabe.
Gespeichert beim Erstellen im privaten Dateisystem (`pdfPath`). Inhalt wie Mensura 7a6463f: je Position die Angaben
aus 5.9.1, Summe netto, MwSt. je Satz, brutto, Hinweise `offer.plus_tax`, `offer.plus_costs`, `offer.non_binding`;
**nicht** enthalten: Preis je Stück, Teilungsskizze, AGB-Hinweis. Empfängeradresse nur bei angemeldetem Kunden.

#### 5.9.4 Admin-Routen (Präfix `/api/_action/ld-ordo`)
| Route | Recht | Inhalt |
|---|---|---|
| `GET /offers` | `ld_ordo.viewer` | Liste mit Suche (Nummer, Mail, Kunde), Filter `status`, neueste zuerst |
| `GET /offer/{id}` | `ld_ordo.viewer` | Angebot mit Positionen, Summen, Verlauf |
| `GET /offer/{id}/pdf` | `ld_ordo.viewer` | PDF |
| `POST /offer/{id}/resend` | `ld_ordo.service` | Mail erneut senden (optional andere `email`), Protokoll |

Einstellungen: `offerValidDays` (Standard 14), `offerActive` (Standard an; aus = Knopf und Routen aus, 404).

#### 5.9.5 Abstimmung
1. **Mensura (abgestimmt 2026-12-09):** Mensura liefert nur Preise über den Warenkorb, keine Vertragsänderung bei Mensura.
   Einen Mensura-Weg `POST /ld-mensura/offer` gibt es nicht (7a6463f nie umgesetzt, am 03.12. aus dem Vertrag genommen).
   Der Branch `kern/angebot-pdf` (b95eb58) bleibt als Vorlage stehen.
2. **Theme bzw. Frontend:** Knopf „Angebot als PDF“ im Warenkorb und im Konfigurator, Seite hinter dem Link; Gäste geben die Mail ein.
3. **Partnerportal:** Liste der eigenen Angebote im Konto (später, lesend über `GET /store-api/ld-ordo/offer/{deepLinkCode}`
   bzw. eine Liste für angemeldete Kunden), nicht Teil von 1.15.

### 5.10 Mahnwesen von Pecunia in der Akte (ab 1.17, vom Benutzer freigegeben 2026-12-10, Quelle Pecunia 0.9.0)
Pecunia (Baustein 10) verschickt Zahlungserinnerungen und Mahnungen selbst, übergibt ans Inkasso und sperrt bzw. gibt den
Rechnungskauf frei. Ordo greift **nicht** ein, es zeigt die Schritte nur im Protokoll der Akte, damit der Kundenservice sie
sieht. Lose gekoppelt: Ordo hört nur auf die Ereignisnamen und liest `getValues()` (Pecunia `AbstractSettlementEvent`,
immer mit `orderId`), keine Klassen von Pecunia. Ohne Pecunia kommt kein Ereignis, alles bleibt leer.

#### 5.10.1 Protokolltypen (`ld_ordo_event`, Automatik, an der Akte, `positionId` leer)
| Ereignis (Pecunia) | Typ | `message` (Beispiel) | `payload` |
|---|---|---|---|
| `pecunia.dunning.sent` | `dunning_sent` | „1. Mahnung MA-10023 versendet, offen 123,45 €, Gebühr 2,50 €“ (Stufenname von Pecunia, ohne Belegnummer bzw. Gebühr 0 entfällt der Teil) | `dunningId`, `documentId`, `documentNumber`, `level`, `levelName`, `feeTotal`, `openAmount`, `key` |
| `pecunia.dunning.collection` | `dunning_collection` | „An Inkasso übergeben, offen 123,45 €“ | `dunningId`, `customerId`, `openAmount`, `key` |
| `pecunia.customer.invoice_blocked` | `invoice_blocked` | „Rechnungskauf gesperrt: 2. Mahnung offen“ (ohne Grund nur „Rechnungskauf gesperrt“) | `blockId`, `customerId`, `reason`, `key` |
| `pecunia.customer.invoice_unblocked` | `invoice_unblocked` | „Rechnungskauf freigegeben“ (mit Grund, falls Pecunia einen mitgibt) | `blockId`, `customerId`, `reason` (Pecunia 0.9.0: immer `null`), `key` |

- Akte über `orderId` (`ld_ordo_order.orderId`). Gibt es keine Akte, passiert nichts (kein Fehler, keine Akte anlegen).
- **Keine doppelten Einträge:** `key` = `dunning_sent:<dunningId>:<level>` (eine Forderung durchläuft mehrere Stufen, jede
  Stufe einmal), `dunning_collection:<dunningId>`, `invoice_blocked:<blockId>`, `invoice_unblocked:<blockId>`. Kommt ein
  Ereignis mit gleichem `key` noch einmal, bleibt das Protokoll unverändert. Fehlt `dunningId` bzw. `blockId`, wird ohne
  Prüfung eingetragen.
- Beträge mit zwei Nachkommastellen in Euro (Pecunia 0.9.0 liefert keine Währung); die Akte bleibt sonst unverändert.

#### 5.10.2 Feld `invoiceBlocked` an `ld_ordo_order` (nur lesen, je Kunde)
`invoiceBlocked` `{blocked: bool, reason: string|null, since: string|null, orderNumber: string|null, ordoOrderId:
string|null}`, beim Lesen der Akte über die Admin-API berechnet (Runtime-Feld, keine Spalte, kein Filter und keine
Sortierung, eine Abfrage je Ladevorgang). Die Sperre gilt bei Pecunia **je Kunde**, deshalb zählt der **letzte** Eintrag
`invoice_blocked` bzw. `invoice_unblocked` über **alle Akten desselben Kunden** (`order_customer.customer_id` der
Bestellung), auch wenn Sperre und Freigabe an verschiedenen Bestellungen stehen; so zeigt auch jede spätere Bestellung des
Kunden die Sperre. Letzter ist `invoice_blocked` → `blocked: true`, `reason` aus dem Eintrag, `since` = dessen Zeitpunkt
(ISO 8601), `orderNumber`/`ordoOrderId` = Bestellnummer bzw. Akte, an der der Sperr-Eintrag steht (für den Verweis im
Kopf); letzter ist `invoice_unblocked` oder keiner, oder die Bestellung hat keinen Kunden (`customer_id` leer) →
`{blocked: false, reason: null, since: null, orderNumber: null, ordoOrderId: null}`. Im **Protokoll** steht jeder Eintrag
weiter nur an der Akte der Bestellung aus dem Ereignis. Den Hinweis „Rechnungskauf gesperrt“ im Kopf der Akte baut der
Arbeitsplatz (später).

#### 5.10.3 Snippets
`ld-ordo.events.dunning_sent` „Mahnung versendet“ / “Dunning letter sent”, `….dunning_collection` „An Inkasso
übergeben“ / “Handed over to collection”, `….invoice_blocked` „Rechnungskauf gesperrt“ / “Invoice payment blocked”,
`….invoice_unblocked` „Rechnungskauf freigegeben“ / “Invoice payment unblocked” (de-DE und en-GB).

### 5.11 Seitenleiste „Auftrag“ für andere Plugins (`lo-order-panel`, ab 1.20, vom Benutzer freigegeben 2026-12-12)
Bedienung Runde 2 (`fragenkatalog/KOORDINATION-BEDIENUNG-2.md`, A2/A3, Variante a „Ein Arbeitsplatz je Rolle“): Wer in
Proba, Opus oder im Versand-Arbeitsplatz (Vectura) arbeitet, sieht den Ordo-Auftrag in der eigenen Akte und wechselt
nicht mehr nach Ordo. Ordo liefert dafür einen **global registrierten Admin-Baustein**; das Muster steht in
`ld-admin-design/DESIGN.md` 7.17 (Slot `side` von `ldd-workspace-frame`). Der Baustein ist eine Schnittstelle zu anderen
Plugins und damit Teil dieses Vertrags: Name, Props und Event werden nur erweitert, nie umbenannt oder entfernt.

#### 5.11.1 Einbinden (Proba, Opus, Vectura)
```html
<ldd-workspace-frame … :file-title="title" side-title="Auftrag">
    …Akte…
    <template v-if="hasOrderPanel" #side>
        <lo-order-panel :order-id="orderId" :line-item-id="lineItemId" @changed="reload" />
    </template>
</ldd-workspace-frame>
```
`hasOrderPanel = Shopware.Component.getComponentRegistry().has('lo-order-panel')`. Ohne Ordo (nicht installiert oder
inaktiv) ist der Baustein nicht registriert; die Akte läuft unverändert, ohne Platzhalter und ohne Fehlermeldung.
Keine Ordo-Klassen, -Snippets oder -Routen im einbindenden Plugin.

| Prop / Event | Typ | Bedeutung |
|---|---|---|
| `order-id` | String, Pflicht | Shopware `order.id` (32 Hex). Der Baustein sucht den Ordo-Auftrag selbst (`ld_ordo_order.orderId`). |
| `line-item-id` | String, optional | Shopware `order_line_item.id` der Position der Akte. Mit Angabe: diese Position steht oben und hervorgehoben, Anhalten/Fortsetzen gilt nur für sie, das Protokoll zeigt ihre Einträge und die des Auftrags. Ohne Angabe: alle Positionen kompakt, Anhalten/Fortsetzen je Position. |
| Event `changed` | `{ action, positionId }` | nach erfolgreichem Anhalten (`hold`), Fortsetzen (`resume`) oder neuer Notiz (`note`, `positionId` `null`), damit die einbindende Akte neu laden kann. Optional. |

Ändert sich `order-id` oder `line-item-id`, lädt der Baustein neu. Er trägt keine Kopfleiste und keine Seitennavigation,
braucht ab 280 px Breite und passt in die rechte Spalte (340 px) bzw. die eingeklappte Spalte unter 1100 px.

#### 5.11.2 Inhalt und Rechte
Der Baustein zeigt nur, was die Rolle darf; **die Rechte prüft der Server** (Routen und Entity-Rechte dieses Vertrags),
der Baustein blendet nur aus. Es gibt keine neue Route und kein neues Feld.

| Teil | Quelle | Recht | ohne Recht |
|---|---|---|---|
| Kopf: Bestellnummer, Kunde | DAL `ld_ordo_order` mit `order.orderCustomer` | `ld_ordo_order:read` (in `ld_ordo.viewer`) | ganzer Baustein nur ein Hinweis „Für Ordo-Aufträge fehlt dir das Leserecht.“ |
| Kundenstand je Position (`customerStage`, Text für den Kunden `customerText`, sonst `name`) und interner Stand (`stage`), falls abweichend | DAL `ld_ordo_position` (5.2) | `ld_ordo_stage:read` (in `ld_ordo.viewer`) | – |
| Status der Position (`stateMachineState`) mit Grund des Anhaltens (`holdReason`) | DAL `ld_ordo_position` | `ld_ordo_position:read` | – |
| Notizen lesen (die letzten 5, Typ `note`) | DAL `ld_ordo_event` | `ld_ordo_event:read` | – |
| Notiz anlegen | `POST /order/{ordoOrderId}/note` | `ld_ordo_event:create` (Bereichsrechte, `ld_ordo.editor`) | Feld fehlt |
| Anhalten | erlaubte Wechsel aus `GET /order/{ordoOrderId}/transitions`, dann `POST /position/{positionId}/transition/hold` mit Grund (Pflicht) | `ld_ordo_position:update` und die Bereichsregel des Servers (`OrdoAcl::mayHandle`) | Knopf fehlt, wenn der Server `hold` nicht anbietet |
| Fortsetzen (nur bei `on_hold`) | Ziel = Status vor dem Anhalten (letzter `state_changed` der Position mit `payload.to = on_hold`, daraus `payload.from`); Aktion = angebotener Wechsel mit `to` = diesem Status (zuerst ohne `move_`), Grund Pflicht. Bietet der Server keinen passenden Wechsel (z. B. vorher `new`), öffnet „Fortsetzen“ den Dialog „Weiterleiten“ (`lo-transition-modal`) mit allen angebotenen Zielen | wie Anhalten | Knopf fehlt, wenn der Server keinen Wechsel anbietet |
| Letzte Protokolleinträge (die letzten 5, ohne Notizen, gleiche Texte wie die Akte) | DAL `ld_ordo_event` | `ld_ordo_event:read` | – |
| „In Ordo öffnen“ | echter Link auf die Akte im Ordo-Arbeitsplatz (`ld.ordo.workspaceOrder`, mit `?position=` bei `line-item-id`) | `ld_ordo.viewer` | Link fehlt |

Gibt es zur Bestellung noch keinen Ordo-Auftrag, zeigt der Baustein den leeren Zustand „Zu dieser Bestellung gibt es noch
keinen Ordo-Auftrag.“; er legt keinen an. Fehler beim Laden zeigt er im Baustein („Der Auftrag konnte nicht geladen
werden.“ mit „Neu laden“), nie als Seitenfehler.

**Rollen (A5):** Für die Seitenleiste genügt `ld_ordo.viewer` (lesen). Anhalten, Fortsetzen und Notizen brauchen
weiterhin ein Ordo-Recht mit `ld_ordo_position:update` bzw. `ld_ordo_event:create` (`ld_ordo.editor` oder ein Bereich).
Entscheidung des Benutzers (12.12.): Datenprüfung, Produktion und Versand behalten ihr Ordo-Bereichsrecht und dürfen in
der Seitenleiste Notizen schreiben und anhalten/fortsetzen (Rollenvorschlag 5.11.4). `ld_ordo.viewer` gehört
zum Präfix `ld_ordo.`; für den Workspace-Guard ist ein solcher Benutzer damit auch Ordo-Arbeitsplatz-Benutzer, das
Startziel bleibt nach DESIGN.md 7.12 trotzdem der Fach-Arbeitsplatz.

#### 5.11.3 Bereiche des Ordo-Arbeitsplatzes (A1, nur Oberfläche)
Ist der Fach-Arbeitsplatz registriert (`workspaces()` aus `ld-admin-design/workspace.js`, Rechte-Präfix des
Arbeitsplatzes), blendet der Ordo-Arbeitsplatz den doppelten Bereich aus: `artwork` bei `ld_proba.`, `production` bei
`ld_opus.`, `shipping` bei `ld_vectura.`. Fehlt das Plugin, erscheint der Bereich wieder. `chef` und `service` bleiben.
`AREAS`, Rechte und Serverregeln ändern sich nicht (Abschnitt 4); Aufgaben dieser Bereiche bleiben im Leitstand (`chef`)
sichtbar.

#### 5.11.4 Ansehen und Bearbeiten, Zähler (Admin-Design 2.2.0 und 2.3.0, nur Oberfläche, vom Benutzer freigegeben 2026-12-12)
Wunsch des Benutzers (12.12.): Jeder bearbeitet seinen eigenen Arbeitsplatz und darf die anderen nur ansehen; die
Urlaubsvertretung bekommt zusätzlich das Bearbeiten-Recht. Ordo meldet seinen Arbeitsplatz so an:

| `registerWorkspace` | Wert | Wer |
|---|---|---|
| `privilege` (ansehen) | `ld_ordo.viewer` (unverändert) | jede Ordo-Rolle, auch Proba, Opus und Versand für die Seitenleiste |
| `editPrivilege` (bearbeiten) | `ld_ordo_position:update` | steckt in `ld_ordo.editor` (damit in `chef` und `service`) und in den Bereichsrechten `artwork`, `production`, `shipping`; **kein neues Recht** |

Ordo ist **ein** Arbeitsplatz mit Bereichen; welche Bereiche jemand sieht, regeln weiter die Bereichsrechte (`AREAS`).
Wer nur `ld_ordo.viewer` hat (z. B. Produktion schaut den Zahlungsstand an), sieht den Chip „Nur ansehen“. Ordo blendet
dann im Arbeitsplatz alle Aktionen aus: Abschließen, Weiterleiten, Sammelleiste, Statusmenü der Akte, Notiz,
Zuordnung, Lieferantenbestellung, Zahlungsaktionen, Archiv „nicht löschen“, Aufgaben erledigen/zurückstellen,
Reklamationsaktionen. Lesen, Suchen und die Akte bleiben. Die Fachrechte `ld_ordo.complaint`, `ld_ordo.stage`,
`ld_ordo.payment_release` und `ld_ordo.archive` wirken im Arbeitsplatz nur zusammen mit dem Bearbeiten-Recht. Außerhalb
des Arbeitsplatzes (Admin-Seiten Ordo) gilt wie bisher nur das jeweilige Recht. Der Server prüft unabhängig davon weiter.

Vorschlag für die Rollen beim Neuaufbau (A5, Umgebung):

| Rolle | Ordo-Rechte | in Ordo |
|---|---|---|
| Leitstand (Chef) | `ld_ordo.chef` (+ `viewer`, `editor`) | bearbeiten, Bereich Leitstand |
| Kundenservice | `ld_ordo.service` (+ `viewer`, `editor`), nach Bedarf `complaint`, `payment_release` | bearbeiten, Bereich Kundenservice |
| Datenprüfung, Produktion, Versand (mit Proba, Opus, Vectura) | `ld_ordo.artwork` bzw. `production`, `shipping` (+ `viewer`) | Seitenleiste „Auftrag“: Notizen, Anhalten/Fortsetzen; der eigene Bereich ist im Ordo-Arbeitsplatz ausgeblendet (5.11.3) |
| Urlaubsvertretung Kundenservice | zusätzlich `ld_ordo.service` | bearbeiten |
| Datenprüfung usw. ohne Fach-Plugin | `ld_ordo.artwork` bzw. `production`, `shipping` | bearbeiten im eigenen Bereich (wie bisher) |

Entscheidung des Benutzers (12.12., „Ja, beides“): Datenprüfung, Produktion und Versand behalten ihr Ordo-Bereichsrecht,
nicht nur `ld_ordo.viewer`, und dürfen aus der Seitenleiste heraus anhalten, fortsetzen und Notizen schreiben. Weil das
Bereichsrecht `ld_ordo_position:update` enthält, gelten sie im Ordo-Arbeitsplatz als Bearbeiter (kein Chip „Nur
ansehen“); ihr eigener Bereich bleibt dort ausgeblendet, solange das Fach-Plugin da ist. Eine Rolle nur mit
`ld_ordo.viewer` sieht die Seitenleiste lesend.

**Zähler (2.2.0):** `count` des Ordo-Arbeitsplatzes = Positionen der für den Benutzer sichtbaren Bereiche, die „heute
fällig“ sind (überfällig, heute, ohne Termin; wie die Warteschlange, B4), `warn: true`, wenn mindestens eine überfällig
ist. Zwei Abfragen nur mit Gesamtzahl (`limit 1`) auf `ld_ordo_position`. Je Bereich zeigt der Reiter dieselbe Zahl
und eine Warnung bei Überfälligem. Termin = `orderLineItem.payload.ldDeliveryDate`, sonst
`order.customFields.ld_delivery_date` (wie bisher in der Warteschlange).


#### 5.11.5 Einschübe in der Akte (ab 1.39, Koordination Testtag Zeile 1)
Andere Plugins hängen Karten in Ordos Akte (`lo-order-file`, Arbeitsplatz und Leitstand), statt `sw-order-detail-general` zu erweitern. Anmelden im Browser,
unabhängig von der Ladereihenfolge (Ordo liest die Liste beim Anzeigen):
```js
(window.ldOrdoFileSlots = window.ldOrdoFileSlots || []).push({
    key: 'vectura.shipments',          // eindeutig, Plugin-Präfix
    component: 'lv-order-shipments',   // global registrierte Komponente
    privilege: 'ld_vectura.viewer',    // optional: nur mit diesem Recht (acl.can)
    order: 300,                        // Reihenfolge unter Ordos Karten (kleiner = weiter oben)
    open: false,                       // optional: eingeklappt (Vorgabe) oder offen
    label: 'Sendungen',                // Titel der Klappkarte (Text oder Snippet-Schlüssel)
});
```
Ordo zeigt jeden Einschub als eingeklappte Karte unter den eigenen Karten der Akte und gibt die Props `order-id` (Shopware), `ordo-order-id`,
`line-item-ids` (alle Positionen der Akte) und `focus-line-item-id` (gewählte Position, sonst `null`). Ereignis `changed` vom Einschub lädt die Akte neu.
Fehlt die Komponente, bleibt der Platz leer (allein lauffähig).
### 5.12 Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (ab 1.21, vom Benutzer freigegeben 2026-12-13)
Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2 (vom Benutzer freigegeben 13.12.), §4.1–4.3, 4.6, §7 Stufe 1; Antworten
Runde 35 (F2 a, S3 a, A2 a, A3 a, A4 b, LL-S3 b). Gegenstück im Browser: Admin-Design 4.0 (`registerStationNav`,
`registerStationType`, DESIGN.md 7.20), abgestimmt mit der Sitzung „Admin-Design 4.0: Stationen-Rahmen“. Eigener Code-Bereich
`src/Core/Ordo/Station/…` und Admin-Modul `ld-ordo-station` (später herauslösbar), Migration 1795002700. **Nur ergänzt**, nichts
Bestehendes ändert sich; ohne eingerichtete Ordo-Arbeitsplätze bleibt alles wie heute (`registerWorkspace` 3.0).

#### 5.12.1 Entities (DAL lesen mit `ld_ordo.admin`; schreiben nur über die Routen 5.12.3)
| Entity | Felder | Bemerkung |
|---|---|---|
| `ld_ordo_station` | `id`, `typeKey` (64), `plugin` (32), `name` (80), `shortName` (16), `icon`, `color` (`brand`, `c1`–`c4` oder `#hex`), `kind` (`flow`/`overview`), `config` (JSON), `active`, `hidden`, `hideWhenEmpty`, `position` | global; `typeKey` nach dem Anlegen fest; `active=false` nur, wenn leer, sonst `hidden` (A3); fremde IDs nur in `config` |
| `ld_ordo_workspace` | `id`, `name` (80), `icon`, `position`, `homeTiles` (JSON, ab Stufe 5), `active` | |
| `ld_ordo_workspace_station` | `id`, `workspaceId`, `stationId`, `position` | eindeutig je Arbeitsplatz und Station; eine Station in mehreren Arbeitsplätzen (F2) |
| `ld_ordo_workspace_role` | `id`, `workspaceId`, `aclRoleId`, `mode` (`edit`/`view`), `validUntil` (Vertretung), `manual` (Rolle von Hand pflegen, wirkt ab Stufe 3) | einziger Fremdschlüssel nach außen: `acl_role` (löscht mit) |

Rechte: `ld_ordo.admin` bekommt `ld_ordo_station:read`, `ld_ordo_workspace:read`, `ld_ordo_workspace_station:read`,
`ld_ordo_workspace_role:read`, `acl_role:read`. Ab Stufe 3 übernimmt `ld_ordo.setup` die Einrichtung.

#### 5.12.2 Stationstypen: Server-Ereignis `ordo.station_types.collect`
Ordo verschickt beim Laden der Einrichtung und von `stations/mine` ein Ereignis mit dem **Namen** `ordo.station_types.collect`.
Plugins hören nur auf den Namen (Typ-Hinweis `object`, keine Ordo-Klasse nötig) und rufen auf:

| Methode | Inhalt (einfaches Array) |
|---|---|
| `addType([...])` | `key` (z. B. `opus.station`, Muster `plugin.name`), `plugin`, `kind` (`flow`/`overview`), `label` (Text oder `{de-DE, en-GB}`), `icon`, `configSchema` (Liste `{name, type, required, options?}`), `privileges` `{view: [], edit: []}`, `orderStates` (Positionsstatus, ab Stufe 2) |
| `addOffer([...])` | Vorschlag einer neuen Station (A2): `key` (eindeutig), `typeKey`, `name`, `icon?`, `config`, `reason?` |
| `addListWorkspace([...])` | `route` (Arbeitsplatz aus `registerWorkspace`), `plugin`: dessen `entries` dürfen Stationen „Liste“ werden |

Doppelte Schlüssel: der erste gewinnt. Ordo hört mit Priorität −100 und tritt zurück, wenn ein Plugin denselben Schlüssel meldet.

**Typ „Liste“ (Übergang, Admin-Design 4.0):** Jeder `entries`-Eintrag (ohne `setup`) eines Arbeitsplatzes ist ohne Anmeldung ein
Stationstyp `list:<route>/<eintrag>`, z. B. `list:ld.proba.workspace/pruefung`. Der Server kennt nur die Routen (`addListWorkspace`),
die Einträge entstehen im Browser; `config` bekommt `workspace` und `entry` aus dem Schlüssel. Ziel, Zähler und Warnton liefert
im Browser der Arbeitsplatz des Plugins (`entries`, `counts`), wie heute in der Leiste.

Ordo meldet in Stufe 1:
| Was | Wann |
|---|---|
| Listen-Arbeitsplatz `ld.ordo.workspace` (Bereiche `chef`, `service`, `artwork`, `production`, `shipping` werden Stationen, S3 a; Rechte vom 12.12. gelten weiter) | immer |
| Listen-Arbeitsplätze `ld.proba.workspace`, `ld.opus.workspace`, `ld.vectura.dispatch`, `ld.pecunia.workspace` | wenn das Plugin aktiv ist und es nicht selbst meldet |
| Typ `opus.station`, `config.opusStationIds` (eine oder mehrere Opus-Stationen als eine Ordo-Station; Ziel = erste, Zähler = Summe) | wenn Opus aktiv ist, bis Opus den Typ selbst meldet (Browser-Seite: Ordo meldet ihn mit `registerStationType`, solange Opus es nicht tut) |

Weitere eigene Ordo-Typen (Lieferant, INTERN, Bestellen, Wareneingang, Lagerprüfung …) folgen in Stufe 2. Fehlt das Plugin eines
Typs, gilt die Station als nicht verfügbar: Die Einrichtung zeigt „Plugin nicht aktiv“, `stations/mine` lässt sie weg.

#### 5.12.3 Admin-Routen (Präfix `/api/_action/ld-ordo`)
| Methode, Pfad | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /stations/mine` | angemeldeter Admin-Benutzer | – | 5.12.4 |
| `GET /stations/setup` | `ld_ordo.admin` | – | `{types[], listWorkspaces {route: plugin}, offers[], stations[] (+ available, workspaceIds[]), workspaces[] {id, name, icon, position, homeTiles, active, stationIds[] (Reihenfolge), roles[] {aclRoleId, mode, validUntil, manual}}, roles[] {id, name}}` |
| `POST /station` | `ld_ordo.admin` | `{id?, typeKey (nur beim Anlegen), name, shortName?, icon?, color?, kind? (nur Typ „Liste“), hideWhenEmpty?, position?, config?}` | `{id}`; 400 bei unbekanntem Typ („Plugin nicht aktiv“), fehlendem Namen, `opus.station` ohne gültige `opusStationIds` |
| `POST /station/{id}/hide` · `/show` · `/activate` | `ld_ordo.admin` | – | 204 |
| `POST /station/{id}/deactivate` | `ld_ordo.admin` | `{count}` (Zähler des Plugins aus dem Browser) | 204; 400 mit Text, wenn nicht leer (dann nur ausblenden, A3) oder Zähler fehlt. Ab 1.53.2: Stationen vom Typ „Liste“ (`list:…`) sind ohne Leer-Prüfung abschaltbar (sie zeigen Positionen nach ihrem Stand; die Aufträge bleiben, nur die Ansicht verschwindet), außer die Liste ist der aktuelle Schritt offener Positionen, die sonst keine aktive, sichtbare Station in einem aktiven Arbeitsplatz zeigt (400 „Hier liegen noch {n} Aufträge, die sonst nirgends erscheinen. …“, nie verwaiste Positionen). Die Stationen eines Schritts kommen aus dem Auftragsweg (5.13.2: vom Eigentümer gemeldet, sonst `stationRef` bzw. Typ). Ordo-Bereiche zählt der Server selbst (offene Positionen des Bereichs), `count` gilt dort nicht |
| `DELETE /station/{id}` | `ld_ordo.admin` | – | 204; 400, solange aktiv oder in einem Arbeitsplatz |
| `POST /workspace` | `ld_ordo.admin` | `{id?, name, icon?, position?, active?, homeTiles?, stationIds? (Reihenfolge, ersetzt), roles? [{aclRoleId, mode, validUntil?, manual?}] (ersetzt)}` | `{id}`; fehlt ein Schlüssel, bleibt der Teil unverändert |
| `DELETE /workspace/{id}` | `ld_ordo.admin` | – | 204 (Reihenfolge und Rollen löschen mit, Stationen bleiben) |

Fehler wie 1. (`LD_ORDO__INVALID` mit Text für den Benutzer), unbekannte ID → 404.

#### 5.12.4 `GET /stations/mine` (für den Rahmen von Admin-Design 4.0, `registerStationNav`)
```json
{
  "configured": true,
  "workspaces": [
    { "id": "…", "name": "Datenprüfung", "icon": "regular-file-search", "position": 0, "mode": "edit", "homeTiles": [],
      "stations": [
        { "id": "…", "typeKey": "list:ld.proba.workspace/pruefung", "plugin": "proba", "kind": "flow", "name": "Prüfen",
          "shortName": null, "icon": "regular-file-search", "color": null, "hideWhenEmpty": false,
          "config": { "workspace": "ld.proba.workspace", "entry": "pruefung" } },
        { "id": "…", "typeKey": "opus.station", "plugin": "opus", "kind": "flow", "name": "RIP", "config": { "opusStationIds": ["…"] }, "…": "…" }
      ] }
  ],
  "types": [ { "key": "opus.station", "…": "nur angemeldete Typen, die vorkommen (ohne „Liste“)" } ]
}
```
- `configured` = es gibt mindestens einen aktiven Arbeitsplatz mit einer sichtbaren Station (für irgendwen). `workspaces` leer → der
  Rahmen zeigt für diesen Benutzer alles wie 3.0.
- Wer was sieht (Stufe 1 = **nur Sichtbarkeit**, keine Rechte): Shop-Admin und `ld_ordo.chef` alle Arbeitsplätze mit `mode: edit`;
  alle anderen die Arbeitsplätze ihrer Rollen (`acl_user_role`), `edit` schlägt `view`, abgelaufenes `validUntil` zählt nicht.
- Ab 1.43.5 (F12, „Leiste ehrlich“): Außer beim Shop-Admin wird `edit` zu `view`, wenn die Person **keine** Station des Arbeitsplatzes
  bearbeiten darf (eines der `privileges.edit` des Stationstyps bzw. der Liste genügt). „Mein Arbeitsplatz“ in der Leiste heißt damit
  immer „bearbeiten dürfen“ (DESIGN.md 7.46); `ordo.station_access` (5.21) übernimmt das über `edit`.
- Stationen: nur aktiv, nicht ausgeblendet, Typ verfügbar; Reihenfolge des Arbeitsplatzes. Arbeitsplätze ohne solche Station fehlen.
- Zähler kommen nicht vom Server: Typ „Liste“ aus `counts` des Plugin-Arbeitsplatzes, angemeldete Typen aus ihrem `counts(stations)`
  (eine Abfrage je Typ, 60-s-Takt). Den Rest (`hideWhenEmpty`, Rechte des Plugins, „Nur ansehen“) entscheidet der Rahmen.
- Die Fachrechte der Plugins schützen weiter die Daten am Server; eine Station in der Leiste gibt kein Recht.

#### 5.12.4a Anmeldung im Browser (Admin-Design 4.0, DESIGN.md 7.20)
Nur wenn die Vorlage die Funktionen hat (ab 4.0), sonst nichts: `registerStationNav({ endpoint: '/_action/ld-ordo/stations/mine',
homeRoute: 'ld.ordo.home' })` (ohne `setupRoute`, die Einrichtung ist schon ein `setup`-Eintrag des Ordo-Arbeitsplatzes); Startseiten
`ld.ordo.home` = `/ordo/start/:workspaceId?` aus `workspaceHomeRoutes` (Komponente `ldd-workspace-home`, ohne Recht), im Guard offen
(`routes` des Ordo-Arbeitsplatzes); persönliche Kacheln in `user_config` `ld.ordo.home` bzw. `ld.ordo.home.<workspaceId>`
(`{ tiles: [stationId] }`, schreibt Admin-Design); `homeTiles` leer = alle Stationen. Nach dem Speichern in der Einrichtung
`reloadStations()`. Übergangstyp `opus.station` mit `registerStationType` (ein späteres von Opus ersetzt ihn).

#### 5.12.5 Einrichtung (Admin-Modul `ld-ordo-station`, Route `ld.ordo.station.setup`, `/ordo-einrichtung/:tab?`)
Eintrag „Stationen und Arbeitsplätze“ unter „Einrichtung“ des Ordo-Arbeitsplatzes (nur mit `ld_ordo.admin`). Reiter Stationen
(Status Aktiv/Ausgeblendet/Abgeschaltet/Plugin nicht aktiv, offene Vorgänge, Arbeitsplätze), Vorschläge (A2: jeder Eintrag ohne
Station, Opus-Maschinen als `opus.station`, Angebote der Plugins) und Arbeitsplätze (Stationen in Reihenfolge, Rollen mit
Bearbeiten/Ansehen, „gültig bis“, „von Hand pflegen“). Abschalten nur, wenn leer, sonst Dialog „ausblenden“ (A3).

### 5.13 Stationen Stufe 2 „Eine Akte, ein Weg, gleiche Knöpfe“ (ab 1.22, vom Benutzer freigegeben 2026-12-13)
Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1 (§4.4, §4.5, §7 Stufe 2, **§11.4 geht vor**), Antworten Runde 35 (F3 a, S1 a,
P1 c, S-OP-3 c, S-OP-4 a, S2 a, LL-S3 b, F6 c, E5, E19), Admin-Design 4.0 (DESIGN.md 7.20: `ldd-order-path`, `ldd-station-actions`).
**Nur ergänzt:** alle Routen, Felder, Ereignisse und Bausteine bis 1.21 bleiben, wie sie sind. Migrationen ab 1795002800.

#### 5.13.1 Grundsätze
| Punkt | Festlegung |
|---|---|
| Die Akte | ist die **Shopware-Bestellansicht** (`sw.order.detail`) mit der Ordo-Seitenleiste `lo-order-panel` (5.13.10). Keine zweite Auftragsseite für neue Stationen; Ordos bisherige Akte `lo-order-file` bleibt bis Stufe 5 erreichbar und bekommt dieselbe Leiste |
| Wer führt den Status | **Ordo** (Positionsstatus `ld_ordo_position.state`). Den Shopware-Bestellstatus setzt nur Ordo (5.13.11) |
| Der Weg | entsteht aus Ordo-Status, Proba-Stand, Opus-Schritten und Lieferantenbestellung (Konzept 4.4); Ordo **speichert keinen zweiten Fertigungsweg**, er wird bei jeder Anfrage zusammengesetzt (5.13.2) |
| Wer entscheidet die Knöpfe | **der Server** (5.13.3). Die Leiste zeigt nur, was `actions` liefert; der Server prüft beim Ausführen erneut |
| Ausführung | Jeder Schritt gehört genau einem Plugin (Proba, Opus, Vectura, sonst Ordo). Ordo nimmt die Aktion an, prüft Regeln und Rechte, lässt den Eigentümer ausführen (5.13.4), protokolliert (E19) und meldet sie (5.13.6) |
| Allein lauffähig | Fehlt ein Fach-Plugin, setzt Ordo dessen Abschnitt aus dem eigenen Status zusammen und führt die Aktion selbst aus (wie bis 1.21 über `transition/{action}`) |

#### 5.13.2 Auftragsweg (Abschnitte, Schritte, Ereignis `ordo.position_path.collect`)
**Abschnitte** (`section`, feste Reihenfolge des Regelwegs; „Bereich“ in §11.4):
| `section` | Eigentümer | Schritte (Beispiel) | ohne Plugin (Ordo aus dem Status) |
|---|---|---|---|
| `service` | Ordo | Auftragsannahme (Zahlungstor), Lagerprüfung (nur Handelsware, 5.13.8) | – |
| `artwork` | Proba | Eingang → Prüfen → Kundenfreigabe → Ausgang | ein Schritt „Datenprüfung“ (`awaiting_artwork` … `awaiting_approval`) |
| `sourcing` | Ordo | Lieferant „Comdatek“ bzw. „INTERN“, Bestellen, Wareneingang (nur Lieferantenware über uns) | – |
| `production` | Opus | Schritte des Opus-Jobs (RIP, Mimaki D, Laminieren, Schneiden …) | ein Schritt „Produktion“ (`released` intern, `in_production`) |
| `shipping` | Opus und Vectura | Verpackung (PACK), Versand/Sammelstation (VERS) aus dem Opus-Job, danach Vecturas Schritt „Paketschein“ bzw. „Abholung“ | ein Schritt „Versand“ (`ready_to_ship` … `delivered`) |

Positionen beim Lieferanten haben keinen Abschnitt `production` (außer Wareneingang mit Weiterverarbeitung, 5.13.8).

**Server-Ereignis `ordo.position_path.collect`** (nur der Name, Typ-Hinweis `object`, wie `ordo.station_types.collect`). Ordo verschickt
es **einmal je Akte** für alle Positionen (keine Abfrage je Position). Lesen: `getOrderId()`, `getPositions()` → Liste
`{positionId, lineItemId, state, target, supplierId, goodsIn, onHold, openArtworkRequest}`, `getStations(string $typeKey)` → eingerichtete
Ordo-Stationen eines Typs `{id, name, config}` (z. B. für Filter und Auffangstation), `getContext()`. Schreiben:
`addSteps(string $plugin, string $section, string $positionId, array $steps)`; mehrere Plugins dürfen einen Abschnitt füllen, ihre
Schritte stehen in der Reihenfolge der Meldung (Opus hört mit Priorität 10, Vectura 0). Doppelt meldet niemand: Opus meldet seine
Schritte an Stationen mit Code `shipping`/`vers` und PACK unter `shipping`, alle übrigen unter `production`; Vectura meldet nur
„Paketschein“/„Abholung“. Ordos Rückfall (Priorität −100) füllt einen Abschnitt nur, wenn ihn kein Plugin gefüllt hat.

| Feld eines Schritts | Bedeutung |
|---|---|
| `key` | eindeutig je Position, Muster `<plugin>:<id>`, z. B. `opus:step:<stepId>`, `proba:check` |
| `label` | Text (Sprache des Benutzers) oder `{de-DE, en-GB}` |
| `state` | `done` ✓, `current` ●, `planned`, `blocked` ⚠ (angehalten/Problem), `skipped` (übersprungen, quittiert) |
| `at`, `by` | erledigt/übersprungen um, von (Name oder „Automatik“), optional |
| `hint` | kurzer Zusatz, z. B. „wartet auf Kunde“, Grund des Anhaltens |
| `stationTypeKey`, `stationIds` | Stationstyp und die passenden Ordo-Stationen. Der Eigentümer wählt sie selbst aus `getStations()` (z. B. Proba: Station, deren `config.filter` passt, sonst die mit `config.catchAll`, P3); fehlt `stationIds`, ordnet Ordo über `stationRef` zu (z. B. `opus.station` + Opus-Stations-ID in `config.opusStationIds`) |
| `actions` | was der Eigentümer an diesem Schritt ausführen kann: Teilmenge von `forward`, `back`, `move`, `skip` (5.13.3) und eigene Fachaktionen `specific:<name>` `{key, label, icon, handler}` |
| `privileges` | optional, je Aktion zusätzlich nötige Rechte, z. B. `{"forward": ["ld_proba.release"]}` (Proba P2: Übergeben am Schritt „Ausgang“). Fehlt eines, bietet Ordo die Aktion nicht an; der Eigentümer prüft in `execute` trotzdem selbst |
| `skippable` | darf übersprungen werden (der Eigentümer entscheidet, z. B. Opus: alle offenen Schritte außer dem letzten vor dem Versand); **im Abschnitt `artwork` ignoriert Ordo `true`** (Prüfung und Freigabe nie, P1 c) |

**Route `GET /order/{ordoOrderId}/path`** (`ld_ordo_position:read`), Antwort:
```json
{ "positions": { "<positionId>": {
    "current": "opus:step:4711",
    "offPath": { "active": true, "action": "skip", "reason": "Laminieren vergessen", "at": "…", "userName": "Max", "fromStep": "…", "toStep": "…" },
    "steps": [
      { "key": "ordo:intake", "section": "service", "plugin": "ordo", "label": "Auftragsannahme", "state": "done", "at": "…", "by": "Automatik",
        "stationIds": ["…"] },
      { "key": "proba:check", "section": "artwork", "plugin": "proba", "label": "Prüfen", "state": "done", "stationIds": [] },
      { "key": "opus:step:4710", "section": "production", "plugin": "opus", "label": "Laminieren", "state": "skipped", "hint": "Laminieren vergessen" },
      { "key": "opus:step:4711", "section": "production", "plugin": "opus", "label": "Schneiden", "state": "current", "stationIds": ["…"] }
    ] } } }
```
`stationIds` = eingerichtete Ordo-Stationen, die zu diesem Schritt passen (für Sprung und Hervorhebung, `ldd-order-path` `to`). Positionen
ohne Ordo-Akte fehlen. Fehler eines Plugins beim Sammeln brechen den Weg nicht ab: der Abschnitt kommt dann aus Ordos Rückfall.

#### 5.13.3 Aktionen (Regelweg und Ausnahmen, Konzept 4.5, §11.4)
**Route `GET /order/{ordoOrderId}/actions`** (`ld_ordo_position:read`): `{positions: {<positionId>: {canEdit, canMove, actions: [...]}}}`, eine Anfrage
für die ganze Akte. Je Aktion `{key, kind: 'rule'|'exception'|'specific', reasonRequired, targets?, options?}`. `canEdit = false` → `actions` leer.
Ab 1.53.5 `canMove` (bool): `true` genau dann, wenn `GET /position/{id}/move-targets` für diesen Benutzer eine Quelle fände (5.34.2):
Recht `ld_ordo.move` (oder Chef/Admin) und die Position liegt an einer Station eines Arbeitsplatzes, den der Benutzer bearbeitet
(bei Halt durch eine Verschiebung an deren Zielstation); Chef/Admin immer. Unabhängig von `canEdit`. Der Arbeitsplatz zeigt „Verschieben“
nur bei `canMove = true`; fehlt das Feld (älterer Kern), gilt allein das Recht `ld_ordo.move`.
**Ab 1.39:** `forward` trägt zusätzlich `next: {label, stationIds[], final}` für den Weiter-Knopf (Admin-Design 7.38): der nächste offene Schritt des
Regelwegs nach `current` (5.13.2, `done`/`skipped` übersprungen). `label` = Name der ersten bekannten Ordo-Station des Schritts, sonst der Schrittname (Text
oder `{de-DE, en-GB}` wie `label` der Schritte); `stationIds` wie am Schritt; ohne weiteren Schritt `{label: '', stationIds: [], final: true}` („Abschließen“).

| `key` | Art | Bedeutung | Ziele / Optionen | Grund |
|---|---|---|---|---|
| `forward` | Regelweg | aktueller Schritt erledigt und **quittiert**, weiter zum nächsten Schritt des Regelwegs. Nur, wenn der Eigentümer ihn am Schritt anbietet (z. B. Kundenfreigabe: keiner, der Kunde gibt frei; „im Auftrag freigeben“ bleibt Probas Fachaktion mit Grund) | – | nein |
| `back` | Regelweg | zurück; **Opus-Job wird angehalten, nicht gelöscht** (F3 a) | `targets`: `artwork` „zur Datenprüfung“ (= Anfrage an Proba, 5.13.5), `service` „zum Kundenservice“ (Position angehalten + Aufgabe `returned`), dazu frühere Schritte **desselben Abschnitts** `step:<key>` | ja |
| `hold` / `resume` | Regelweg | Position stoppt überall (Ordo `on_hold`, Opus-Schritt `blocked`) bzw. läuft weiter; das Ziel von `resume` rechnet der Server aus (Status vor dem Anhalten, wie 5.11.2) | – | `hold` ja, `resume` ja |
| `problem` | Regelweg | Aufgabe an einen Arbeitsplatz (5.13.7). Hat der Eigentümer des aktuellen Schritts einen eigenen Dialog (Schritt-Feld `problemHandler`, z. B. Opus mit Gründen, Prüfliste, Mail), führt der Knopf diesen aus (`options.handler`); Ordo legt die Aufgabe dann aus dessen Ereignis an (`opus.step.problem_reported` mit `holdJob`), nie doppelt. Ab 1.36 erledigt `opus.step.unblocked` („Problem gelöst, freigeben“) die offene Problem-Aufgabe aus Opus (Protokoll `task_done`, Grund „In Opus gelöst“) und hebt einen dabei gesetzten Halt auf: zurück auf den Status vor dem Halt (bei älteren Aufgaben ohne diese Angabe `in_production`); ein älterer Halt (z. B. Zahlung) bleibt | `options`: `workspaces[] {id, name}`, `holdJob` (Häkchen „Job anhalten“, S-OP-3 c), `handler` | Text Pflicht |
| `move` | Ausnahme | verschieben, vor oder zurück, **nur innerhalb des aktuellen Abschnitts** (§11.4); zwischen Abschnitten nur über `forward`, `back`, `reroute`. **Im Abschnitt `artwork` nur zurück**; vorwärts dort nur Schritt für Schritt mit `forward` (P1 c) | `targets`: Schritte und passende Stationen desselben Abschnitts, auch Stationen ohne Schritt im Job (Opus fügt dann einen Schritt ein, wie „Schritt hinzufügen“) | ja |
| `skip` | Ausnahme | aktuellen Schritt auslassen; er wird als **„übersprungen“ quittiert**, Position geht zum nächsten Schritt | nur wenn `skippable`, **nie im Abschnitt `artwork`**; ganze Abschnitte nur, wo der Regelweg sie auslässt (z. B. Wareneingang → direkt Versand) | ja |
| `reroute` | Ausnahme | intern ↔ Lieferant umleiten; führt die bestehende Route `assign` bzw. `cancel-redirect/*` aus (Dialog `lo-assignment-modal`) | – | ja (wie bisher) |
| `return` | Ausnahme | „Zurück auf den Regelweg“: nimmt das Kennzeichen „Weg verlassen“ von Hand weg (nur Chef) | – | ja |
| `specific:<name>` | Fachaktion | eine **Hauptaktion** (`primary: true`) und bei Bedarf weitere Fachaktionen des Eigentümers, z. B. Ordo „Bestellen“, „Geprüft“ (Lagerprüfung), „Eingegangen“ (Wareneingang), Proba „Korrigierte Version hochladen“, „Herunterladen“ (P4) | `label`, `icon`, `primary`, `options.handler` (im Browser über `registerStationType` … `actions` des Eigentümers ausgeführt; Grund und Pflichtfelder regelt der Eigentümer) | je nach Aktion |

**Route `POST /position/{positionId}/action/{key}`** (`ld_ordo_position:update` + Regel unten), Anfrage `{reason?, target?, holdJob?,
workspaceId?, text?}`, Antwort `{path}` (Weg der Position wie 5.13.2) bzw. bei `problem` zusätzlich `{taskId}`. Fehler: 400
`LD_ORDO__INVALID` mit Text (Aktion gerade nicht erlaubt, Grund fehlt, Ziel unbekannt, Eigentümer lehnt ab), 403 ohne Recht, 404.

**Wer darf** (bis Stufe 3 ohne neue Rechte): Shop-Admin und `ld_ordo.chef` immer; sonst `ld_ordo_position:update` **und** das
Bearbeiten-Recht des Stationstyps des aktuellen Schritts (`privileges.edit` aus `ordo.station_types.collect`, für Ordo-Abschnitte die
Bereichsrechte wie `OrdoAcl::mayHandle`). Ausnahmen (`move`, `skip`) darf, wer die aktuelle Station bearbeiten darf (Konzept 4.5);
`return` nur Chef. Stufe 3 ersetzt das durch die Arbeitsplatz-Rechte.

**„Weg verlassen“** (nur `move` und `skip`; `back` gehört zum Regelweg): Position bekommt das
Kennzeichen (5.13.9), Chip in Listen und Akte, Eintrag im Protokoll. Das Kennzeichen geht weg, sobald die Position an einem Schritt des
Regelwegs regulär quittiert wird (`forward`) oder per `return`; im Protokoll bleibt es.

#### 5.13.4 Ausführen beim Eigentümer: Server-Ereignis `ordo.position_path.execute`
Ordo verschickt es (nur der Name) für Schritte, die einem anderen Plugin gehören. Lesen: `getAction()` (`forward`, `back`, `move`, `skip`),
`getStepKey()`, `getTargetKey()` (bei `back`/`move`), `getReason()`, `getActor()` `{userId, userName}`, `getPosition()` (wie 5.13.2),
`getContext()`. Antworten: `handled(array $result = [])` bzw. `fail(string $message)` (Text für den Benutzer). Meldet niemand `handled`,
antwortet die Route mit 400 „Diese Aktion ist gerade nicht möglich.“ Ordo schaltet danach nur den eigenen Status, wenn nötig
(z. B. letzter Opus-Schritt quittiert → Opus meldet wie heute `opus.job.finished`, daraus wie bisher `ready_to_ship`).
Für `hold`, `resume`, `back` → `service`/`artwork` und `problem` mit `holdJob` gibt es **kein** `execute`: Ordo schaltet den Status
(`on_hold` bzw. zurück), die Fach-Plugins reagieren auf die Ereignisse in 5.13.6.

#### 5.13.5 Anfrage an die Datenprüfung (P1 c)
In die Datenprüfung verschiebt niemand von außen; `back` mit Ziel `artwork` (oder die Route unten) stellt eine **Anfrage an Proba**.
- Route `POST /position/{positionId}/artwork-request` (wie `back`), Anfrage `{reason}` → `{requestId}`; Position wird angehalten
  (`on_hold`, Grund „Anfrage an die Datenprüfung: …“), Aufgabe `artwork_request` (Bereich `artwork`, `sourceRef` = `requestId`).
  Höchstens eine offene Anfrage je Position. **Solange sie offen ist, bietet Ordo `forward`, `resume`, `move` und `skip` nicht an**
  (nur `problem`, Notiz und – für den Chef – `return`). Ist die Position schon aus anderem Grund angehalten (z. B. Zahlung), bleibt dieser
  Halt bestehen; Ordo merkt sich den älteren Grund und stellt ihn nach der Entscheidung wieder her.
- Ereignis **`ordo.artwork.request`** (Flow Builder, `getValues()['request']` = `{requestId, positionId, lineItemId, orderId, reason,
  fromStep, actor, eventId}`). Proba legt die Anfrage in seinen Eingang („Anfragen von außen“) und entscheidet.
- Antwort von Proba: **`proba.artwork.request_decided`** `{requestId, lineItemId, decision: accepted|declined, note, actor, eventId}`
  (`note` bei `declined` Pflicht; dieselbe `eventId` bzw. eine schon entschiedene `requestId` ändert nichts).
  `accepted` → Ordo hebt den Anfrage-Halt auf und setzt die Position auf `artwork_check` (Automatik, Grund aus `note`); **was in der
  Datenprüfung weiter geschieht (neue Prüfrunde, Rücknahme einer erteilten Kundenfreigabe), entscheidet nur Proba** und meldet es mit seinen
  bisherigen Ereignissen. Der Opus-Job bleibt angehalten, bis Proba wieder freigibt. Kommt die Position danach wieder auf `released`,
trägt `ordo.position.state_changed` das Feld `afterArtworkRequest` (= `requestId`); Opus löst dann die von Ordo gesetzte Blockade und setzt
**denselben** Job auf den ersten Schritt (RIP) zurück (neue Daten = neu rippen; Verlauf und Einstellungen bleiben, kein zweiter Job).
  `declined` → Ordo hebt den Anfrage-Halt auf (Status vor der Anfrage; ein älterer Halt bleibt) und gibt der anfragenden Stelle eine
  Aufgabe `artwork_request_declined` mit `note`. Aufgabe `artwork_request` wird in beiden Fällen erledigt.
- **Kundenfreigabe während des Anhaltens:** Der Kunde darf eine angehaltene Position weiter freigeben (Datenfreigabe ist unabhängig);
  gesperrt ist nur die Übergabe an die Produktion durch Mitarbeiter, bis die Position fortgesetzt ist.
- Ohne Proba: Ordo setzt die Position direkt auf `artwork_check` (eigener Bereich Datenprüfung), Grund Pflicht.
- **Ab 1.52 (5.34.6):** Die neue Route `POST /move` mit einer Zielstation im Abschnitt `artwork` stellt **keine** Anfrage, sondern legt die Position
  direkt in den Eingang (P1 c geändert, Benutzer 25.12.). `back` → `artwork` und `artwork-request` bleiben Anfragen wie oben.

#### 5.13.6 Ereignisse (Flow Builder, `ScalarValuesAware`, `getValues()['path']`)
| Ereignis | Wann | Werte (zusätzlich `positionId`, `lineItemId`, `orderId`, `actor`, `reason`, `eventId`) |
|---|---|---|
| `ordo.position.path_action` | nach jeder Aktion aus 5.13.3 | `action`, `fromStep`, `toStep`, `section`, `offPath` (bool), `holdJob` |
| `ordo.position.path_left` | Kennzeichen „Weg verlassen“ gesetzt (`move`, `skip`) | `action`, `fromStep`, `toStep` |
| `ordo.position.step_skipped` | Schritt als übersprungen quittiert | `stepKey`, `plugin`, `section` |
| `ordo.position.path_returned` | Kennzeichen weg (`forward` auf dem Regelweg oder `return`) | `how` (`forward`/`manual`) |
| `ordo.artwork.request` | 5.13.5 | `request` |
| `ordo.position.goods_received` | Wareneingang quittiert (5.13.8) | `next` (`production`/`shipping`), `processes[]` (Opus legt genau diese Schritte plus PACK an; ohne Angabe nur die Weiterverarbeitung ohne Druck und RIP, plus PACK; bei `shipping` nur PACK) |
| `ordo.task.problem_reported` | Problem gemeldet (5.13.7) | `taskId`, `workspaceId`, `text`, `holdJob` |

**Anhalten und Fortsetzen für Opus** (F3 a, S-OP-3 c): Opus hört auf das bestehende `ordo.position.state_changed`:
`to = on_hold` → laufender bzw. nächster Schritt `blocked` (Grund aus `reason`, Kennung „von Ordo angehalten“); `from = on_hold` →
nur die so blockierten Schritte wieder frei. **Nie** abbrechen; abgebrochen wird weiter nur bei `cancelled` und Umleiten.

#### 5.13.7 Problem melden, Wiedervorlage und Zuständigkeit (S-OP-3 c, E5)
`ld_ordo_task` (5.1) bekommt neue Felder (nur lesen): `workspaceId` (Ordo-Arbeitsplatz, an den die Aufgabe geht; leer = Bereich wie bisher),
`assignedUserId` (zuständige Person, E5), `offerId` (Angebot, E5). Neue `type`: `problem`, `returned` („zurück zum Kundenservice“),
`follow_up` (Wiedervorlage), `artwork_request`, `artwork_request_declined`, `stock_missing` (5.13.8). Sichtbar ist eine Aufgabe mit
`workspaceId` für alle, die den Arbeitsplatz bearbeiten oder ansehen, und immer für Chef; `area` bleibt zusätzlich gesetzt (Rückfall ohne
eingerichtete Arbeitsplätze).
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `POST /position/{positionId}/problem` | wie `action/problem` | `{text, workspaceId?, area?, holdJob}` (Text Pflicht; ohne beides: Kundenservice) | `{taskId}`; mit `holdJob` zusätzlich `on_hold` |
| `POST /follow-up` | Ordo-Bearbeiten-Recht (`ld_ordo_position:update`) | `{ordoOrderId? \| positionId? \| offerId?, dueAt, text, assignedUserId?, workspaceId?}` (genau ein Bezug, `dueAt` Pflicht) | `{taskId}` |
| `POST /task/{taskId}/assign` | wie `task/{id}/done` | `{assignedUserId \| null, workspaceId?, reason?}` | 204 |
`done` und `snooze` wie bisher. Protokolltypen `problem_reported`, `follow_up_set`, `task_assigned`.

#### 5.13.8 Ordo-Stationstypen (Server `ordo.station_types.collect`, Browser `registerStationType`)
| `key` | `kind` | Was liegt dort | Fachaktion | Vorschläge (A2) |
|---|---|---|---|---|
| `ordo.supplier` | flow | offene Positionen mit diesem Ziel: `config.supplierId` (Lieferant aus LieferLotse) oder `config.internal: true` (**INTERN**, ab 1.27 ohne Positionen, die noch in der Lagerprüfung stehen); Vorgabe `hideWhenEmpty: true` (LL-S3 b) | – | je aktivem Lieferanten und INTERN |
| `ordo.order_supplier` | flow | „Bestellen“: Lieferanten-Positionen nach der Freigabe ohne aktive Lieferantenbestellung; optional `config.supplierId` | „Bestellen“ (bestehende Route `supplier/{id}/preview|send`) | eine Station |
| `ordo.goods_in` | flow | „Wareneingang“: Lieferantenware, die über uns läuft (Feld `goodsIn`, Weg legt der Kundenservice fest, S-OP-4 a) | „Eingegangen“ → `next` `production` (Weiterverarbeitung, Opus legt den Job an) oder `shipping` (`ready_to_ship`; Opus legt wie bei Artikeln ohne Druck einen Job „nur Verpackung“ an) | eine Station |
| `ordo.stock_check` | flow | „Lagerprüfung“: Handelsware (ohne Mensura-Konfiguration, ohne Druckdaten) mit Ziel intern, noch nicht geprüft | „Geprüft“ (Häkchen, F6 c) bzw. „Nicht da“ → Aufgabe `stock_missing` an den Kundenservice (nachbestellen oder beim Lieferanten bestellen); **kein Tor**, der Auftrag wartet nicht | eine Station |
| `ordo.tasks` | overview | Aufgaben und Wiedervorlagen des Arbeitsplatzes (`config.workspaceId`, leer = der Arbeitsplatz, aus dem geöffnet) | – | eine je Arbeitsplatz |
| `ordo.off_path` | overview | Positionen mit „Weg verlassen“ (Liste für den Chef) | `return` | eine Station |

Felder an `ld_ordo_position` (nur lesen, schreibt der Kern): `goodsIn` (JSON oder `null`: `{next, processes, reason, at, userId, userName,
receivedAt?, receivedBy?}`) und `stockCheck` (JSON oder `null`: `{result: ok|missing, note, at, userId, userName}`).
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `POST /position/{positionId}/goods-in` | `ld_ordo.editor` | `{next: production\|shipping\|null, processes?: [opusProcessId], reason}` (`null` = wieder direkt an den Kunden; `processes` = Arbeitsschritte der Weiterverarbeitung, die der Kundenservice auswählt, Liste lesend aus Opus `ld_opus_process`, wenn Opus aktiv ist) | `{goodsIn}`; 400 bei interner Position oder schon versendet |
| `POST /position/{positionId}/stock-check` | `ld_ordo_position:update` + Bereich `service` | `{result, note?}` | `{stockCheck}` |
| `POST /stations/counts` | `ld_ordo_position:read` (ab 1.27; vorher angemeldeter Admin-Benutzer) | `{stationIds[]}` (nur Ordo-Typen) | `{<stationId>: {count, warn}}` – eine Abfrage für alle. **Muster für fremde Typen:** jedes Plugin zählt seine Stationen über eine eigene Route im `counts(stations)` seines `registerStationType` (DESIGN.md 7.20); `stations` enthält alle Stationen des Typs mit `config`, so dass z. B. Proba die Auffangstation (Rest aller Filter) selbst rechnet |
| `GET /station/{stationId}/positions?page=&limit=&term=` | `ld_ordo_position:read` | – | `{total, positions[] {positionId, ordoOrderId, orderId, positionNumber, label, customer, state, dueDate, offPath, supplierName, deadline}}` (`deadline` ab 1.41, 5.24.2) |

**Lieferantenware über uns:** Ist `goodsIn` gesetzt, schaltet eine Versandmeldung des Lieferanten (`supplier_order_shipped`) die Position
**nicht** auf `shipped` und übergibt keine Sendung an Vectura (kein Kunden-Paket); Ordo protokolliert „Ware unterwegs zu uns“ und die
Position liegt im Wareneingang. Quittieren → `ordo.position.goods_received`, Status `in_production` bzw. `ready_to_ship`.

#### 5.13.9 Kennzeichen „Weg verlassen“ und Protokoll (E19)
Felder an `ld_ordo_position` (nur lesen): `offPath` (bool, Filter `equals offPath true`) und `offPathInfo` (JSON oder `null`, letzte Ausnahme:
`{action, reason, fromStep, toStep, at, userId, userName}`).
**Protokoll über alle Stationen:** `GET /order/{ordoOrderId}/history?positionId=&section=` (`ld_ordo_event:read`) → `{entries[] {id, at,
type, positionId, positionLabel, section, stationName, plugin, actor (Name oder „Automatik“), message, reason, offPath}}`, neueste zuerst.
Quelle ist `ld_ordo_event` (Ordo führt die `opus.*`, `proba.*`, `pecunia.*`-Einträge schon); `section`/`stationName` aus dem Weg.
Neue Protokolltypen: `path_forwarded`, `path_back`, `path_moved`, `path_skipped`, `path_left`, `path_returned`, `artwork_request`,
`artwork_request_decided`, `goods_in_set`, `goods_received`, `stock_checked`, `problem_reported`, `follow_up_set`, `task_assigned`,
`order_state_synced`. **Ein Eintrag je Vorgang:** meldet der Eigentümer denselben Vorgang mit eigenem Ereignis (z. B.
`opus.step.skipped` zu `skip`), fasst Ordo beides über die `eventId` bzw. die Aktion zu einem Protokolleintrag zusammen.

#### 5.13.10 Akte und Leiste im Browser (`lo-order-panel` erweitert, nur ergänzt)
`lo-order-panel` (5.11) zeigt ab 1.22 je Position den **Auftragsweg** (`ldd-order-path`) und für die gewählte Position die **Aktionsleiste**
(`ldd-station-actions`, Knöpfe aus `GET …/actions`), dazu „Problem melden“, Wiedervorlage und das Protokoll (E19). Damit haben die Akten von
Proba, Opus und Vectura dieselben Knöpfe, ohne eigenen Code. Neue optionale Props: `station-id` (geöffnete Station, für Hervorhebung und
Vorauswahl), `compact` (nur Weg und Knöpfe). Event `changed` meldet zusätzlich `forward`, `back`, `move`, `skip`, `problem`, `follow_up`,
`return`, `specific` (gleiche Form `{action, positionId}`).
**Shopware-Bestellansicht:** Ordo hängt `lo-order-panel` als rechte Spalte in `sw-order-detail` (alle Reiter) ein; Stationslisten öffnen die
Position dort (`sw.order.detail` mit `?ordoPosition=<positionId>&station=<id>&ws=<id>`). Arbeitsplatz-Benutzer erreichen sie nach dem
Muster DESIGN.md 7.12 (`allowedForeign: ['order.viewer']`, Route offen); das Rollenrecht `order.viewer` vergibt Stufe 3.

#### 5.13.11 Shopware-Status setzt nur Ordo (§11.4)
- **Bestellstatus** (`order.state`): Ordo schaltet über die Zustandsmaschine `open` → `in_progress` (erste Position nach der Annahme
  freigegeben oder in Arbeit), → `completed` mit `ordo.order.completed`, → `cancelled`, wenn alle Positionen storniert sind. Protokoll
  `order_state_synced`. Einstellung `ordoControlsOrderState` (Vorgabe an). Shopwares Mails an diesen Übergängen bleiben, wie im Flow Builder
  eingestellt.
  **Ab 1.38.3** (Testtag 20.12. B2): Der Wechsel `open` → `in_progress` allein läuft etwa 5 Sekunden verzögert über die
  Nachrichtenwarteschlange (`OrderStateSyncMessage`, neu gerechnet beim Ausführen). Grund: Er entsteht oft mitten im Zahlungswechsel
  (`paid` → Ordo gibt frei), und Shopware führt den Flow des inneren Wechsels vor dem des äußeren aus; so kam „Ihre Bestellung ist in
  Bearbeitung“ vor „Zahlung eingegangen“. `completed` und `cancelled` bleiben sofort (Reihenfolge der Abschlussmail, B15).
- **Lieferstatus** (`order_delivery.state`): setzt weiter Vectura aus den Sendungen (Vectura `DeliveryStateUpdater`), als Ausführender für
  Ordo; ohne Vectura setzt Ordo ihn aus `shipped`/Teilversand der Positionen.
- **Zahlstatus**: unverändert (Zahlungsanbieter, Buchhaltung, `payment/mark-paid`).
- In der Bestellansicht sperrt Ordo die Statusfelder für Bestell- und Lieferstatus (Hinweis „Den Status führt Ordo“, Link zur Seitenleiste);
  Shop-Admin kann über das Menü „trotzdem ändern“ (mit Grund, Protokoll), damit nichts festhängt.

#### 5.13.12 Was die Partner in Stufe 2 liefern (Abstimmung)
| Plugin | Liefert | Ohne das |
|---|---|---|
| **Proba** | `addSteps('proba', 'artwork', …)` (Eingang, Prüfen, Kundenfreigabe, Ausgang; `skippable: false`; `privileges.forward` `ld_proba.release` am Ausgang, P2 – die Rechte-Ableitung in Stufe 3 vergibt `release` nie aus „Bearbeiten“); `execute` für `forward`/`back`/`move` (zurück) im Abschnitt; Fachaktionen `specific:*` (P4); Anfragen `ordo.artwork.request` annehmen und mit `proba.artwork.request_decided` beantworten; eigene Stationstypen (Prüfen mit Filter, Auffangstation P3) | Ordo-Rückfall „Datenprüfung“, Anfrage = direkt `artwork_check` |
| **Opus** | `addSteps('opus', 'production'|'shipping', …)` (PACK/VERS unter `shipping`) aus dem Job (Schrittstatus abgebildet auf die eine Liste `done`/`current`/`planned`/`blocked`/`skipped`); `execute` für `forward` (Schritt fertig), `back`/`move` (innerhalb des Jobs), `skip` (`skipped`); Anhalten/Fortsetzen über `ordo.position.state_changed` (5.13.6); Job zu `ordo.position.goods_received` (mit `processes`); Neustart ab RIP nach `afterArtworkRequest`; eigener Problem-Dialog als `problemHandler` mit `holdJob` (Opus 0.18); `move` auf Stationen ohne Schritt fügt einen Schritt ein; `opus.station` selbst melden und über `counts(stations)` zählen | Ordo-Rückfall „Produktion“ |
| **LieferLotse** | nichts Pflicht. Ordo liest Lieferanten (`ld_supplier`, `internal`) und die Antworten wie bisher | – |
| **Vectura** | optional `addSteps('vectura', 'shipping', …)`, nur „Paketschein“/„Abholung“ (Verpackung und Versand-Sammelstation meldet Opus) | Ordo-Rückfall „Versand“ |

### 5.14 Stationen Stufe 3 „Rechte“ (ab 1.23, vom Benutzer freigegeben 2026-12-13)
Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1, §4.6, §5, §7 Stufe 3, §11.4 („Ordo schreibt nur in eigene, als ‚von Ordo
verwaltet‘ gekennzeichnete Rollen“). Stufe 1 und 2 bleiben unverändert; ohne eingerichtete Arbeitsplätze und ohne von Ordo verwaltete
Rollen ändert sich an keiner Rolle etwas. Migration ab 1795002900. **Nur ergänzt.** Eine Ausnahme ist die Einrichtung: Sie verlangt
künftig `ld_ordo.setup`. `ld_ordo.admin` gilt dafür als Übergang weiter (5.14.3).

#### 5.14.1 Grundsätze
- **Fachrechte bleiben in den Plugins.** Sie schützen die Daten am Server wie bisher. Ordo setzt sie in Rollen nur als
  **Alltagsrechte**, die es aus den zugewiesenen Arbeitsplätzen ableitet.
- **Nur eigene Rollen.** Ordo schreibt nur in Rollen, die als „von Ordo verwaltet“ gekennzeichnet sind (Entity `ld_ordo_role`, `manual = false`):
  - Rollen, die Ordo in der Einrichtung anlegt, sind von Anfang an verwaltet.
  - Bestehende Rollen sind „von Hand gepflegt“, bis der Einrichter das Häkchen **„Rolle von Hand pflegen“** abnimmt. Dabei erscheint eine
    Warnung, und die Abgabe an Ordo wird protokolliert.
  - Setzt der Einrichter das Häkchen wieder, nimmt das die Rolle aus. Ordo fasst sie dann nicht mehr an, und die bisher gesetzten Rechte
    bleiben, bis jemand sie von Hand ändert.
  - Das Feld `manual` an `ld_ordo_workspace_role` (1.21) ist damit abgelöst. Es bleibt lesbar und wirkt nicht.
- **Nur der automatische Teil.** Ordo merkt sich, was es selbst gesetzt hat (`ld_ordo_role.autoPrivileges`), und ersetzt beim Übernehmen
  nur diesen Teil: neu = (Rolle − bisher automatisch) ∪ jetzt automatisch. Von Hand ergänzte Rechte einer verwalteten Rolle bleiben;
  Shopwares Rolleneditor kann sie wie bisher pflegen.
- **Nie automatisch:** Ordo filtert diese Rechte aus dem automatischen Teil, egal welcher Typ sie meldet. Von Hand darf der Einrichter sie
  in jede Rolle eintragen.
  - Schlüssel auf `.purchase` und `.admin`, also EK/Kosten und Einrichten der Plugins.
  - `ld_ordo.setup`, `ld_pecunia.refund` (Erstattung auslösen), `ld_pecunia.editor` (alter Name von `ld_pecunia.admin`),
    `ld_pecunia.setup_flow` (Abläufe einrichten) und `ld_ordo.payment_release`.
  - Pecunias Funktionsrechte, die nur von Hand vergeben werden (Pecunia „Rechte je Funktion 1.0“): `ld_pecunia.payment`,
    `ld_pecunia.dunning`, `ld_pecunia.account`, `ld_pecunia.export` und `ld_pecunia.invoice_check`. Automatisch gibt es bei Pecunia
    nur `ld_pecunia.viewer` (Buchhaltung ansehen) und `ld_pecunia.handover` (Buchhaltung bearbeiten).
  - Alle Entity-Rechte auf `user_access_key`, `integration`, `integration_role`, `app`, `plugin`.
  - Schreibende Rechte (`create`, `update`, `delete`) auf `acl_role`, `acl_user_role`, `user`, `system_config`. Lesen bleibt erlaubt,
    weil manche Fachrechte Namen von Benutzern anzeigen.
- **Chef und Shop-Admin** dürfen weiter alles: Shop-Admin über Shopware, Chef über die Stationen mit `ld_ordo.chef` (Leitstand). Das ist ein
  Alltagsrecht der Station „Leitstand“, kein Einrichte-Recht.

#### 5.14.2 Welche Rechte eine Station bringt
Jede Station bringt für **Ansehen** (`view`) und **Bearbeiten** (`edit`) eine Liste von Rechte-Schlüsseln mit. Optional bringt sie
**Zusatzstufen** (`levels`) mit, die nur zusammen mit Bearbeiten gelten. Ein Beispiel ist Proba „Bearbeiten + Übergeben“ (P2).
Bearbeiten schließt Ansehen ein. Die Schlüssel sind die Rollenschlüssel der Administration (`ld_proba.editor`) oder Entity-Rechte
(`ld_ordo_position:update`).

| Woher | Wie |
|---|---|
| angemeldete Typen | `addType([... 'privileges' => ['view' => [], 'edit' => [], 'levels' => [['key' => 'handover', 'label' => {de-DE, en-GB}, 'privileges' => []]]]])`: `view`/`edit` gibt es seit 1.21, `levels` ist neu |
| Typ „Liste“ `list:<route>/<eintrag>` | neue Methode **`addListPrivileges(['route' => …, 'entry' => '<eintrag>' oder null für alle Einträge, 'view' => [], 'edit' => [], 'levels' => []])`** am Ereignis `ordo.station_types.collect`. Pro Route und Eintrag gilt die erste Meldung, ein Eintrag geht vor `null`. Ordo meldet mit Priorität −100 die Vorgaben unten, also gewinnt die Meldung des Plugins |

Vorgaben von Ordo (gelten, bis das Plugin selbst meldet):
| Station | Ansehen | Bearbeiten | Zusatzstufen |
|---|---|---|---|
| Ordo `list:ld.ordo.workspace/chef` (Leitstand) | `ld_ordo.viewer` | `ld_ordo.chef`, `ld_ordo.editor` | – |
| Ordo `…/service` | `ld_ordo.viewer` | `ld_ordo.service`, `ld_ordo.editor`, `ld_ordo.stage`, `ld_ordo.complaint`, `ld_ordo.complaint_decide` (ab 1.38.1) | – |
| Ordo `…/artwork`, `…/production`, `…/shipping` | `ld_ordo.viewer` | `ld_ordo.artwork` bzw. `.production` bzw. `.shipping` | – |
| Ordo `ordo.supplier`, `ordo.order_supplier`, `ordo.goods_in` | `ld_ordo.viewer` | `ld_ordo.editor` | – |
| Ordo `ordo.stock_check`, `ordo.tasks` | `ld_ordo.viewer` | `ld_ordo_position:update`, `ld_ordo_event:create` | – |
| Ordo `ordo.off_path` | `ld_ordo.viewer` | `ld_ordo.chef` | – |
| Proba `list:ld.proba.workspace/pruefung`, `…/ausgang` | `ld_proba.viewer` | `ld_proba.editor` (= prüfen und freigeben) | `handover` „Bearbeiten + Übergeben“: `ld_proba.release` (P2; vgl. 5.13.12) |
| Proba `…/eingang`, `…/freigabe` (und weitere) | `ld_proba.viewer` | `ld_proba.editor` | – |
| Proba `…/archiv` | `ld_proba.viewer` | – (nur lesend) | – |
| Opus `list:ld.opus.workspace/*`, `opus.station` | `ld_opus.viewer` | `ld_opus.worker` | – |
| Vectura `list:ld.vectura.dispatch/*` | `ld_vectura.viewer` | `ld_vectura.ship` | – |
| Pecunia `list:ld.pecunia.workspace/*` (alle Einträge) | `ld_pecunia.viewer` | `ld_pecunia.handover` (an Buchhaltung übergeben) | – (Zahlung buchen, Mahnen, Abläufe einrichten, Kundenkonten, Export und Rechnungskontrolle nur von Hand; `refund` und `admin` nie automatisch) |

**Ab 1.52:** Jede verwaltete Rolle mit mindestens einem gültigen Arbeitsplatz zum Bearbeiten bekommt zusätzlich `ld_ordo.move` (5.34.9).

**Grundrechte:** Jede verwaltete Rolle mit mindestens einem gültigen Arbeitsplatz bekommt `ld_ordo.viewer` (ab 1.28 auch Shopwares `order.viewer`, da die Akte die Shopware-Bestellansicht ist), damit sie Akte und
Seitenleiste sieht. Ab 1.30 kommen die Leserechte (`<entity>:read`) auf alle Entities dazu, die andere Plugins per Entity-Erweiterung
an die Entities der Bestellansicht hängen (`order`, `order_line_item`, `order_customer`, `order_address`, `order_delivery`,
`order_delivery_position`, `order_transaction`, `document`, `customer`, `customer_address`, `currency`, `country`, `country_state`,
`salutation`, `sales_channel`, `payment_method`, `shipping_method`; bei Viele-zu-viele auch die Zuordnungstabelle), z. B.
`mollie_subscription:read`. Shopware lädt sie in der Bestellansicht mit und antwortet ohne Recht mit 403. Ordo liest sie beim
Übernehmen aus den Entity-Definitionen; „nie automatisch“ (5.14.1) gilt auch hier. Dazu kommen die Pflichtrechte, die Shopware jedem Benutzer gibt (`getRequiredPrivileges()`, Sprache, eigene
Einstellungen). Zu den Ordo-Schlüsseln kommen die Entity-Rechte der Administration (5.14.4).

**Beispiel** für die Rolle „Datenprüfung“: Sie hat „Datenprüfung“ zum Bearbeiten mit Zusatzstufe „Übergeben“ und alle Arbeitsplätze zum
Ansehen. Daraus bekommt sie `ld_ordo.viewer`, `ld_ordo.artwork`, `ld_proba.viewer`, `ld_proba.editor` und `ld_proba.release`. Für die
anderen Arbeitsplätze kommen nur deren Ansehen-Schlüssel dazu, zum Beispiel `ld_opus.viewer`, `ld_vectura.viewer` und `ld_pecunia.viewer`.
`ld_proba.admin` und `ld_ordo.setup` bekommt sie nie automatisch.

**Ab 1.33 (Fehlerbehebung):**
- **Ansehen bringt nie `ld_ordo.chef`.** Steht `ld_ordo.chef` in der Ansehen-Liste einer Station, gilt stattdessen `ld_ordo.viewer`
  (betrifft `ordo.statistics`, 5.16.5). Die Station sehen dann nur Benutzer mit `ld_ordo.chef`. Sonst würde jede Rolle, die den
  Chef-Arbeitsplatz ansieht, zum Chef: `stations/mine` meldet für Chef alle Arbeitsplätze als `edit`.
- **Chef sieht Opus-Stationen nur an.** Bringt eine Rolle über einen Arbeitsplatz zum Bearbeiten `ld_ordo.chef` mit, bekommt sie
  `ld_opus.worker` aus keiner Zuweisung automatisch, sondern `ld_opus.viewer` (Rollenmodell, Checkliste Phase 12: sonst Sackgasse
  „keiner Station zugeordnet“ in Opus). Von Hand bleibt `ld_opus.worker` möglich.

**Ab 1.50.2 (Fehlerbehebung, Rollentest 22.12.):**
- **Sichtbarkeitsrecht je Stationstyp.** `ordo.statistics` sieht nur, wer `ld_ordo.chef` schon hat (Shop-Admin immer). Ohne das Recht
  fehlt die Station in `GET /stations/mine` (auch mit `?asRole=`, 5.30.3) und damit in Startseite, Widgets, Zählern und
  `ordo.station_access`; ein Arbeitsplatz, der nur aus solchen Stationen besteht, fehlt ganz. Im Rechte-Raster (5.30.2) hat die Rolle
  ohne `ld_ordo.chef` keine Zelle für die Station, außer sie ist ihr zum **Bearbeiten** zugewiesen (dann bleibt der Widerspruch
  `missing_edit` sichtbar).
- Das Sichtbarkeitsrecht steht in **keiner** Ansehen-Liste; die Ansehen-Liste der Statistik bleibt `ld_ordo.viewer` (Stationstyp-Daten
  unverändert). Eine Zuweisung „ansehen“ des Chef-Arbeitsplatzes bringt also weiter nur `ld_ordo.viewer`, „bearbeiten“ weiter
  `ld_ordo.chef`. Bisher lieferte `stations/mine` die Station an Nicht-Chefs im Modus `view`, die Statistik-Routen (5.16.5) und die
  Seite verlangen aber `ld_ordo.chef`.

#### 5.14.3 Neues Recht `ld_ordo.setup` (Einrichten)
- Es gehört zu den zusätzlichen Berechtigungen von Ordo und hat diese Abhängigkeiten in der Administration: `ld_ordo.viewer`,
  `ld_ordo.admin`, `ld_proba.admin`, `ld_opus.admin`, `ld_vectura.admin` und `ld_pecunia.admin`. Damit bündelt es die Einrichte-Rechte der
  Plugins; fehlt ein Plugin, entfällt sein Teil.
  - Entity-Rechte: die von `ld_ordo.admin` (5.12.1), dazu `ld_ordo_role:read` und `acl_user_role:read`.
  - Es wird nie automatisch vergeben.
- Diese Routen verlangen `ld_ordo.setup`: alle Einrichte-Routen aus 5.12.3 (`stations/setup`, `station*`, `workspace*`) und die neuen aus 5.14.5.
  ~~**Übergang:** `ld_ordo.admin` reicht bis zum Testtag weiter.~~ **Ab 1.27 entfällt der Übergang** (5.18): nur `ld_ordo.setup` bzw. Shop-Admin.
- Der Eintrag „Stationen und Arbeitsplätze“ unter „Einrichtung“ im Ordo-Arbeitsplatz erscheint mit `ld_ordo.setup` (bis 1.26 auch `ld_ordo.admin`).
- `ld_ordo.admin` allein bleibt für Ordos eigene Einstellungen, zum Beispiel den Statuskatalog (5.2).

#### 5.14.4 Entities und Felder (DAL lesen mit `ld_ordo.setup`; schreiben nur über die Routen 5.14.5)
| Entity / Feld | Inhalt |
|---|---|
| **`ld_ordo_role`** (neu) | `id`, `aclRoleId` (eindeutig, FK `acl_role`, löscht mit), `manual` (bool, Rolle von Hand pflegen), `createdByOrdo` (bool), `autoPrivileges` (JSON, was Ordo zuletzt gesetzt hat), `autoKeys` (JSON, die Schlüssel dazu), `appliedAt`, `appliedByUserId` |
| `ld_ordo_workspace_role.levels` (neu) | JSON-Liste der Zusatzstufen (nur bei `mode = edit`), z. B. `["handover"]` |
| `ld_ordo_workspace_role.privileges` (neu) | JSON, die beim letzten Übernehmen berechneten Rechte dieser Zuweisung (Schlüssel und Entity-Rechte). Daraus rechnet die Aufgabe für Vertretungen (5.14.6) ohne Browser neu |

Rolle ohne Eintrag in `ld_ordo_role` = von Hand gepflegt (Ordo fasst sie nicht an).

**Auflösung der Schlüssel:** Welche Entity-Rechte zu einem Rollenschlüssel gehören, steht nur in der Administration
(`addPrivilegeMappingEntry` der Plugins). Deshalb schickt die Einrichtung beim Übernehmen die Auflösung mit (`expansion`). Sie stammt aus
Shopwares `privileges.getPrivilegesForAdminPrivilegeKeys`, wie beim Speichern einer Rolle in Shopware. Schlüssel und Ableitung bestimmt der
Server; aus `expansion` nimmt er nur die Entity-Rechte zu den Schlüsseln, die er selbst berechnet hat. Was 5.14.1 „nie automatisch“
verbietet, filtert er heraus. Für Ordos eigene Schlüssel rechnet er ohne `expansion` (`OrdoAcl::expand`).

#### 5.14.5 Admin-Routen (Präfix `/api/_action/ld-ordo`, Recht `ld_ordo.setup`, Übergang `ld_ordo.admin`)
| Methode, Pfad | Anfrage | Antwort |
|---|---|---|
| `GET /stations/setup` (erweitert) | – | wie 5.12.3, zusätzlich: `roles[]` mit `{id, name, description, users[] {id, name}, managed, manual, createdByOrdo, keys[] (was Ordo jetzt setzen würde), neverAuto[] (Schlüssel der Rolle, die nie automatisch sind, zur Anzeige), appliedAt, inSync}`; `workspaces[].roles[]` mit `levels`, `expired`; `privileges` je Station `{view, edit, levels}` in `stations[]` |
| `POST /role` | `{id?, name? (Pflicht beim Anlegen, ≤ 80), description?, manual?}` | `{id}`. Ohne `id` wird eine Shopware-Rolle angelegt, die von Ordo verwaltet wird (`createdByOrdo`). Mit `id` ändert die Route `manual` und bei eigenen Rollen Name und Beschreibung. Ändert sich `manual`, entsteht ein Protokolleintrag |
| `POST /roles/apply` | `{expansion: {schlüssel: [entity-rechte]}, required: [pflichtrechte], roleIds?: []}` | `{roles: [{id, name, added[], removed[], keys[]}]}`: übernimmt die Alltagsrechte in alle verwalteten Rollen (oder nur `roleIds`) und speichert `privileges` je Zuweisung. Ab 1.31 422 `LD_ORDO__EXPANSION_MISSING`, wenn die Auflösung für einen fremden Schlüssel fehlt (nichts wird geändert). Die Einrichtung ruft das nach jedem Speichern eines Arbeitsplatzes oder einer Station selbst auf; der Knopf „Rechte jetzt übernehmen“ tut dasselbe |
| `POST /workspace` (erweitert) | `roles[]` zusätzlich `levels?` | wie 5.12.3. `manual` wird ignoriert (5.14.1) |

Fehler wie 1. Eine unbekannte Rolle ergibt 404. Name und Beschreibung fremder Rollen ändert die Route nicht; sie antwortet dann mit 400 und
dem Hinweis „in Shopware ändern“.

#### 5.14.6 Vertretung
- Eine Vertretung ist ein weiterer Arbeitsplatz zum **Bearbeiten**. Der Einrichter trägt ihn in der Rolle ein, wahlweise mit Enddatum
  („gültig bis“, `validUntil`, gibt es seit 1.21).
- Das Ende wirkt doppelt:
  - `stations/mine` lässt die abgelaufene Zuweisung weg (wie bisher).
  - Die geplante Aufgabe **`ld_ordo.role_expiry`** (stündlich) übernimmt die Rechte verwalteter Rollen mit abgelaufener Zuweisung neu. Sie
    rechnet aus den gespeicherten `privileges` der gültigen Zuweisungen und braucht dafür keinen Browser.
- Jede Übernahme, ob von Hand oder durch die Aufgabe, wird protokolliert (5.14.8).

#### 5.14.7 Anzeige
- **Einrichtung, neuer Reiter „Rollen“** (`/ordo-einrichtung/rollen`):
  - Jede Rolle zeigt ihre Benutzer und das Häkchen „Rolle von Hand pflegen“ (mit Hilfetext und Warnung beim Abnehmen).
  - Dazu ihre Arbeitsplätze mit Bearbeiten, Ansehen, Zusatzstufen und Vertretung bis.
  - Darunter steht **„Diese Rolle bekommt dadurch: …“**. Das sind die Schlüssel als lesbare Namen aus den Rechte-Snippets der Plugins,
    gruppiert nach Plugin.
  - Getrennt davon stehen „Von Hand vergeben (nie automatisch): …“ und der Zustand „übernommen am …“ bzw. „noch nicht übernommen“.
  - Knopf „Neue Rolle (von Ordo verwaltet)“.
- **Reiter „Arbeitsplätze“:** Bei Rollen mit Bearbeiten erscheinen die Zusatzstufen der enthaltenen Stationen als Häkchen,
  zum Beispiel „+ Übergeben an die Produktion“.
- **Shopware-Rolle** (`sw-users-permissions-role-detail`): eine Karte „Ordo“ mit „von Ordo verwaltet“ bzw. „von Hand gepflegt“, der Liste
  „Diese Rolle bekommt dadurch“ und einem Link in die Einrichtung. Die Karte ist nur mit `ld_ordo.setup` sichtbar.

#### 5.14.8 Protokoll (E19) und Ereignis
- Jede Übernahme schreibt einen Eintrag in das Log von Shopware (`ld_ordo.role`), mit Rolle, Benutzer bzw. „Automatik (Vertretung
  abgelaufen)“, `added` und `removed`.
- Das Ereignis `ordo.role.privileges_applied` (`roleId`, `added`, `removed`, `source` `setup`/`expiry`) ist nur ein Symfony-Ereignis, kein
  Flow-Ereignis.
- Die Aufträge betrifft das nicht, deshalb gibt es keinen Eintrag in `ld_ordo_event`.

#### 5.14.9 E18 Schulungs- und Hilfemodus
- Das gemeinsame Muster liefert Admin-Design (Vorlage, `sync.sh`), abgestimmt mit der Sitzung „Admin-Design-Entwicklung“.
- Ordo nutzt es in der Einrichtung, im Ordo-Arbeitsplatz und in der Seitenleiste, ohne eigenen Server-Teil.
- Gespeichert wird die Einstellung je Benutzer in `user_config`; Schlüssel und Verhalten bestimmt DESIGN.md (7.21, neu).

#### 5.14.10 Was die Partner liefern (Abstimmung)
| Plugin | Liefert | Ohne das |
|---|---|---|
| **Proba** | bestätigt am 13.12. (Archiv nur lesend, Übergeben nur an Prüfen und Ausgang); meldet später selbst über `addListPrivileges` je Eintrag (Proba-Nachtrag nach Freigabe) | Ordo-Vorgabe |
| **Pecunia** | **abgestimmt**: Rechte je Funktion 1.0, vom Benutzer freigegeben (Pecunia main 964bfe5, Code 3faba0c; Liste in sw6-pecunia/docs/INTEGRATION.md). Automatisch nur `ld_pecunia.viewer` (ansehen) und `ld_pecunia.handover` (bearbeiten); `payment`, `dunning`, `setup_flow`, `account`, `export`, `invoice_check` von Hand; `refund` und `admin` nie automatisch (`admin` gebündelt in `ld_ordo.setup`, `editor` bleibt Altname von `admin`). Merkzeichen `ld_pecunia_workspace:read/edit` setzt Pecunia selbst. | Buchhaltung nur Ansehen |
| **Opus, Vectura** | nichts Pflicht (Ordo-Vorgabe) | – |
| **Admin-Design** | Muster E18 (5.14.9) | Ordo zeigt Hilfe wie bisher |
| **Umgebung LD-DEV** | legt nach dem Merge die sechs Rollen (§5) über die Einrichtung an | – |

### 5.15 Stationen Stufe 4 „Versand und Zahlungsalltag“ (ab 1.24, vom Benutzer freigegeben 2026-12-13)
Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1, §4.7, §4.8, §7 Stufe 4, **§11.3**, §11.4 („eine Rechnung am Ende“, Benutzer
13.12.: „a) Eine Rechnung“), §11.8, §11.9 („nichts unnötig aufhalten“, „Sperre nur manuell“). Stufe 1 bis 3 bleiben unverändert.
Migration ab 1795003000. **Nur ergänzt.**

#### 5.15.1 Grundsätze
| Punkt | Festlegung |
|---|---|
| Wer macht was | **Ordo** entscheidet und führt: Zahlungstor, Teillieferung (Auswahl, Grund, Versandkosten), Sammelhinweis, Rechnung am Ende, Übergabekorb. **Opus** verpackt (Schritt PACK des Jobs = „Verpackung je Position“). **Vectura** führt den Ausgangskorb je Bestellung und macht den Paketschein, auch für eine freigegebene Teillieferung. **Pecunia** bestätigt Zahlungen (Buchhaltung) |
| Nichts aufhalten (§11.9) | Online-Zahlung und Rechnungskauf laufen automatisch; nur Vorkasse wartet, und die öffnet die Freigabe auf Nachweis sofort. Buchhaltung und Lexware sind **nie** ein Tor im Auftragsweg; sie bestätigen im Nachhinein |
| Sperren | Ordo sperrt **nie automatisch** (keine Kunden-, Auftrags- oder Versandsperre aus Mahnstand oder abgelehntem Nachweis). Es gibt nur Hinweise und Aufgaben; anhalten geht weiter von Hand (`hold`, 5.13.3) |
| Eine Rechnung | Die Rechnung entsteht **erst nach der letzten Sendung** (5.15.5); Teillieferungen bekommen keine Teilrechnung |
| Allein lauffähig | Ohne Vectura versendet Ordo selbst (Status `shipped` wie bisher) und setzt den Shopware-Lieferstatus (5.15.6); ohne Opus gibt es keinen Verpackungsschritt (Ordo-Rückfall „Versand“); ohne Pecunia bestätigt, wer `ld_ordo.payment_release` hat |

#### 5.15.2 Zahlungstor je Zahlart und Freigabe auf Nachweis (§4.8, §11.3)
Das Tor aus 5.3 bleibt; neu ist die Regel `proof_release` und der Zahlstatus für die Anzeige.
| Zahlart | Tor | `reason` (5.3) | Anzeige `paymentStatus` |
|---|---|---|---|
| Online (PayPal, Karte, Klarna …), bezahlt | offen, automatisch | `paid` | `paid` „Bezahlt“ |
| Rechnung (Einstellung E29) | offen, automatisch | `deferred_method` | `invoice_open` „Rechnung offen“ bzw. `paid`, sobald bezahlt (Lexware → Pecunia → Shopware „bezahlt“) |
| Vorkasse | **wartet** | – | `awaiting` „Wartet auf Zahlung“ |
| Vorkasse mit Freigabe auf Nachweis | offen, sofort | **`proof_release`** (neu) | `proof_unconfirmed` „Nachweis, unbestätigt“ bis zur Bestätigung, danach `paid` |
| Freigabe von Hand ohne Beleg (bisher, bleibt) | offen | `manual_release` | `released_manual` „Freigegeben ohne Zahlung“ |
Reihenfolge der Regeln in 5.3: `marked_paid`, `paid`, `deferred_method`, **`proof_release`**, `manual_release`. Proba und alle Leser von
`ordo.payment_clearance` sehen `cleared: true` mit `reason: proof_release`; das Ereignis `ordo.order.payment_cleared` kommt wie bei jeder
Freigabe (`reason` `proof_release`).

**Feld `paymentProof`** an `ld_ordo_order` (JSON oder `null`, nur lesen): `{status: unconfirmed|confirmed|rejected, files[] {mediaId, fileName, mimeType, size}, note, amount,
paidAt, at, userId, userName, confirmedAt, confirmedBy, confirmedHow: manual|paid, rejectedAt, rejectedBy, rejectReason, overdueNotifiedAt}`.

| Route (Präfix `/api/_action/ld-ordo`) | Recht | Anfrage | Wirkung |
|---|---|---|---|
| `POST /order/{ordoOrderId}/payment/proof` | `ld_ordo.payment_release` (Kundenservice, Chef; nie automatisch, 5.14) | `multipart/form-data` mit `files[]` (1–5 Dateien, JPG/PNG/HEIC/PDF, je ≤ 20 MB, Typ am Inhalt geprüft; Ordo legt sie im privaten Medienordner „Ordo Zahlungsnachweise“ ab) **oder** `mediaIds[]` schon hochgeladener Medien; dazu `note?, amount?, paidAt?`. Pflicht: mindestens ein Beleg | `paymentProof.status = unconfirmed`, Tor offen (`proof_release`), Protokoll `payment_proof_released`. 400, wenn die Zahlung schon geklärt ist oder kein Beleg dabei ist |
| `POST /order/{ordoOrderId}/payment/proof/confirm` | `ld_pecunia.payment` oder Chef/Shop-Admin; **ohne Pecunia** `ld_ordo.payment_release` | `{note?}` | `confirmed` (`confirmedHow: manual`); die letzte Zahlung geht über die Zustandsmaschine auf `paid` (wie `mark-paid`), Protokoll `payment_proof_confirmed` |
| `POST /order/{ordoOrderId}/payment/proof/reject` | wie `confirm` | `{reason}` (Pflicht) | `rejected`; Tor wieder zu für Positionen **vor** dem Tor (wie „Freigabe zurücknehmen“, Ereignis `payment_withdrawn`), Positionen dahinter laufen weiter (keine Sperre); Aufgabe `payment_proof_rejected` an Kundenservice und Chef, Protokoll `payment_proof_rejected` |
| `GET /order/{ordoOrderId}/payment` | wie bisher | – | zusätzlich `proof` (= `paymentProof`) und `paymentStatus` (Tabelle oben) |
| `GET /order/{ordoOrderId}/payment/proof/file/{mediaId}` | `ld_ordo_order:read` | – | die Belegdatei (nur Medien aus `paymentProof.files` dieser Akte; der Medienordner ist privat) |
- Wird die Zahlung auf anderem Weg `paid` (Lexware-OP-Liste über Pecunia, Buchhaltung, Zahlungsanbieter), bestätigt Ordo den Nachweis selbst
  (`confirmedHow: paid`, Automatik). Kein zweites `payment_cleared`.
- **Frist:** Einstellung `paymentProofConfirmDays` (Vorgabe 7, 0 = aus). Die Aufgabe `ld_ordo.payment_proof_check` (täglich) legt für jeden
  Nachweis, der länger unbestätigt ist, **einmal** die Aufgabe `payment_proof_overdue` an (Arbeitsplätze mit der Station `ordo.payment_proof`,
  sonst Bereich Kundenservice; Chef sieht sie immer) und setzt `overdueNotifiedAt`. Nur Hinweis, keine Sperre.
- Ereignisse (Flow Builder, `getValues()['payment']` wie 5.3, zusätzlich `proof`): `ordo.order.payment_proof_released`,
  `ordo.order.payment_proof_confirmed`, `ordo.order.payment_proof_rejected`.

#### 5.15.3 Teillieferung (§4.7, E13)
Knopf **„Teillieferung“** an der Bestellung (Seitenleiste `lo-order-panel`, Abschnitt Versand) und in Vecturas Ausgangskorb (ruft dieselbe
Route bzw. den Dialog `lo-partial-delivery-modal`). Der Kundenservice entscheidet auch über die Versandkosten.

**Feld `partialDeliveries`** an `ld_ordo_order` (JSON-Liste, nur lesen): `[{id, number (1, 2, …), lineItems[{orderLineItemId, positionId,
quantity}], reason, shippingCost {mode: none|customer, amountGross, note}, status: released|shipped|cancelled, shipmentIds[], at, userId,
userName, shippedAt}]`.
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /order/{ordoOrderId}/partial-delivery` | `ld_ordo_order:read` | – | `{positions[] {positionId, orderLineItemId, label, positionNumber, state, ready, shipped, inPartialDelivery}, partialDeliveries[], allowed, reasonIfNot, fullyShipped, invoice {documentId, number, createdAt, early} \| null, bundleHint[] (5.15.4)}`; `early` = Rechnung besteht schon, obwohl noch nicht alles versendet ist |
| `POST /order/{ordoOrderId}/partial-delivery` | Chef/Shop-Admin oder Bearbeiten im Bereich Kundenservice (`service`, wie `OrdoAcl::mayHandle`) | `{positionIds[] (≥ 1), reason (Pflicht), shippingCost: {mode: none\|customer, amountGross?, note?}}` | `{partialDelivery}`; 400 mit Text, wenn eine Position nicht versandbereit ist (`ready_to_ship`), schon in einer offenen Teillieferung steckt oder wenn danach nichts mehr offen bliebe (dann ist es keine Teillieferung) |
| `POST /order/{ordoOrderId}/partial-delivery/request` | `ld_vectura.ship` oder Ordo-Bearbeiten im Bereich Versand | `{positionIds[], text}` | `{taskId}`: Aufgabe `partial_delivery_request` an den Kundenservice („Logistik fragt Teillieferung an“) |
| `POST /order/{ordoOrderId}/partial-delivery/{partialDeliveryId}/cancel` | wie Anlegen | `{reason}` | nur solange `released` |
- Versandkosten: `none` = keine zusätzlichen Kosten (Vorgabe); `customer` = Kunde trägt `amountGross` (Pflicht, > 0): Ordo ändert die Bestellung
  **nicht** selbst (eine Neuberechnung über `RecalculationService` könnte Konfigurator-Preise aus Mensura verändern), sondern legt die
  Aufgabe `partial_delivery_charge` an den Kundenservice an, die Position „Versandkosten Teillieferung n“ von Hand hinzuzufügen, damit sie
  auf der einen Rechnung am Ende steht. Die Rechnung am Ende entsteht trotzdem automatisch.
- Ereignis **`ordo.order.partial_delivery_released`** (Flow Builder, `getValues()['partialDelivery']` = `{partialDeliveryId, number, orderId,
  lineItems[{orderLineItemId, quantity}], reason, shippingCost, actor, eventId}`) und `ordo.order.partial_delivery_cancelled`. Vectura gibt
  dafür im Ausgangskorb den Paketschein für genau diese Positionen frei; der Rest bleibt im Korb.
- Versendet: Meldet Vectura eine Sendung, deren Positionen eine offene Teillieferung abdecken (bzw. ohne Vectura: alle ihre Positionen
  `shipped`), setzt Ordo sie auf `shipped` (`shipmentIds`, `shippedAt`), Protokoll `partial_delivery_shipped`. Die Positionen selbst laufen
  wie bisher (`shipped`, Stand „Komplett versendet“ bzw. „Teilweise versendet“). Die Abdeckung erkennt Ordo an der `orderLineItemId`
  bzw. am Status der Positionen, **nicht an der Menge** (Vectura meldet Positionen einer Teillieferung mit `quantity: null` = ganze offene Menge).
- Vectura speichert Freigaben nicht selbst, sondern liest die offenen Teillieferungen aus `ordo.shipping_overview` (5.15.7); die Ereignisse
  bleiben für Flows. Eine Teillieferung ist mit ihrer Sendung verbraucht (`shipped`), der Rest bleibt im Ausgangskorb.
- **Dialog** `lo-partial-delivery-modal` (registriert, auch für andere Plugins): Props `ordoOrderId` (Pflicht), `lineItemIds[]` bzw.
  `preselect[]` (positionIds) als Vorauswahl; Ereignisse `close`, `released`, `requested` (und `done` nach beiden). Der Dialog entscheidet
  selbst nach Recht: Kundenservice/Chef geben frei, sonst (z. B. `ld_vectura.ship`) wird daraus eine Anfrage.
- Protokoll `partial_delivery_released`, `partial_delivery_cancelled`, `partial_delivery_shipped`, `partial_delivery_requested`.

#### 5.15.4 Sammelhinweis (E13, nur Vorschlag)
„Kunde X hat weitere versandbereite Bestellungen“: andere Bestellungen desselben Kunden (`order_customer.customer_id`; Gäste über die
Mail-Adresse) mit mindestens einer Position `ready_to_ship`, die noch nicht komplett versendet sind. Gleiche Lieferadresse wird angezeigt
(`sameAddress`), entscheidet aber nichts. Keine Sendungsgruppe, kein Zusammenlegen; das macht der Mensch im Ausgangskorb (echte
Sendungsgruppe später).
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `POST /shipping/bundle-hints` | `ld_ordo_order:read` | `{orderIds[]}` (höchstens 200) | `{<orderId>: [{orderId, orderNumber, ordoOrderId, readyPositions, openPositions, sameAddress}]}` (leer = kein Hinweis) |
Die Seitenleiste zeigt den Hinweis im Abschnitt Versand; Vectura holt ihn für alle Karten des Ausgangskorbs mit einer Anfrage (oder über 5.15.7).

#### 5.15.5 Rechnung am Ende (§11.4)
- **Komplett versendet** ist eine Bestellung, wenn alle nicht stornierten Positionen `shipped` oder `delivered` sind (Abholung: abgeholt) und
  mindestens eine versendet wurde. Dann meldet Ordo einmal **`ordo.order.fully_shipped`** (Flow Builder mit `order`, `getValues()['shipping']`
  = `{orderId, shippedAt, partialDeliveries, invoiceDocumentId, invoiceNumber, eventId}`; `invoiceNumber` ab 1.50.1, sonst `null`), Protokoll `order_fully_shipped`.
  Weitere Pakete oder Zustellmeldungen danach lösen es nicht noch einmal aus (`ShippingRules::fireFullyShipped`, Test „feuert nur einmal“).
- Einstellung `invoiceAfterLastShipment` (Vorgabe an): Ordo erzeugt dann die Shopware-Rechnung (`DocumentGenerator`, Belegart aus der
  Einstellung `invoiceDocumentType`, Vorgabe `invoice`; ZUGFeRD-Arten möglich, §11.1) mit Rechnungsdatum = Tag der letzten Sendung (`config.documentDate`; Pecunia rechnet daraus Fälligkeit, Skonto und Mahnbeginn), nur wenn
  die Bestellung noch keine gültige Rechnung hat. Protokoll `invoice_created` (bzw. `invoice_failed` + Aufgabe `invoice_failed` an den
  Kundenservice; ab 1.27 mit Knopf „Rechnung erneut erstellen“ = `POST /order/{ordoOrderId}/invoice/retry`, und die Aufgabe schließt automatisch, sobald eine Rechnung zur Bestellung entsteht, 5.18). Bei Rechnungskauf beginnt die Zahlungsfrist damit erst mit der letzten Sendung (Pecunia rechnet ab Rechnungsdatum).
- Der Versand der Rechnung an den Kunden läuft über einen Flow „Ordo: Rechnung nach der letzten Sendung“ (Auslöser `ordo.order.fully_shipped`,
  Rechnung im Anhang), den die Migration anlegt; abschaltbar im Flow Builder. **Ab 1.50.1** mit eigener Ordo-Vorlage
  `ld_ordo_invoice_after_shipment` (Betreff „Ihre Rechnung 1036 zur Bestellung 2610078“, Anrede nach F17, de/en; Migration 1795004760)
  statt Shopwares „Neues Dokument für Ihre Bestellung“. Die Migration stellt den Flow nur um, solange er noch auf Shopwares Rechnungsvorlage zeigt.
- Eine früher **von Hand** erstellte Rechnung verhindert Ordo nicht; die Seitenleiste zeigt dann „Rechnung schon erstellt, obwohl noch nicht
  alles versendet ist“ und Ordo erzeugt keine zweite.
- Stornierte Bestellungen (alle Positionen `cancelled`) lösen nichts aus.

#### 5.15.6 Lieferstatus (offener Punkt aus 5.13.11)
Mit Vectura setzt weiter Vectura den Lieferstatus aus den Sendungen (`ship_partially`/`ship`). **Ohne Vectura** setzt Ordo ihn nach jedem
Statuswechsel einer Position über die Zustandsmaschine: erste Position `shipped` und noch Positionen offen → `ship_partially`; komplett
versendet (5.15.5) → `ship`. Nur erlaubte Übergänge, Protokoll `order_state_synced` wie 5.13.11.

#### 5.15.7 Lesedienst für den Ausgangskorb (Vectura)
Öffentliche Service-ID **`ordo.shipping_overview`** (nur mit `container->has()`; Aufruf ohne Ordo-Klassen):
`forOrders(array $orderIds): array` → `{<orderId>: {ordoOrderId, complete: bool, readyCount, openCount, positions[] {orderLineItemId,
positionId, positionNumber, label, state, ready, shipped, stepLabel (aktueller Schritt aus dem Weg 5.13.2, z. B. „Laminieren“), section,
dueDate, onHold}, partialDeliveries[] (offene, 5.15.3), bundleHint[] (5.15.4), paymentStatus (5.15.2)}}`. Bestellungen ohne Ordo-Akte fehlen.
`stepLabel` ist in 1.24 der **Stand** der Position (Name aus `ld_ordo_stage`), später der aktuelle Schritt des Wegs; `section` ist in 1.24
noch `null`. `partialDeliveries[]` je Eintrag wie 5.15.3 (`id, number, lineItems[{orderLineItemId, positionId, quantity}], reason, shippingCost,
status, at, userId, userName`).
Wirft nie (Fehler → leeres Ergebnis, Log).
**Ab 1.38.2** (Testtag 20.12. R-1, 5.7.8): `replacementsReady(?array $orderIds = null, ?Context $context = null): array` → Liste der fertig produzierten, noch nicht
versendeten Ersatzteile aus Reklamationen `[{complaintId, complaintNumber, orderId, orderNumber, orderLineItemId, positionNumber,
reference (Jobnummer, sonst Referenz der Reklamationsposition), label, quantity (Stück), readyAt (ISO 8601), dueDate (Termin der Entscheidung
oder null)}]`. „Offen“ = `replacement.readyAt` gesetzt, `shippedAt` und `cancelledAt` leer, Reklamation nicht `resolved`. Ohne `$orderIds`
alle offenen. Nur Einträge, deren `orderLineItemId` eine Position dieser Bestellung ist (sonst entfällt der Eintrag). Ob die Bestellung
abgeholt wird, entscheidet Vectura selbst (Versandart der Bestellung) und zeigt den Ersatz dann unter „Abholung“. Vectura prüft mit
`method_exists`. Wirft nie.


**Ab 1.39 (Wunsch Vectura, A1):** je Position zusätzlich `opusStationId` – ID der Opus-Station, an der der Opus-Job der Position gerade liegt
(Opus `JobStatusProvider::forOrder` → `currentStation.id`, Opus-Vertrag `job-status.schema.json`), vergleichbar mit `config.opusStationIds` einer Ordo-Station;
`null` ohne Opus, ohne Job oder wenn der Job fertig bzw. abgebrochen ist.

#### 5.15.8 Übergabekorb Kundenservice → Buchhaltung (§4.6, §11.8)
Kundenservice übergibt der Buchhaltung, was er nicht selbst auslösen darf (Erstattung, Gutschrift, Zahlung klären, Mahnung/Erinnerung,
Sonstiges). Der Korb ist eine Ordo-Station; Pecunia kann die Übergaben später selbst führen (dann hört es auf die Ereignisse unten).
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `POST /order/{ordoOrderId}/handover` | **`ld_pecunia.handover`** oder Chef/Shop-Admin; ohne Pecunia `ld_ordo.editor` | `{topic: refund\|credit\|payment\|dunning\|other, text (Pflicht), amountGross?, mediaIds[]?}` | `{taskId}`: Aufgabe `accounting_handover` (Arbeitsplätze mit der Station `ordo.handover`, sonst Bereich `accounting`), Protokoll `accounting_handover` |
| `POST /task/{taskId}/done` (bestehend) | für `accounting_handover`: eines von `ld_pecunia.payment`, `ld_pecunia.refund`, `ld_pecunia.dunning` oder Chef/Shop-Admin | `{note?}` | Protokoll `accounting_handover_done` |
Ereignisse `ordo.accounting.handover_created` und `ordo.accounting.handover_done` (`getValues()['handover']` = `{taskId, orderId, topic, text,
amountGross, actor, eventId}`). Wer direkt auslösen darf (z. B. `ld_pecunia.refund`), braucht den Korb nicht (Stufe 2 „direkt auslösen“).

#### 5.15.9 Neue Ordo-Stationstypen (5.13.8 ergänzt)
| `key` | `kind` | Was liegt dort | Rechte `view` / `edit` | Fachaktion |
|---|---|---|---|---|
| `ordo.payment_proof` | flow | „Nachweise bestätigen“: Bestellungen mit `paymentProof.status = unconfirmed`, älteste zuerst, Frist überschritten als Warnung | `ld_pecunia.viewer` / `ld_pecunia.payment` (ohne Pecunia `ld_ordo.payment_release`) | „Bestätigen“, „Ablehnen“ |
| `ordo.handover` | flow | „Übergabekorb“: offene Aufgaben `accounting_handover` | `ld_pecunia.viewer` / `ld_pecunia.payment` (ohne Pecunia `ld_ordo.editor`) | „Erledigt“ |
| `ordo.partial_delivery` | overview | offene Teillieferungen und Anfragen (`partial_delivery_request`) für Kundenservice und Logistik | `ld_ordo_order:read` / Bereich `service` | „Teillieferung“ |
Vorschläge (A2): je eine Station. Die Rechte vergibt Stufe 3 automatisch nur im Rahmen von 5.14 (`ld_pecunia.payment` nie automatisch).

#### 5.15.10 Stationslisten und Akte (offene Punkte aus Stufe 2)
- `GET /station/{stationId}/positions` füllt **`dueDate`** (JJJJ-MM-TT): `ldDeliveryDate` der Bestellposition, sonst `ld_delivery_date` der
  Bestellung (gleiche Regel wie der Arbeitsplatz); neue Sortierung `sort=dueDate` (ohne Termin zuletzt), Vorgabe bleibt Bestelldatum.
- Bestellansicht: Bestell- und Lieferstatus sind **ausgegraut** (`disabled`) mit Hinweis „Den Status führt Ordo“, statt eine Auswahl nur
  abzufangen; Shop-Admin behält „Trotzdem ändern“ (5.13.11).
- `lo-order-panel` bekommt im Abschnitt Zahlung den Zahlstatus (5.15.2) mit „Freigabe auf Nachweis“, „Bestätigen“/„Ablehnen“ (nach Recht)
  und „An Buchhaltung übergeben“; im Abschnitt Versand Teillieferungen, Sammelhinweis und „Rechnung am Ende“ (erstellt am …).

#### 5.15.11 Hinweis bei Mahnstand (§11.9)
Bei einer neuen Bestellung eines Kunden mit Rechnungskauf-Sperre (`invoiceBlocked`, 5.10.2) oder hoher Mahnstufe (aus Pecunia-Einträgen
`dunning_*` der Kundenakten) zeigt die Seitenleiste nur einen **Hinweis** und legt eine Aufgabe `customer_dunning_hint` an den Kundenservice an.
Keine automatische Sperre, kein Halt. **In 1.24 nur vorbereitet** (Aufgabentyp vorhanden); das Auslösen folgt, sobald Pecunia die
Mahnstufe je Kunde lesbar liefert.

#### 5.15.12 Was die Partner in Stufe 4 liefern (Abstimmung, **abgestimmt 2026-12-13** mit Vectura, Opus und Pecunia)
| Plugin | Liefert | Ohne das |
|---|---|---|
| **Vectura** | **abgestimmt** (Vectura `contract/stationen-4`, `sendungen.md` Abschnitt 9): Stationstyp Versand/Ausgangskorb je Bestellung (fehlende Positionen grau mit Stand aus `ordo.shipping_overview`), Knopf „Teillieferung“ (ruft Ordo 5.15.3), Paketschein für komplette Bestellungen bzw. eine freigegebene Teillieferung (`ordo.order.partial_delivery_released`), Sammelhinweis aus 5.15.4/5.15.7; Lieferstatus wie bisher; `addSteps('vectura', 'shipping', …)` „Paketschein“ bzw. „Abholung“ (`current` bei `ready_to_ship`, `done` bei versendet). Liest Teillieferungen nur aus `ordo.shipping_overview` (ohne den Dienst wie bisher lesend per SQL, dann ohne Teillieferungen); bindet den Ordo-Dialog ein; „anfragen“ mit `ld_vectura.ship`; `dispatch/ship` lehnt eine unvollständige Bestellung ohne freigegebene Teillieferung ab (`LD_VECTURA__ORDER_INCOMPLETE`), `registerExternal` bleibt ohne Sperre; „Abholbereit“ bleibt Vecturas Route und Flow `ld_vectura.pickup.ready` | Ordo versendet selbst, Lieferstatus aus Ordo (5.15.6) |
| **Opus** | **abgestimmt** (Opus-Vertrag 0.19, main 1bb819f): „Verpackung je Position“ = Schritt PACK des Jobs (Station Verpackung = `opus.station` PACK), quittieren mit `forward`, Fehler → Problem melden / „Ersatz produzieren“; danach wie bisher `opus.job.finished` → `ready_to_ship`. Die Sammelstation VERS wird mit Vecturas Ausgangskorb nicht mehr gebraucht (bleibt technisch, nicht mehr einrichten). **Opus sammelt an PACK nur ohne Vecturas Ausgangskorb (Opus-Vertrag 0.19)**; mit Korb kommen `collect_waiting` und `pickup_ready` von Opus nicht mehr, für Ordo ändert sich nichts | Ordo-Rückfall „Versand“ |
| **Pecunia** | **abgestimmt**: `ld_pecunia.payment` = „Zahlung buchen und Nachweise bestätigen“ (Text in Pecunia `contract/zahlung-nachweis` 0b49a09, wartet auf Pecunias Freigabe; bis dahin alter Text, Recht unverändert) = Zahlung buchen **und Nachweise bestätigen/ablehnen** (Ordo-Routen 5.15.2); die Freigabe auf Nachweis selbst ist Ordos Recht `ld_ordo.payment_release`; Zahlungsfrist bei Rechnungskauf ab Rechnungsdatum (= letzte Sendung); optional Anzeige `paymentStatus`/`proof` im Arbeitsplatz Buchhaltung. Mahnwesen stoppt nur bei Shopware `paid`, „Nachweis, unbestätigt“ hält es nicht an (gewollt). Rechnungsdatum aus `config.documentDate`. Übergaben vorerst als Ordo-Station `ordo.handover` im Arbeitsplatz Buchhaltung; Pecunia kann den Korb später über die Ereignisse 5.15.8 übernehmen | Ordo-Stationen 5.15.9 |

### 5.16 Stationen Stufe 5 „Startseiten, Statistik, Akte im Rahmen“ (ab 1.25, Freigabe durch Umgebung (Regel 13.12.) 2026-12-13)
Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1, §5 (sechs Rollen), §7 Stufe 5, §10 (Nachkalkulation), **§11.4 „Die eine Akte“**
(Benutzer 13.12.: „Wie b mit c“), §11.5 (Kostensätze je Station), E17 (persönliche Kommunikation über Outlook und Starface). Stufe 1 bis 4
bleiben unverändert. Migration ab 1795003100 (nur Indizes). **Nur ergänzt.**

#### 5.16.1 Grundsätze
| Punkt | Festlegung |
|---|---|
| Eine Akte | bleibt die **Shopware-Bestellansicht** (`sw.order.detail`) mit Ordos rechter Spalte `lo-order-panel`; keine zweite Auftragsseite. Belege, Positionen ändern, Adressen bleiben Shopware-Kern |
| Wer zeigt an | **Admin-Design** liefert Rahmen, Ausblenden, neues Fenster und die Startseiten-Anzeige (`ldd-workspace-home`). **Ordo** liefert Daten (Kacheln, Statistik, Nachkalkulation), die Akte und die Entscheidung, wer die volle Shopware-Ansicht bekommt |
| Routine und Persönliches (E17) | Routine-Mails bleiben automatische Shopware-Mails (Flow Builder). **Persönliche** Mails und Anrufe laufen über Outlook (`mailto:`) und Starface (`tel:`); Shopware verschickt keine persönlichen Mails |
| Echte Zahlen | Kacheln rechnet der Server aus den echten Daten (keine Beispielwerte); eine Anfrage je Startseite, höchstens alle 60 s |
| EK | Nachkalkulation und Kostensätze nur mit `ld_ordo.purchase` **und** `ld_mensura.purchase` (`OrdoAcl::canSeePurchase`), serverseitig; nie in die Store-API |
| Allein lauffähig | Ohne Admin-Design-Rahmen (Vorlage < 4.2) öffnet die Akte wie bisher; ohne Fach-Plugin fehlen nur dessen Kacheln und Kostenteile |

#### 5.16.2 Akte im Arbeitsplatz-Rahmen (§11.4)
- `GET /stations/mine` (5.12.4) bekommt **`fullBackend: bool`**: `true` für Shop-Admin und `ld_ordo.chef`, sonst `false` (unverändert, KONZEPT-STATIONEN §11.4; ab 1.27 startet der Chef trotzdem im Leitstand, 5.18). Admin-Design blendet
  die Shopware-Oberfläche nur aus, wenn `configured && workspaces.length && !fullBackend`.
- Ordo meldet die Bestellansicht beim Rahmen an (Admin-Design ab 4.2, Name und Parameter nach Abstimmung mit Admin-Design):
  `registerFramedRoute({ route: 'sw.order.detail', keepTabs: ['sw.order.detail.general', 'sw.order.detail.details', 'sw.order.detail.documents'],
  title, newWindow: true })`. Für Arbeitsplatz-Benutzer: Shopware-Hauptmenü, Kopfleiste und alle übrigen Reiter (auch die anderer Plugins)
  ausgeblendet; sichtbar bleiben Arbeitsplatz-Leiste, Pfad „Arbeitsplatz › Station › Auftrag 10023“, Ordo-Kopfkarte und -Spalte, Positionen,
  Belege, Adressen. Der Guard des Rahmens leitet andere Shopware-Routen auf die Startseite um.
- **„In neuem Fenster öffnen“**: Knopf in der Akte (Admin-Design, Rahmen ohne Leiste, Adresse mit `ldWindow=1`), für den zweiten Bildschirm.
  Stationslisten öffnen die Akte wie bisher mit `?ordoPosition=&station=&ws=` (5.13.10).
- Chef und Shop-Admin sehen die volle Shopware-Ansicht wie bisher, mit Ordo-Spalte.
- Ohne Ordo-Arbeitsplätze für den Benutzer: alles wie heute.

#### 5.16.3 Persönliche Kommunikation: Knöpfe „Mail“ und „Anrufen“ (E17)
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /order/{orderId}/contact` | `ld_ordo_order:read` + `order:read` | `?lineItemId=` (optional) | `{email, name, company, phone, phoneDial, customerNumber, orderNumber, positionNumber, subject, templates[{key, label, body}]}` |
| `POST /order/{orderId}/contact-log` | `ld_ordo_event:create` | `{channel: mail\|call, lineItemId?, template?}` | 204; Protokoll `contact_mail` bzw. `contact_call` („Mail an … geöffnet“, „Anruf … gestartet“), damit die Akte zeigt, wer wann Kontakt aufgenommen hat |
- **Empfänger:** `order_customer.email`; Name aus `order_customer` (Firma, falls vorhanden). **Nummer:** Telefon der Rechnungsadresse, sonst der
  Lieferadresse; `phoneDial` = nur Ziffern mit führendem `+` (aus `00` wird `+`), leer → Knopf „Anrufen“ ausgegraut mit Hinweis „Keine
  Telefonnummer hinterlegt“.
- **Betreff:** „Bestellung 10023“ bzw. mit Position „Bestellung 10023 – Pos. 2“ (Positionsnummer wie 5.6), in der Sprache der Bestellung.
- **Textbausteine (nur reiner Text):** in 1.25 drei feste Bausteine als Snippets (`general` Allgemein, `artwork` Rückfrage Druckdaten,
  `delivery` Liefertermin) mit Platzhaltern `{name}`, `{orderNumber}`, `{position}`; Stufe 6 macht sie pflegbar (E17). Kein HTML, keine
  Anhänge; der Text ist so kurz, dass die `mailto:`-Adresse unter 1.800 Zeichen bleibt (sonst ohne Text).
- **Baustein** `lo-contact-buttons` (global registriert, auch für andere Plugins): Props `order-id` (Pflicht), `line-item-id`, `size`
  (`small`/`default`), `compact` (nur Icons). „Mail“ öffnet `mailto:<email>?subject=…&body=…` mit Auswahl des Textbausteins (Menü,
  „ohne Text“ zuerst), „Anrufen“ öffnet `tel:<phoneDial>` (Starface ist der `tel:`-Handler des Rechners). Danach `contact-log`.
  Lose Kopplung wie `lo-order-panel`: `Shopware.Component.getComponentRegistry().has('lo-contact-buttons')`.
- **Wo:** Ordo-Spalte der Akte (Kopf von `lo-order-panel`), Ordo-Stationslisten (`lo-station-queue`, je Zeile kompakt), Ordo-Auftragsliste
  und Aufgabenliste. Proba, Opus, Vectura und Pecunia dürfen den Baustein in ihre Listen setzen.

#### 5.16.4 Startseiten mit echten Zahlen (§5, A1 c)
**Eine Anfrage je Startseite:**
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /home` | angemeldet (wie `stations/mine`) | `?workspaceId=` (leer = Gesamt-Startseite der Person) | `{workspaceId, generatedAt, sections[{key, label, tiles[Kachel]}], stationTiles: {<stationId>: [Kachel]}}` |
- Gesamt-Startseite: alle Arbeitsplätze des Benutzers zum **Bearbeiten** (5.12.4), jede Kennzahl nur einmal; Startseite eines
  Arbeitsplatzes: nur dessen Stationen (auch „Ansehen“).
- **Kachel** (einfaches Array, für alle Plugins gleich):
  `{key, plugin, label, value (Zahl oder Text), format: number|currency|percent|duration|text, currency? (ISO, bei currency), unit?, state:
  ok|warn|err|muted, hint?, compare?: {value, label, trend: up|down|flat}, rows?: [{label, value, hint?, to?}] (höchstens 5, z. B. „wer hat
  bestellt“), series?: [{label, value}] (höchstens 31, kleines Balkendiagramm), to?: {name, params, query}, privilege?, order?}`.
  `duration` in **Sekunden**, `percent` als Prozentzahl (12.5 = „12,5 %“). `to` ist eine Admin-Route; die Akte als `{name: 'sw.order.detail', params: {id}}`.
- **Abschnitte** (`sections[].key`): `metrics` „Kennzahlen“ (Rolle, oben) und `attention` „Braucht Aufmerksamkeit“; Stationskacheln hängen
  über `stationTiles` an der Zählerkachel der Station (Admin-Design 7.20). `tiles(station)` im Browser (4.0) bleibt und zählt zusätzlich.
- **Server-Ereignis `ordo.home_tiles.collect`** für alle Plugins (auf den Namen hören, keine Ordo-Klasse): Getter `getScope()` (`overall`/`workspace`),
  `getWorkspaceId()`, `getStations()` (Arrays wie 5.12.4 mit `typeKey`, `plugin`, `config`, `workspaceId`, `mode`), `getUserId()`, `getContext()`
  (Admin-Quelle, `isAllowed()` prüft Rechte), `getRoleGroups()` (unten) und `addTile(array $tile, ?string $stationId = null, string $section =
  'metrics')`. Jedes Plugin liefert nur Kacheln zu **eigenen** Stationen und prüft seine Fachrechte selbst; Ordo verwirft zusätzlich Kacheln
  mit `privilege`, das der Benutzer nicht hat, und Kacheln zu fremden Stationen. Fehler eines Plugins → Log, die anderen Kacheln bleiben.
  Laufzeit je Plugin höchstens eine Abfrage je Kachelart (keine Schleife je Station).
- **Rollengruppen** (`getRoleGroups()`): Ordo leitet aus den Stationen der Startseite ab, welche Kennzahlen gelten (eine Station reicht):
  | Gruppe | erkannt an | Kennzahlen (Ordo) | Kennzahlen (Partner) |
  |---|---|---|---|
  | `chef` | `ordo.off_path`, `ordo.statistics`, Liste `ld.ordo.workspace/chef`; Chef/Admin immer | Umsatz heute und Monat (Vergleich Vormonat), überfällige Positionen, offene Reklamationen, offene Probleme, „Weg verlassen“ (Zeilen) | – |
  | `service` | Liste `ld.ordo.workspace/service`, `ordo.stock_check`, `ordo.supplier`, `ordo.order_supplier` (bis 1.26 auch `ordo.goods_in`, `ordo.partial_delivery`) | Umsatz heute (Vergleich Vortag, gleiche Uhrzeit), Bestellungen heute, wer hat bestellt (letzte 5), offene Warenkörbe (heute geändert), Wiedervorlagen heute | – |
  | `artwork` | Stationen von Proba, Liste `…/artwork` | Anfragen an die Datenprüfung offen (5.13.5) | **Proba:** zu prüfen, wartet auf Kunde, überfällig |
  | `production` | `opus.station`, Liste `…/production` | heute fällig, angehalten | **Opus:** Auslastung je Maschine/Arbeitsschritt |
  | `logistics` | Stationen von Vectura, `ordo.goods_in`, `ordo.partial_delivery` (ab 1.27), Liste `…/shipping` | Deadlines heute (nicht versendet), unvollständige Bestellungen (teils versandbereit), Sammelhinweise | **Vectura:** Abholung wartet, Paketscheine heute |
  | `accounting` | Stationen von Pecunia, `ordo.handover`, `ordo.payment_proof` | Übergaben offen, Nachweise unbestätigt (Frist überschritten = warn) | **Pecunia:** offene Rechnungen, Zahlungseingänge (7 Tage), fällige Mahnungen; ab Stufe 7 Abweichungen Lieferantenrechnungen |
- Zeitbezug: Tage nach der Zeitzone des Shops (`core.basicInformation`-Zeitzone, sonst Europe/Berlin); Umsatz = Summe `order.amountNet`
  der Bestellungen in der Live-Version ohne Storno, Währung des Systems (Fremdwährung über `currencyFactor`).
- Admin-Design (ab 4.2) holt die Daten mit `registerStationNav({ …, homeEndpoint: '/_action/ld-ordo/home' })` und zeigt `sections` über den
  Zählerkacheln.

#### 5.16.5 Chef-Statistik (§6, Stufe 5)
Ordo-Übersichtsstation **`ordo.statistics`** „Statistik“ (Typ in 5.13.8 ergänzt, `kind: overview`, Bearbeiten `ld_ordo.chef`, Ansehen bis 1.32 `ld_ordo.chef`, ab 1.33 `ld_ordo.viewer` (5.14.2), sichtbar ab 1.50.2 nur mit `ld_ordo.chef`;
Vorschlag A2: eine Station), Seite `ld.ordo.statistics` (`/ordo/statistik`) mit Reitern Umsatz, Durchlauf, Weg verlassen, Reklamationen und
(nur mit EK-Recht) Nachkalkulation.
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /statistics/revenue` | `ld_ordo.chef` | `?from=&to=&group=day\|month\|year&by=total\|customer\|product` | `{currency, total, count, series[{period, net, count}], top[{key, label, net, count}] (by ≠ total, 10)}` |
| `GET /statistics/flow` | `ld_ordo.chef` | `?from=&to=` | `{orders {count, medianSeconds, avgSeconds} (Bestellung → komplett versendet), stations[{key, label, section, count, medianSeconds, avgSeconds, p90Seconds, currentCount, currentOldestSeconds}]}` |
| `GET /statistics/off-path` | `ld_ordo.chef` | `?from=&to=&open=1` | `{count, items[{positionId, orderId, orderNumber, positionNumber, label, reason, at, userName, open}]}` |
| `GET /statistics/complaints` | `ld_ordo.chef` | `?from=&to=` | `{count, open, rate (Reklamationen je 100 Bestellungen), byReason[{key, label, count}], byDecision[{key, label, count}]}` |
| `GET /statistics/stale` (ab 1.40) | `ld_ordo.chef` | – (ohne Zeitraum) | `{count, days (2), items[{kind position\|complaint\|return, id, orderId, orderNumber, number, label, state, stateName, lastAt, lastType, lastText, days}]}`, älteste zuerst, höchstens 200 (5.23.2) |
- **Durchlauf- und Liegezeit je Station:** aus den Stand-Wechseln im Protokoll (`stage_changed`, 5.2): Liegezeit = Zeit vom Setzen eines Stands
  bis zum nächsten; „Station“ ist in 1.25 der **Stand** (`ld_ordo_stage`, mit Abschnitt `area`), der Weg-Schritt zählt mit, sobald die Partner ihn
  über `ordo.position_path.collect` mit Zeitstempel liefern. Feinere Zeiten je Maschine bleiben bei Opus (eigene Auswertung).
- Zeiträume höchstens 366 Tage je Anfrage (sonst 400).

#### 5.16.6 Nachkalkulation, erster Teil (E3, §10)
Nur mit `ld_ordo.purchase` + `ld_mensura.purchase`. Plan gegen Ist je Bestellung, Summe und Abweichung je Kunde, Artikel, Material.
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /costing` | wie oben | `?from=&to=&by=order\|customer\|product\|material&onlyDeviation=0\|1` | `{currency, totals{sale, planCost, actualCost, planMargin, actualMargin, actualShare}, planGroups, rows[{key, label, orderId?, orderNumber?, sale, planCost, actualCost, planMargin, actualMargin, deviation, parts}]}` |
| `GET /order/{ordoOrderId}/costing` | wie oben | – | eine Bestellung: `{sale, parts[{key, label, plan, actual, actualKind, source, note}], planGroups, planMargin, actualMargin, lines[…je Position, mit `planGroups`]}` |
**Kostenteile (`parts[].key`) in 1.25:**
| key | Plan | Ist | `actualKind` |
|---|---|---|---|
| `production` (Material, Maschine, Arbeit) | Mensura-Schnappschuss `purchaseTotal` je Position (`ld_mensura_order_line_item`) | = Plan (genaue Ist-Werte erst mit E9/E10) | `plan` |
| `supplier` | EK der Lieferanten-Positionen aus dem Schnappschuss | Lieferantenrechnung ab Stufe 7 (Pecunia-Rechnungskontrolle), bis dahin = Plan | `plan` bzw. `actual` |
| `shipping` | Vectura-Schätzung (Rang 4) | Vectura-Ist (höchster Rang < 4) | `actual`/`estimate` |
| `rework` (Nachproduktion, Reklamation) | 0 | Plan-EK der Position × Ersatzmenge / Menge aus Ordo-Reklamationen (Ausführung „neu produzieren“); Opus-Ersatz außerhalb einer Reklamation folgt (siehe unten) | `actual` |
- Verkauf = Netto der Positionen plus Versanderlös netto; Ertrag = Verkauf − Kosten. `actualShare` = Anteil der Kosten, die schon Ist sind
  (wie Vecturas Deckung „82 % Ist“).
- **Vectura** liefert die Versandkosten über einen öffentlichen Lesedienst **`vectura.shipping_costs`** `forOrders(array $orderIds): array` →
  `{<orderId>: {estimate, actual, best, actualShare, lines[{costType, amount, origin, rank}]}}` (netto, wirft nie). Festlegung (Vectura 13.12.):
  `estimate` = Summe Rang 4, `actual` = Summe Rang < 4 (oder null), `best` = `actual`, sonst `estimate`, `actualShare` = Anteil der Beträge mit Ist;
  Bestellungen ohne Eintrag fehlen als Schlüssel. Der Dienst ist eine Ergänzung des Vectura-Vertrags (Freigabe dort); Ordo ruft ihn optional
  (`on-invalid="null"`). Ohne Vectura bzw. ohne Eintrag fehlt der Teil `shipping` („keine Daten“).
- **Opus-Ersatz:** Ein Ersatz außerhalb einer Ordo-Reklamation (`opus.job.created` mit `kind` ≠ `REKLA`) zählt als `rework`, sobald Opus
  `quantity` mitliefert (Opus-Vertrag 0.20). `kind = REKLA` ist Ordos eigene Reklamation und wird nicht doppelt gezählt. In 1.25 nur Ordo-Reklamationen.
- **Mensura:** Ordo liest den Plan wie bisher lesend aus `ld_mensura_order_line_item` (`purchaseTotal`, `breakdown.purchase`), nur
  wenn die Tabelle existiert (Vorgehen seit Schritt 5, INTEGRATION „Mensura“). **Später** ersetzt Mensuras Lesedienst
  `mensura.cost_plan::forLineItems` den Direktzugriff (vorgemerkt für Mensuras nächste Bausitzung).
- **`planGroups`** (Plan-EK nach Gruppen, aus `breakdown.purchase.lines[].key`): `material` = Zeile `material`; `finishing` (Veredelung,
  Optionen) = `piece` × Menge − `material`, nur wenn `components.items` nicht leer ist, sonst null; `setup` = Zeile `setup`;
  `other` = `purchaseTotal` − die drei (Staffel, Prozente, Mindestpreis). Die Gruppen ergeben genau `purchaseTotal`. Eine Maschine gibt es im Plan
  nicht; der Plan-Versand steht nicht im Schnappschuss. `null`, wenn keine Position eine Aufschlüsselung hat.
- **Kostensätze je Station (§11.5, nur vorbereitet):** `ld_ordo_station.config.costRate = {amount, unit: hour|sqm|piece, validFrom}` (netto).
  Pflege in der Einrichtung, Feld nur mit EK-Recht sichtbar und gespeichert (Speichern ohne EK-Recht lässt den Wert unverändert);
  `stations/mine` und `stations/setup` liefern `costRate` nur mit EK-Recht. **Noch nicht** in die Rechnung einbezogen (braucht E10 Zeiten).

#### 5.16.7 Reste aus Stufe 4
- **`ordo.shipping_overview`** (5.15.7): `stepLabel` in der Sprache des **Admin-Benutzers** (Sprache des Aufrufer-Kontexts, Rückfall Systemsprache);
  neuer optionaler Parameter `forOrders(array $orderIds, ?Context $context = null)`, ohne Kontext wie bisher.
- **Hinweis bei hoher Mahnstufe** (5.15.11 jetzt ausgelöst): Bei jeder **neuen Bestellung** (`checkout.order.placed` bzw. Anlegen der Akte) fragt Ordo
  `pecunia.customer_dunning` `forCustomers([customerId])`; bei `high` oder `invoiceBlocked` legt Ordo einmal je Bestellung die Aufgabe
  `customer_dunning_hint` (Bereich Kundenservice) an, Text mit `levelName`, `openAmount`, `overdueCount`; Protokoll `customer_dunning_hint`.
  Die Seitenleiste zeigt den Hinweis aus derselben Abfrage (`GET /order/{ordoOrderId}/payment` zusätzlich `dunning` = Antwort des Dienstes
  oder `null`). Keine Sperre, kein Halt. Ohne Pecunia nichts.
- **Stationslisten** (5.13): `GET /station/{stationId}/positions` liefert je Position zusätzlich **`orderLineItemId`** (Bestellposition), damit
  die Kontakt-Knöpfe (5.16.3) den Betreff mit Positionsnummer bilden. Nur ergänzt, bestehende Felder unverändert.

#### 5.16.8 Neue Ordo-Stationstypen (5.13.8 ergänzt)
| `key` | `kind` | Rechte `view` / `edit` | Inhalt |
|---|---|---|---|
| `ordo.statistics` | overview | `ld_ordo.viewer` (bis 1.32 `ld_ordo.chef`) / `ld_ordo.chef` | Chef-Statistik und Nachkalkulation (5.16.5, 5.16.6) |

#### 5.16.9 Was die Partner in Stufe 5 liefern (Abstimmung 13.12.: alle zugestimmt)
| Plugin | Liefert | Ohne das |
|---|---|---|
| **Admin-Design** (zugestimmt, Vorlage 4.2.0 275f882) | Vorlage 4.2: `registerFramedRoute`, Ausblenden für Arbeitsplatz-Benutzer (`fullBackend`), „In neuem Fenster öffnen“, `homeEndpoint` mit `sections`/`stationTiles` in `ldd-workspace-home`; Muster „Kontakt-Knöpfe“ in DESIGN.md | Akte wie bisher, Startseite nur Zähler |
| **Proba** (zugestimmt) | Kacheln über `ordo.home_tiles.collect` (eigene Sitzung): zu prüfen, wartet auf Kunde, überfällig | nur Ordos „Anfragen“ |
| **Opus** (zugestimmt) | Kacheln: Auslastung je Maschine/Arbeitsschritt; `quantity` in `opus.job.created` (Opus-Vertrag 0.20) | nur Ordos „heute fällig“, „angehalten“ |
| **Vectura** (zugestimmt; `vectura.shipping_costs` braucht Vecturas eigene Freigabe, Bau nach der Testphase) | Kacheln: Abholung wartet, Paketscheine heute; Lesedienst `vectura.shipping_costs` (5.16.6) | ohne Versandkosten in der Nachkalkulation |
| **Pecunia** (zugestimmt; `customer_dunning` auf Pecunia-main 1cfa6cd) | Kacheln: offene Rechnungen, Zahlungseingänge, fällige Mahnungen; `pecunia.customer_dunning` (vorhanden, Pecunia-Vertrag Zahlungsalltag 1.0) | ohne Buchhaltungs-Kennzahlen und Mahnhinweis |
| **Mensura** (über Umgebung bestätigt) | nichts Neues; Ordo liest `purchaseTotal`/`breakdown.purchase`; später `mensura.cost_plan::forLineItems` | – |

### 5.17 Stationen Stufe 6 „Kundenservice“ (ab 1.26, Freigabe durch Umgebung (Regel 13.12.) 2026-12-14)
Grundlage: `fragenkatalog/KONZEPT-STATIONEN.md` Fassung 2.1, §7 Stufe 6, §9 **E6, E14, E17, E20, E21**, §11.1 (Routine-Mails Shopware,
Persönliches Outlook/Starface), **§11.4** (eine Akte, eine Rechnung am Ende), §11.7–11.9 (Erstattungen, „nichts unnötig aufhalten“).
E7 Sammelformen baut Opus mit eigenem Vertrag. Stufe 1 bis 5 bleiben unverändert. Migrationen ab 1795003200. **Nur ergänzt.**

#### 5.17.1 Grundsätze
| Punkt | Festlegung |
|---|---|
| Persönlicher Kontakt (USP) | Ordo **ersetzt kein Gespräch**. Jede Kundenansicht (Anfrage, Selbstbedienung, Retoure) zeigt Telefon und „persönliche Antwort“ sichtbar an. Automatik nur als Eingangsbestätigung und als Hinweis auf vorhandene Antworten; nie automatische Antworten, Stornos oder Nachberechnungen |
| Routine und Persönliches | Routine-Mails (Eingangsbestätigung, Rücksendeschein, Ergebnis der Retoure) verschickt Shopware über Flow und Mailvorlage. Persönliche Mails öffnet Outlook (`mailto:`) mit gepflegtem Textbaustein (5.17.3), Anrufe Starface (`tel:`) |
| Geld | Nachberechnung (E20) **nur von Hand**, nur mit dokumentierter Absprache mit dem Kunden. Beträge rechnet nie der Browser; Positionen an der Bestellung schreibt Pecunia (Fachplugin für Beträge, Belege, Erstattungen) |
| Eine Rechnung am Ende | Nachberechnungen kommen als Position an die Bestellung **vor** der Rechnung; sie erscheinen damit in der einen Rechnung nach der letzten Sendung (5.15). Gibt es schon eine Rechnung, entscheidet die Buchhaltung (Übergabekorb, 5.15) |
| Storefront | Formulare, Kontoseite und Portal bauen **Theme bzw. Partnerportal** in eigenen Sitzungen; Ordo liefert Store-API, Seitenerweiterung und Dienst (5.17.6), wie bei den Reklamationen (5.7.13) |
| Allein lauffähig | Ohne Pecunia, Vectura oder Proba wird der jeweilige Schritt zur Aufgabe (von Hand); der Vorgang läuft weiter |

#### 5.17.2 Angebote nachfassen (E6, ergänzt 5.9)
**Felder an `ld_ordo_offer`** (nur lesen, neu): `status` zusätzlich `closed` (erledigt ohne Bestellung); `closedReason` (`lost` „anders
entschieden“, `no_response` „keine Rückmeldung“, `replaced` „durch neues Angebot ersetzt“, `other`), `closedNote`, `closedAt`, `closedBy`
(Name); `customerName` (Firma bzw. Vor- und Nachname zum Zeitpunkt des Angebots, angemeldet; Gast `null`); `followUpAt` (beim Lesen aus der
offenen Aufgabe `follow_up` mit `offerId`, nicht gespeichert).

| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /offers` (erweitert) | `ld_ordo.viewer` | zusätzlich `open=1` (Status `created` mit Mail, `sent`, `opened`; nicht `ordered`/`closed`), `followUpDue=1` (Wiedervorlage fällig), `sort=followUpAt\|validUntil\|date` | je Eintrag zusätzlich `customerName`, `followUpAt`, `followUpTaskId`, `orderId`, `orderNumber`, `totalNet`, `expired` |
| `POST /offer/{id}/close` | `ld_ordo.service` | `{reason, note?}` (`note` Pflicht bei `other`) | Angebot; erledigt offene `follow_up`-Aufgaben des Angebots; Protokoll am Angebot `closed` |
| `POST /offer/{id}/reopen` | `ld_ordo.service` | `{note?}` | Angebot, Status wieder `sent` bzw. `opened` |
| `GET /order/{ordoOrderId}/offers` | `ld_ordo_order:read` | – | `{offers[{id, number, date, validUntil, totalNet, lineItemIds[]}]}`: Angebote, aus denen Positionen der Bestellung stammen (Payload `ldOrdoOffer`, 5.9.2) |

- **Als Wiedervorlage kennzeichnen** ist **kein Muss**: bestehende Route `POST /follow-up` mit `offerId` (5.13.7). Neu: Einstellung
  `offerFollowUpDays` (Vorgabe `0` = aus). Ist sie > 0, legt Ordo beim Versand der Angebotsmail (`status` `sent`) eine Wiedervorlage
  `sentAt + n Tage` an (Arbeitsplatz Kundenservice, ohne Person); `ordered` und `closed` erledigen sie.
- **Angebot → Auftrag sichtbar:** In der Akte zeigt `lo-order-panel` einen Chip „aus Angebot AN-…“ (öffnet das Angebot); im Angebot
  steht die Bestellnummer mit Link auf die Akte; Protokoll der Akte „Aus Angebot AN-…“ wie bisher.
- **Station `ordo.offers_open`** (`flow`, Rechte `view` `ld_ordo.viewer`, `edit` `ld_ordo.service`): offene Angebote, fällige Wiedervorlagen zuerst,
  dann nach `validUntil`; je Zeile Nummer, Kunde bzw. Mail, Summe netto, gültig bis, Status, Wiedervorlage, Kontakt-Knöpfe (5.17.3), Aktionen
  „Wiedervorlage“, „Erledigt“, „PDF“, „Erneut senden“. Abgelaufene Angebote bleiben `offerOpenGraceDays` (Vorgabe 30) Tage nach `validUntil`
  sichtbar. Zähler über `stations/counts` (Warnung = Anzahl fälliger Wiedervorlagen).
- **PDF** bleibt bei Ordo (5.9.3). Mensura liefert weiter nur Preise; `kern/angebot-pdf` bleibt Vorlage (5.9.5).
- **Kachel** über `ordo.home_tiles.collect`: `ordo.offers_follow_up` „Angebote nachfassen“ (fällige Wiedervorlagen, Rollengruppe `service`).

#### 5.17.3 Textbausteine (E17, ersetzt die festen Bausteine aus 5.16.3)
**Entity `ld_ordo_text_template`** (Admin-API nur lesen; schreiben über die Routen):
| Feld | Inhalt |
|---|---|
| `id`, `technicalName` | Schlüssel, eindeutig, `a-z0-9_` (die Bausteine aus 1.25 heißen `general`, `artwork`, `delivery` und bleiben erhalten) |
| `contexts` | Liste, wo der Baustein angeboten wird: `order` (Akte ohne Position), `position`, `offer`, `inquiry`, `complaint`, `return`; leer = überall |
| `texts` | je Sprache `{"de-DE": {label, subject?, body}, "en-GB": {…}}`; `subject` leer = Betreffvorschlag des Bezugs („Bestellung 10023 – Pos. 2“, „Ihr Angebot AN-10012“). Nur reiner Text, höchstens 1.500 Zeichen je `body` |
| `active`, `position` | anbieten ja/nein, Reihenfolge im Menü |
| `updatedAt`, `updatedBy` | wer zuletzt geändert hat (Name) |

**Platzhalter** (fehlende Werte werden leer, unbekannte bleiben stehen): `{salutation}` (Anrede aus Bestellung bzw. Kunde: „Sehr geehrte
Frau Müller“, „Sehr geehrter Herr Müller“, ohne Anrede „Guten Tag“; en-GB „Dear Ms Müller“ … „Hello“; ohne Komma, das steht im Baustein),
`{name}` (Firma, sonst Vor- und Nachname, wie 1.25), `{firstName}`, `{lastName}`, `{company}`, `{customerNumber}`, `{orderNumber}`,
`{position}` (Zusatz „ – Pos. 2“, wie 1.25), `{positionNumber}` („10023 - 2“), `{positionLabel}` (Produktname), `{offerNumber}`,
`{offerValidUntil}` (Datum in der Sprache des Kunden), `{inquiryTopic}`, `{returnNumber}`, `{userName}` (angemeldeter Mitarbeiter, für den
Gruß), `{shopName}`. Sprache = Sprache der Bestellung bzw. des Angebots (de-DE, sonst en-GB, wie 1.25).
**Signatur:** Den Gruß mit Namen bildet `{userName}` im Baustein; die Firmensignatur hängt Outlook an (keine Signatur aus Shopware).

| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /text-templates?context=` | `ld_ordo.viewer` | – | `{templates[]}` (alle Felder, `active` zuerst nach `position`) |
| `POST /text-template` | `ld_ordo.setup` | `{id?, technicalName, contexts, texts, active, position}` | Baustein; 400 bei doppeltem `technicalName`, leerem `label`/`body` in de-DE oder zu langem Text |
| `DELETE /text-template/{id}` | `ld_ordo.setup` | – | 204 |
| `POST /text-template/preview` | `ld_ordo.viewer` | `{texts \| templateId, context, id, lineItemId?}` | `{subject, body, mailtoLength}` mit Beispieldaten des Bezugs |
| `GET /order/{orderId}/contact` (erweitert) | wie 1.25 | `?lineItemId=` | `templates[{key, label, subject, body}]` jetzt aus `ld_ordo_text_template` mit Kontext `order` bzw. `position`, fertig ersetzt; ohne Einträge die festen aus 1.25 |
| `GET /contact/{context}/{id}` (neu) | `ld_ordo.viewer` | `context` = `offer` \| `inquiry` \| `complaint` \| `return` | gleiche Form wie `order/{orderId}/contact` (`email`, `name`, `company`, `phone`, `phoneDial`, `subject`, `templates`, `mailtoMax`) |
| `POST /contact-log` (neu, allgemein) | `ld_ordo_event:create` | `{context, id, channel, template?}` | 204; Protokoll `contact_mail`/`contact_call` an der Akte bzw. am Angebot, an der Anfrage, Retoure |

- **Länge:** `mailto:` bleibt unter 1.800 Zeichen. Ist es mit Text zu lang, öffnet Outlook ohne Text und der Text liegt in der Zwischenablage
  (Hinweis „Text in der Zwischenablage, mit Strg+V einfügen“).
- **Pflege:** Seite „Textbausteine“ in der Ordo-Einrichtung (`ld.ordo.text-templates`, Recht `ld_ordo.setup`), Platzhalter als anklickbare
  Chips, Vorschau mit einer echten Bestellung. Migration legt die drei Bausteine aus 1.25 und neu `offer_follow_up` „Angebot nachfassen“,
  `inquiry_answer` „Antwort auf Anfrage“, `return_info` „Retoure“, `data_service` „Datenservice abstimmen“ an (de-DE und en-GB).
- **`lo-contact-buttons`** bekommt die Props `context` und `context-id` (statt `order-id`, z. B. `context="offer"`); Auswahl wie bisher
  („ohne Text“ zuerst). Ab Admin-Design-Vorlage mit `templates`-Prop an `ldd-contact` zeigt Ordo das Menü dort, sonst sein eigenes.

#### 5.17.4 Datenservice nachberechnen (E20)
Nur **von Hand**, nur **nach Absprache mit dem Kunden**, nie automatisch. Neues Recht **`ld_ordo.charge`** „Nachberechnen“ (nie automatisch
aus Arbeitsplätzen, wie `payment_release`; Chef und Shop-Admin immer).

**Entity `ld_ordo_charge`** (nur lesen): `id`, `ordoOrderId`, `orderId`, `lineItemId` (Bezugsposition, optional), `kind` (`data_service`,
`other`), `label` (Text der Position, z. B. „Datenservice: Beschnitt ergänzt“), `minutes` (optional), `amountNet`, `taxRate`, `amountGross`,
`reason` (intern, Pflicht), `agreement` `{channel: phone|mail|in_person, note, at}` (Pflicht), `status` (`booked` \| `manual` \| `failed`),
`chargeLineItemId` (Position, die Pecunia angelegt hat), `error`, `userId`, `userName`, `createdAt`.

| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /order/{ordoOrderId}/charges` | `ld_ordo_order:read` | – | `{charges[], invoiceExists, rate, maxNet, pecunia}` (`rate` = Einstellung `dataServiceRate`, € netto je Stunde, Vorschlag; `pecunia` = Buchung möglich) |
| `POST /order/{ordoOrderId}/charge` | `ld_ordo.charge` | `{kind, label, lineItemId?, minutes?, amountNet, taxRate?, reason, agreement}`; `amountNet` > 0 und ≤ Einstellung `chargeMaxNet` (Vorgabe 500); `taxRate` leer = Steuersatz der Bezugsposition bzw. höchster der Bestellung | `{charge}`; Protokoll `charge_added`; Ereignis `ordo.order.charge_added` |

- **Ausführung über Pecunia** (Dienst `Lohndruckerei\Pecunia\Service\Charge\OrderChargeService`, lose, `on-invalid="null"`):
  `charge(string $chargeId, string $orderId, string $label, float $amountNet, float $taxRate, ?string $referenceLineItemId, string $reason, Context $context): array`
  → immer ein Array mit `status` (Abstimmung Pecunia 14.12., keine Ausnahme im Normalfall):
  - `charged` `{status, lineItemId, amountNet, amountGross, currencyIsoCode}`: Pecunia legt eine Position (Typ `custom`, Payload
    `ldOrdoCharge {chargeId, kind}`) an, rechnet die Summen der Bestellung neu (ohne Mensura-Positionen neu zu preisen), erneuert eine
    offene Zahlungsaufforderung und meldet `pecunia.order.charged` `{chargeId, orderId, lineItemId}`. Idempotent über `chargeId`
    (zweiter Aufruf: `charged` mit derselben `lineItemId`).
  - `invoice_exists`: Rechnung schon da, keine Nachtragsrechnung. Ordo bucht nicht, antwortet 400 `LD_ORDO__INVOICE_EXISTS` und bietet den
    Übergabekorb (5.15) mit vorbefülltem Text an (Thema `other`).
  - `already_paid`: Zahlung schon `paid`/`paid_partially` (Vorkasse, Mollie) – sonst entstünde eine offene Differenz ohne Aufforderung
    und Mahnung. Ordo bucht nicht, antwortet 400 `LD_ORDO__ALREADY_PAID`, Übergabekorb mit Thema `payment`. Eine Nachzahlungs-Aufforderung
    über die Differenz ist eine spätere Pecunia-Stufe.
  Ausnahmen nur bei echten Fehlern (Bestellung fehlt, ungültige Eingabe) → `failed` unten. Dienst-ID = Klassenname
  `Lohndruckerei\Pecunia\Service\Charge\OrderChargeService` (öffentlich), Ordo holt ihn als `object` mit `on-invalid="null"`.
- **Ohne Pecunia** oder bei Fehler: `status` `manual` bzw. `failed`, Aufgabe `charge_manual` (Bereich `service`, Chef sichtbar) „Position von
  Hand in der Bestellung ergänzen“. Ordo ändert die Bestellung **nicht** selbst.
- **Zahlung:** Vorkasse bereits bezahlt → Pecunia bucht nicht (`already_paid`, oben), die Buchhaltung klärt über den Übergabekorb; das
  Zahlungstor (5.3) **hält die Position nicht an** (§11.9). Noch unbezahlt: Pecunia erneuert die Zahlungsaufforderung. Rechnungskauf: in der
  einen Rechnung am Ende.
- **Auslöser aus der Datenprüfung (optional, Proba):** `proba.artwork.data_service_suggested` `{lineItemId, orderId, minutes?, note, actor,
  eventId}` (`note` Pflicht, `minutes` optional; nur mit `ld_proba.editor`, nie im Kundenbereich, in keiner Kundenmail und keiner
  Store-API; Proba protokolliert den Vorschlag in der Akte, berechnet und ändert nichts) → Ordo legt die Aufgabe `data_service_suggested` (Bereich `service`) „Datenservice mit dem Kunden abstimmen“ mit Knopf
  „Nachberechnen“ an. Proba berechnet nichts. Ohne Proba-Meldung: Aktion in der Akte jederzeit.
- **Akte:** Knopf „Nachberechnen“ mit Liste der Nachberechnungen in der Karte „Zahlung und Versand“ (Dialog: Art, Text, Minuten ×
  Stundensatz oder Betrag, Absprache mit dem Kunden als Pflicht, Grund). Rechnung schon da: Fehler `LD_ORDO__INVOICE_EXISTS` (400), der
  Dialog öffnet den Übergabekorb mit vorbefülltem Text.

#### 5.17.5 Retouren (E14, Ordo-Anteil)
Die Retoure ist ein **Vorgang an der Akte**, verwandt mit der Reklamation (5.7): eigene Entity, gleiche Rechte, gleiche Regulierung über Pecunia.
Den **Versand-Teil** (Rücksendeschein, Eingang der Ware) liefert **Vectura**. Individuell gefertigte Ware (Mensura-Konfiguration bzw. Druckdaten)
ist vom Widerruf ausgeschlossen: Ordo zeigt bei solchen Positionen den Hinweis „individuell gefertigt – nur Kulanz oder Reklamation“, sperrt
aber nicht.

**Entity `ld_ordo_return`** (nur lesen): `id`, `number` (Nummernkreis `ld_ordo_return`, `RT-{n}`), `ordoOrderId`, `orderId`, `complaintId`
(optional, aus einer Reklamation), `inquiryId` (optional, aus einer Anfrage), `positions[{orderLineItemId, positionNumber, label, quantity,
custom (bool)}]`, `reason` (`withdrawal` Widerruf, `wrong_delivery` Falschlieferung, `complaint` aus Reklamation, `goodwill` Kulanz,
`other`), `note`, `state`, `label` `{shipmentId, carrier, carrierName (ab 1.43.1, Anzeigename aus Vectura bzw. bei Hand-Schein der eingegebene Paketdienst, sonst null), trackingCode, documentId \| mediaId, createdAt, manual}`, `receipt` `{receivedAt,
by, condition: ok|damaged|incomplete, note}`, `resolution` (`refund_full`, `refund_partial`, `replacement`, `none`), `amount` `{net, gross}`,
`settlement` (Rückgabe von Pecunia), `history[]`, `createdBy`, `createdAt`, `updatedAt`.

**Status:** `requested` → `approved` (Rücksendung angenommen) → `label_sent` (Rücksendeschein beim Kunden) → `received` (Ware da, Zustand
erfasst) → `decided` (Ergebnis festgelegt) → `resolved` (Erstattung erledigt bzw. nichts zu erstatten); daneben `rejected` und `cancelled`.

| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /returns?state=&term=` | `ld_ordo.complaint` | – | Liste |
| `GET /return/{id}` | `ld_ordo.complaint` | – | Retoure mit Verlauf |
| `GET /order/{ordoOrderId}/returns` | `ld_ordo_order:read` | – | Retouren der Akte (Karte in der Seitenleiste) |
| `GET /return-options/{orderId}` | `ld_ordo.complaint` | – | `{positions[{orderLineItemId, positionNumber, label, quantity (versendet), returned, custom}]}` für den Dialog „Retoure anlegen“ |
| `POST /return` | `ld_ordo.complaint` | `{orderId, positions[{orderLineItemId, quantity}], reason, note?, complaintId?, inquiryId?}`; Menge ≤ versendete minus schon zurückgemeldete | Retoure `requested`; Aufgabe `return_review` |
| `POST /return/{id}/approve` | `ld_ordo.complaint` | `{label: auto\|manual\|none, note?}` | `auto` ruft Vectura (unten); `manual` erwartet den Schein über `label-upload`; `none` = Kunde schickt selbst |
| `POST /return/{id}/label-upload` | `ld_ordo.complaint` | Datei (PDF/PNG, ≤ 5 MB, privater Medienordner „Ordo Retouren“) | `label_sent`, Mail „Rücksendeschein“ |
| `POST /return/{id}/received` | `ld_ordo.complaint` | `{condition, note?, receivedAt?}` | `received` (ohne Vectura bzw. Eingang von Hand) |
| `POST /return/{id}/decide` | `ld_ordo.complaint_decide` | `{resolution, amountNet? \| percent?, note, refundQuantities?, confirmDoubleSettlement?, customerNote?}` (ab 1.43, 5.26; `customerNote` ab 1.51: nur bei `none`, ≤ 1000 Zeichen, Begründung für den Kunden; `note` bleibt intern) | `decided`; bei `refund_*` Regulierung über Pecunia |
| `POST /return/{id}/settle` | `ld_ordo.complaint_decide` | – | Regulierung erneut anstoßen (idempotent) |
| `POST /return/{id}/state` | `ld_ordo.complaint` | `{state: rejected\|cancelled\|resolved, reason}` (`resolved` nur aus `decided`: von Hand abschließen, z. B. ohne Pecunia) | Retoure |

- **Rücksendeschein über Vectura** (Dienst `vectura.return_label`, lose): `create(array $request, Context $context): array` mit
  `{returnId, returnNumber, orderId, positions[{orderLineItemId, quantity}], addressId (Lieferadresse der Bestellung), note}` →
  `{success, shipmentId?, carrier, carrierName? (ab 1.43.1, Vectura 971391f), trackingCode, mediaId | documentId, error, manual}` (bei `success` mindestens eines von `mediaId` –
  PDF im privaten Medienordner, Regelfall – und `documentId`; Vectura erzeugt keine Shopware-Dokumente). Erfolg → `label_sent`, Ordo
  verschickt die Mail „Ordo: Rücksendeschein“ (Flow, Schein im Anhang). `manual: true` bzw. Fehler → Aufgabe `return_label` (von Hand).
  Der Dienst wirft nie. **Bis zur Versanddienstleister-Anbindung (Vectura N6b/V2) liefert `create()` immer `{success: false, manual: true}`;
  der Normalfall ist also der Schein von Hand über `label-upload`.** Bei Vectura ist die Rücksendung eine eingehende Sendung (`inbound`):
  nicht im Ausgangskorb, nicht in Kacheln, keine Sperre `ORDER_INCOMPLETE`, keine Versandmail.
- **Eingang über Vectura:** Ordo hört auf `vectura.return.received` `{returnId, shipmentId?, receivedAt, condition, note, actor, eventId}`
  (Bindung an `returnId`; `shipmentId` fehlt, wenn der Kunde selbst schickt; `eventId` für Idempotenz)
  (Logistik scannt bzw. quittiert in Vecturas Station „Retouren-Eingang“) und optional `vectura.return.in_transit` (nur Protokoll). Danach
  `received` und Aufgabe `return_decide` (Bereich `service`, Chef sichtbar).
- **Regulierung über Pecunia:** derselbe Dienst wie bei der Reklamation, `settle(...)` mit `complaintId` = `returnId`, `complaintNumber` = `RT-…`,
  `type` `credit_full` (ganze Positionen) bzw. `price_reduction`, neu optional am Ende `?string $caseType = 'return'` (Belegtext „Retoure“
  statt „Reklamation“). `pecunia.complaint.settled` und `pecunia.refund.completed` tragen `caseType` (`complaint`|`return`); mit `return`
  und dieser ID ordnet Ordo sie der Retoure zu (ohne `caseType`: über die ID in `ld_ordo_return`); Erstattungen
  erscheinen wie alle in Pecunias Station „Erstattungen“ (§11.8). Ohne Pecunia: Aufgabe `return_refund_open`.
- **Ereignisse** (Flow Builder, `getValues()['return']`, mit `eventId`): `ordo.return.created`, `ordo.return.approved`, `ordo.return.label_sent`,
  `ordo.return.received`, `ordo.return.decided`, `ordo.return.resolved`. **Mails** (Shopware, Flows aktiv): „Ordo: Retoure angenommen“
  (ohne Schein, bei `label: none` mit Rücksendeadresse), „Ordo: Rücksendeschein“, „Ordo: Retoure abgeschlossen“ (mit Gutschrift; nennt das
  Ergebnis, bei `none` mit `return.customerNote`, falls gesetzt, ab 1.51).
- **Station `ordo.returns`** (`flow`, Rechte `ld_ordo.complaint` / `ld_ordo.complaint`): offene Retouren nach Status; **Kachel** `ordo.returns_open`.
- **Akte:** Karte „Retouren“ in `lo-order-panel` (nur wenn vorhanden), Aktion „Retoure anlegen“ im Menü; aus einer Reklamation Knopf
  „Rücksendung anfordern“ (setzt `complaintId`).
- **Kundenkonto/Portal:** Retoure anmelden geht über eine Anfrage mit Thema `return` (5.17.6); der Kundenservice legt daraus die Retoure an
  (persönlicher Kontakt bleibt). Lesend: `returns` in der Kundenansicht der Anfrage bzw. im Auftragsstand (Store-API 0.4).

#### 5.17.6 Kundenanfragen abfangen (E21)
**Entity `ld_ordo_inquiry`** (nur lesen): `id`, `number` (`AF-{n}`, Nummernkreis `ld_ordo_inquiry`), `orderId`, `ordoOrderId`, `lineItemId`,
`customerId`, `email`, `name`, `phone`, `topic`, `message` (≤ 5.000 Zeichen, Fremdtext: nur als Text anzeigen), `callbackRequested`,
`callbackTime` (Freitext „vormittags“), `channel` (`storefront`, `account`, `portal`, `mail`, `phone`, `manual`), `selfServiceShown` (welcher
Hinweis vorher angezeigt wurde), `status` (`open`, `in_progress`, `answered`, `closed`), `answerChannel` (`phone`, `mail`, `self_service`,
`none`), `note` (intern), `taskId`, `returnId`, `createdBy`, `closedAt`, `closedBy`, `createdAt`, `updatedAt`.

**Themen** (`topic`): `status` Auftragsstand, `artwork` neue Daten, `approval` Freigabe, `shipment` Sendung, `pickup` Abholung, `split`
Aufteilung/Teillieferung, `change` Änderung, `cancel` Storno, `feasibility` Machbarkeit, `offer` Angebot, `return` Rücksendung, `other`.

**Selbstbedienung** (der Server entscheidet je Thema aus dem Auftragsstand, Store-API 0.2): `status` → Auftragsstand im Konto; `artwork` →
Upload-Link von Proba, wenn die Position Daten braucht; `approval` → Freigabe-Link; `shipment` → Sendungsverfolgung; `pickup` → Abholhinweis
(Einstellung `pickupInfo`), wenn abholbereit; `offer` → „Angebot selbst als PDF im Warenkorb erstellen“; sonst nichts. **Die Anfrage bleibt immer
möglich** („Trotzdem persönlich fragen“), Telefon und Mail stehen immer daneben.

**Kundendienst `ordo.inquiry_customer`** (öffentlich, Aufrufer mit `on-invalid="null"`; Zugehörigkeit wie 5.7.13 über `$customerIds`):
- `options(?string $orderId, array $customerIds, Context)` → `{topics[{key, label, selfService: {type: progress|upload|approve|tracking|pickup|offer,
  text, url?, links?[]} | null}], positions[{lineItemId, positionNumber, label}], contact{phone, phoneDial, email, hours}}`.
- `create(array $customerIds, array $input, Context)` mit `{orderId?, lineItemId?, topic, message (10–5.000), callbackRequested?, phone?,
  callbackTime?, selfServiceShown?, origin: portal|storefront|account, actor{customerId, name}}` → Kundenansicht; Fehler als
  `InquiryInputException` (`getErrorCode()`, `getField()`, wie 5.7.13a).
- `list(array $customerIds, array $filter{status?, page, limit}, Context)` → `{items[{id, number, orderNumber, topic, status, createdAt}], total}`;
  Kunden sehen `status` nur als `open`/`answered`/`closed`, nie interne Notizen oder Mitarbeiternamen.

**Store-API 0.4** (`store-api.yaml`): `GET /store-api/ld-ordo/account/inquiry/options?orderId=`, `POST /store-api/ld-ordo/account/inquiry`,
`GET /store-api/ld-ordo/account/inquiries` (angemeldet, dieselbe Logik), **Gäste** `POST /store-api/ld-ordo/inquiry` mit `email`, `name` Pflicht
und optional `orderNumber` + `orderEmail` (nur wenn beides zu einer Bestellung passt, wird sie verknüpft; sonst ohne Bestellung, keine
Auskunft über fremde Bestellungen). Schutz: höchstens 5 Anfragen je Stunde je Kunde bzw. Mail-Adresse (429 `LD_ORDO__INQUIRY_TOO_MANY`);
Formular abgeschaltet (`inquiryActive` aus): 503 `LD_ORDO__INQUIRY_INACTIVE`, `options.active` = false. Storefront: Seitenerweiterung
`ldOrdoInquiry` (`options`) an der Bestell-Detailseite, damit Theme ohne Kontext-Token rendern kann (wie `ldOrdoProgress`).

| Route (Admin) | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /inquiries?status=&topic=&term=` | `ld_ordo.viewer` | – | Liste |
| `GET /inquiry/{id}` | `ld_ordo.viewer` | – | Anfrage mit Selbstbedienungs-Hinweis, Auftragsstand und Protokoll |
| `POST /inquiry` | `ld_ordo.service` | `{orderId?, lineItemId?, topic, message, channel: mail\|phone\|manual, email?, name?, phone?, callbackRequested?}`; ohne Bestellung Mail oder Telefon Pflicht | Anfrage (für Mails und Anrufe, die der Kundenservice erfasst; keine Eingangsmail) |
| `POST /inquiry/{id}/state` | `ld_ordo.service` | `{status, answerChannel?, note?}` (`answered`/`closed` → `answerChannel` Pflicht) | Anfrage; erledigt die Aufgabe bei `answered`/`closed` |
| `POST /inquiry/{id}/return` | `ld_ordo.complaint` | wie `POST /return` | Retoure (Thema `return`) |

- **Aufgabe** `customer_inquiry` (Bereich `service`, `sourceRef` = Anfrage-ID, Fälligkeit nach Einstellung `inquiryAnswerHours`, Vorgabe 24
  Arbeitsstunden ≈ nächster Werktag); Rückruf gewünscht → Titel „Rückruf: …“. `assign`/`snooze` wie 5.13.7.
- **Ereignisse:** `ordo.inquiry.created` (Mail „Ordo: Anfrage eingegangen“ an den Kunden, Flow aktiv, Text nennt Telefon und „wir melden uns
  persönlich“), `ordo.inquiry.answered`, `ordo.inquiry.closed` (ohne Mail). Keine Antwortmail aus Shopware: geantwortet wird persönlich.
- **Mail-Eingang:** Ordo liest kein Kundenpostfach (5.8.5 Teil B später); Mails erfasst der Kundenservice über `POST /inquiry` (`channel` `mail`).
- **Station `ordo.inquiries`** (`flow`, `ld_ordo.viewer` / `ld_ordo.service`): offene Anfragen, Rückrufe zuerst; Kontakt-Knöpfe mit Baustein
  `inquiry_answer`; **Kachel** `ordo.inquiries_open`.
- Einstellungen: `inquiryActive` (Vorgabe an), `inquiryPhone`, `inquiryHours` (Anzeige „Mo–Fr 8–17 Uhr“), `inquiryAnswerHours`, `pickupInfo`;
  für Retouren `returnAddress` (Mail „Retoure angenommen“ ohne Schein). `options` liefert zusätzlich `active` und `limits{messageMin, messageMax}`.

#### 5.17.7 Neue Aufgaben, Protokolltypen, Stationstypen
- **Aufgaben** (`ld_ordo_task.type`): `charge_manual`, `data_service_suggested`, `return_review`, `return_label`, `return_decide`,
  `return_refund_open`, `customer_inquiry`; Wiedervorlagen für Angebote bleiben `follow_up` mit `offerId`. Bereiche: `return_label` bei
  `shipping`, `return_refund_open` bei `chef` (wie `complaint_refund_open`), alle übrigen bei `service`.
- **Protokoll:** `charge_added`, `charge_failed`, `return_created`, `return_state_changed`, `return_settled`, `inquiry_created`,
  `inquiry_state_changed`, `offer_closed`, `offer_reopened`, `contact_mail`/`contact_call` jetzt auch für Angebot, Anfrage und Retoure.
- **Stationstypen:** `ordo.offers_open`, `ordo.returns`, `ordo.inquiries` (je eine Station als Vorschlag, A2). **Recht** `ld_ordo.charge` neu
  (Einrichten, nie automatisch).

#### 5.17.8 Was die Partner in Stufe 6 liefern (Abstimmung)
Zustimmungen (14.12.): **Proba** (mit Ergänzungen oben, Ereignis als Proba-Vertragsnachtrag), **Vectura** (mit Änderungen oben; Vectura-Teil
wird Vertrag in `sendungen.md`, Bau nach der Testphase), **Pecunia** (mit Änderungen oben; Pecunia-Vertragsnachtrag, Bau später),
**Admin-Design** (Vorlage 4.3.0 auf main, DESIGN.md 7.25: `ldd-contact` `templates`, Zwischenablage ab 1800 Zeichen, `ldd-token-editor`).
Partnerportal und Theme bauen ihren Teil aus der Bauliste; der Vertrag verlangt von ihnen nichts (bis dahin wie heute).

| Plugin | Liefert | Ohne das |
|---|---|---|
| **Pecunia** | `OrderChargeService::charge` (5.17.4) mit `pecunia.order.charged` und `invoice_exists`; `settle(…, ?caseType)` für Retouren (5.17.5) | Nachberechnung und Erstattung als Aufgabe von Hand |
| **Vectura** | Dienst `vectura.return_label::create` (bis N6b/V2 immer `manual`), Ereignisse `vectura.return.received` (+ optional `in_transit`), Station „Retouren-Eingang“ in der Logistik (nach der Testphase) | Rücksendeschein hochladen, Eingang von Hand in Ordo |
| **Proba** | optional `proba.artwork.data_service_suggested` aus der Prüfung (Fachaktion „Datenservice vorschlagen“) | Nachberechnen nur aus der Akte |
| **Partnerportal** | Anfrageformular und Liste über `ordo.inquiry_customer`; Selbstbedienungs-Hinweise anzeigen, Telefon immer sichtbar | Anfragen nur per Telefon/Mail |
| **Theme** | Kontoseite „Frage zur Bestellung“ (Seitenerweiterung `ldOrdoInquiry`, Store-API 0.4), Gast-Formular, Hinweise, Telefon immer sichtbar | wie heute (Shopware-Kontaktformular) |
| **Admin-Design** | `ldd-contact` mit Prop `templates` (Menü, Betreff je Baustein) und Zwischenablage, wenn der Text zu lang ist; Muster „Textbausteine pflegen“ (Platzhalter-Chips) | Ordo zeigt Menü und Hinweis selbst |
| **Mensura** | nichts (PDF bleibt in Ordo, 5.9.5) | – |


#### 5.17.9 Station „Reklamationen“ (ab 1.43.5, Entscheidung des Benutzers 22.12. F16)
- **Stationstyp `ordo.complaints`** „Reklamationen“ / “Complaints” (`flow`, Icon `regular-exclamation-triangle`, Ansehen `ld_ordo.viewer`,
  Bearbeiten `ld_ordo.complaint`, ohne `config`); eine Station als Vorschlag (A2). Gedacht für den Arbeitsplatz Kundenservice; die Chefin
  sieht sie an.
- **Inhalt:** offene Reklamationen (`ld_ordo_complaint.state` ≠ `resolved`), verspätete zuerst; Reiter wie die Reklamationsliste (5.7.15).
  Eigene Seite im Rahmen, Route `ld.ordo.complaints-open` (`/ordo/reklamationen`, Recht `ld_ordo.viewer`); ein Klick öffnet die
  Reklamation (5.7) im Fenster, Lesen über die DAL `ld_ordo_complaint`.
- **Zähler** über `POST /stations/counts` (vorgesehen, liefert Ordo Kern mit dem Zählvertrag `contract/zaehlung`): `count` = offene
  Reklamationen (zählt als „zu tun“), `warn` = neue, noch nicht angesehene (`submitted`); bis dahin ohne Zahl. Die Kachel bzw. das Widget
  `complaints_open` springt ab 1.43.5 auf diese Station.

### 5.18 Welle 1 „Korrekturen vor dem Neuaufbau“ (ab 1.27, Entwurf 2026-12-14)
Quelle: `fragenkatalog/KORREKTUREN-VOR-NEUAUFBAU.md` (O1–O15), Prüfberichte vom 14.12. Kein neues Feld, eine neue Route, eine Migration.

| Punkt | Änderung | Betrifft |
|---|---|---|
| O4 | `payment/mark-paid` nur Chef oder `ld_pecunia.payment` (ohne Pecunia `ld_ordo.payment_release`). Der Kundenservice gibt nur frei (auch auf Nachweis). Erinnern, Zahlungsinformation und Zahlungsaufforderung dürfen Kundenservice, Buchhaltung und Chef. **Bruch, vom Benutzer freigegeben 14.12. („JA“)** | Pecunia (Buchhaltung bucht in der Ordo-Akte) |
| O7 | Zahlstatus-Zuordnung 5.3.1; `paymentStatus` kennt zusätzlich `paid_partially` | Pecunia, Partnerportal (übernehmen die Tabelle) |
| O3 | Der Chef (kein Shop-Admin) startet nach der Anmeldung einmal im Leitstand `ld.ordo.home` im Arbeitsplatz-Rahmen statt im Shopware-Dashboard (Administration von Ordo). `fullBackend` bleibt `true` für Shop-Admin und Chef (§11.4); die volle Shopware-Ansicht erreicht er über „Zur Administration“ im Benutzermenü des Rahmens | – (Admin-Design unverändert) |
| O10 | Einrichtung nur mit `ld_ordo.setup` (Übergang `ld_ordo.admin` entfällt, 5.14.3); Route `ld.ordo.station.setup` verlangt `ld_ordo.setup` | Einrichtung |
| O9 | `POST /order/{ordoOrderId}/invoice/retry` (Kundenservice `ld_ordo.service`/`ld_ordo.editor`, Chef, `ld_pecunia.payment`): erstellt die Rechnung nach 5.15.5 erneut, keine zweite, wenn schon eine da ist → `{invoiceDocumentId, message}`; Aufgabe `invoice_failed` schließt automatisch, sobald ein Rechnungsbeleg zur Bestellung geschrieben wird | Pecunia (Mahnwesen startet mit der Rechnung) |
| O14 | `stations/counts` verlangt `ld_ordo_position:read`, zählt alle Ordo-Stationen in einer Abfrage; INTERN zeigt keine Positionen, die noch in der Lagerprüfung stehen | – |
| O6 | Vorgaberechte: Liste `ld.ordo.workspace/service` bearbeiten → zusätzlich `ld_pecunia.handover` (nur mit Pecunia). Opus-Stationen bearbeiten → `ld_opus.worker` (wie bisher; je Station lässt es sich nicht einschränken). Übergabe an die Produktion = Proba-Zusatzstufe „Bearbeiten + Übergeben“ (`ld_proba.release`, Einrichtung, Beschluss P2 a) | Pecunia, Opus, Proba (nur Einrichtung) |
| O11 | Rollengruppen 5.16.4: `ordo.goods_in` und `ordo.partial_delivery` = `logistics`; Gesamt-Startseite des Chefs nur Gruppe `chef`; Ordo-Kachel `overdue` mit Zeilen je Bereich, Bereichskacheln nur „heute fällig“ | alle Kachel-Lieferanten (Chef-Gesamtseite zeigt nur `chef`-Kacheln) |
| O15 | Ordo hört nicht mehr auf `proba.artwork.uploaded`, `.quick_checked`, `.checked` (Proba löst sie nie aus); Migration 1795003700 ersetzt das ungültige Symbol `regular-print` durch `regular-printer` | Proba (keine Änderung) |

### 5.19 Zentraler Arbeitstage-Kalender (ab 1.29, Entwurf 2026-12-15, KONZEPT-STATIONEN §11.12, §11.13, Entscheidung des Benutzers 15.12.)
Wortlaut: „Feiertage, Produktionsfreie Tage, Wochenenden, etc. sollten zentral gepflegt werden. Davon sind ja viele Faktoren abhängig,
Lieferzeit, Countdown, Mahnungen, etc.“ und „Es gibt noch Lieferfreie Tage z.B.“ **Eigentümer ist Ordo**, alle anderen lesen. Nur ergänzt.

#### 5.19.1 Tagesarten
Gefragt wird immer: „Ist Tag X ein **Tag der Art Y**?“ Fünf Arten (`type`):

| `type` | Bedeutung | gesperrt durch Eintrag der Art (`kinds`) | typischer Leser |
|---|---|---|---|
| `work` | Arbeitstag (Büro, Kundenservice, Buchhaltung) | `closed` | Pecunia Fristen/Mahnungen, Proba Erinnerungen, Ordo Reklamationsfristen, Anfragen |
| `production` | Produktionstag | `closed`, `no_production` | Mensura Lieferzeit, Opus, Vectura Produktionsprofil |
| `shipping` | Versandtag (wir übergeben Sendungen, Abholung) | `closed`, `no_shipping` | Vectura Versandtag, Mensura Lieferzeit |
| `delivery` | Zustelltag (der Versanddienstleister stellt zu) | `closed`, `no_delivery` | Vectura Liefertag, Partnerportal Wunschtermin |
| `orders` | Annahmetag (Datenschluss zählt, Aufträge werden angenommen) | `closed`, `no_orders` | Mensura Datenschluss/Countdown, Kopf des Arbeitsplatzes (§11.12) |

Ein Tag ist **kein** Tag der Art Y, wenn
1. sein Wochentag für Y als Wochenende eingestellt ist (Vorgabe für alle Arten Samstag und Sonntag; je Art änderbar, z. B. Zustellung auch samstags),
2. er ein **gesetzlicher Feiertag** ist (bundesweit plus die landesweiten des eingestellten Bundeslands; gilt für alle Arten), oder
3. ein **eigener Eintrag** ihn sperrt: Art `closed` (arbeitsfrei: Betriebsurlaub, Brückentag; sperrt alle Arten) oder die passende
   `no_*`-Art (produktionsfrei, versandfrei, lieferfrei, annahmefrei). Ein Eintrag gilt an einem Tag oder in einem Zeitraum (`from`–`to`),
   einmalig oder **jedes Jahr** (`yearly`, nur Tag und Monat zählen, z. B. Heiligabend).

**Versanddienstleister:** Einträge `no_shipping`/`no_delivery` dürfen einen `carrier` tragen (Schlüssel wie Admin-Design 3, klein: `gls`, `dpd`,
`dhl`, `ups`, `post`, andere frei, höchstens 32 Zeichen). Fragt ein Leser mit `carrier`, gelten die allgemeinen Einträge **und** die dieses
Dienstleisters; ohne `carrier` nur die allgemeinen. Gesetzliche Feiertage und `closed` gelten immer.

Gesetzliche Feiertage: Neujahr, Karfreitag, Ostermontag, 1. Mai, Christi Himmelfahrt, Pfingstmontag, 3. Oktober, 1. und 2. Weihnachtstag;
landesweit je Bundesland Heilige Drei Könige, Frauentag, Fronleichnam, Mariä Himmelfahrt, Weltkindertag, Reformationstag, Allerheiligen,
Buß- und Bettag (wie bisher `HolidayRules`, Ordo 1.12). Örtliche Feiertage (z. B. Augsburger Friedensfest) pflegt man als eigenen Eintrag.
Halbe Tage und Uhrzeiten (Datenschluss `orderCutoff`, Versandschluss) bleiben bei ihren Plugins (Mensura, Vectura); der Kalender kennt nur ganze Tage.

#### 5.19.2 Lesedienst `ordo.work_calendar` (PHP, für alle Plugins)
Öffentlicher Dienst im Container, lose gekoppelt: `$container->has('ordo.work_calendar')` prüfen und nur die Methoden unten aufrufen (keine
Ordo-Klassen importieren). Tage sind **Kalendertage** `JJJJ-MM-TT`; Eingaben als `JJJJ-MM-TT` oder `\DateTimeInterface` (wird nach
Europe/Berlin umgerechnet). Ungültige Eingaben (Datum, unbekannte Art) → `\InvalidArgumentException`.

| Methode | Antwort | Beispiel |
|---|---|---|
| `version(): string` | `'1.0'` (erhöht sich nur ergänzend) | – |
| `isDay(string\|\DateTimeInterface $date, string $type = 'work', ?string $carrier = null): bool` | Ist der Tag ein Tag dieser Art? | `isDay('2026-12-24', 'delivery', 'dhl')` |
| `nextDay($from, string $type = 'work', ?string $carrier = null, bool $includeFrom = true): string` | nächster Tag der Art **ab** `$from` (mit `$includeFrom = false` **nach** `$from`) | Datenschluss morgen/Mo: `nextDay($heute, 'orders', null, false)` |
| `addDays($from, int $days, string $type = 'work', ?string $carrier = null): string` | der `$days`-te Tag der Art nach `$from` (`$from` zählt nicht; `0` = `nextDay($from)`) | Lieferzeit: Produktionsende = `addDays($start, 3, 'production')` |
| `countDays($from, $to, string $type = 'work', ?string $carrier = null): int` | Anzahl der Tage der Art zwischen `$from` (ausschließlich) und `$to` (einschließlich); liegt `$to` vor `$from`, negativ | Mahnfrist: `countDays($faellig, $heute, 'work')` |
| `days($from, $to, ?string $carrier = null): list<array>` | Liste je Tag wie 5.19.3 (höchstens 400 Tage) | Kalender-Overlay, Jahresansicht |

`nextDay`/`addDays` suchen höchstens 400 Tage weit, sonst `\RangeException` (z. B. alle Wochentage gesperrt). Der Dienst liest die Einträge
einmal je Anfrage (Zwischenspeicher, nach einer Änderung neu).

**Rückfall ohne Ordo** (Entscheidung des Benutzers 15.12.): Fehlt der Dienst, gilt bei jedem Leser **Samstag und Sonntag frei plus gesetzliche
Feiertage** (bundesweit, bzw. das Bundesland der bisherigen eigenen Einstellung). Bisherige eigene Pflegen (Feiertagslisten, Betriebsruhe) werden
beim Umstellen einmalig in Ordo übernommen (Einrichtung → Kalender) und danach nicht mehr gepflegt. Übergabe je Plugin:
`fragenkatalog/UEBERGABE-KALENDER.md`.

#### 5.19.3 Ein Tag (Antwort von `days` und der Admin-Routen)
```json
{ "date": "2026-12-24", "weekday": 4, "week": 52,
  "off": { "work": false, "production": true, "shipping": true, "delivery": false, "orders": true },
  "weekend": false,
  "holiday": null,
  "entries": [ { "id": "…", "name": "Heiligabend", "kinds": ["no_production", "no_shipping", "no_orders"], "carrier": null } ],
  "label": "Heiligabend" }
```
- `weekday` ISO (1 = Montag), `week` ISO-Kalenderwoche. `off[type] = true` heißt: kein Tag dieser Art (für `delivery`/`shipping` mit dem gefragten
  `carrier`). `weekend` = Wochenende für `work`.
- `holiday`: `{ "key": "christmas", "name": "1. Weihnachtstag", "names": { "de-DE": "…", "en-GB": "…" } }` oder `null`; `name` in der Sprache
  der Anfrage (`sw-language-id`, sonst Deutsch).
- `entries`: eigene Einträge an diesem Tag; Einträge eines anderen `carrier` stehen mit drin (Anzeige), zählen aber nicht in `off`.
- `label`: kurzer Text für die Anzeige (Feiertag, sonst Namen der Einträge mit „·“ getrennt), `null` an normalen Tagen und am Wochenende.

#### 5.19.4 Admin-Routen (Präfix `/api/_action/ld-ordo`)
| Methode, Pfad | Recht | Anfrage | Antwort | genutzt von |
|---|---|---|---|---|
| `GET /calendar/days?from=&to=&carrier=` | jeder angemeldete Admin-Benutzer (wie `stations/mine`) | `from`, `to` `JJJJ-MM-TT`, höchstens 400 Tage; `carrier` optional | `{ "region": "BY", "regionName": "Bayern", "today": "2026-12-15", "days": [Tag 5.19.3] }` | Kalender-Overlay im Kopf des Arbeitsplatzes (§11.12, Admin-Design), Widgets |
| `GET /calendar/setup?year=` | `ld_ordo.setup` | `year` (Vorgabe: dieses Jahr) | `{ region, regions: [{id, name}], weekend: {type: [ISO-Tage]}, types, kinds, carriers, entries: [Eintrag], days: [Tag des Jahres] }` | Einrichtung, Reiter „Kalender“ |
| `POST /calendar/settings` | `ld_ordo.setup` | `{ region, weekend }` (`region` `DE` = nur bundesweit, sonst Kürzel des Bundeslands; `weekend` je Art eine Liste ISO-Tage 1–7, höchstens 6) | `{ region, weekend }` | Einrichtung |
| `POST /calendar/entry` | `ld_ordo.setup` | `{ id?, name, from, to?, yearly, kinds: [..], carrier?, note? }` | `{ id }` | Einrichtung |
| `DELETE /calendar/entry/{id}` | `ld_ordo.setup` | – | 204 | Einrichtung |

Eintrag (`ld_ordo_calendar_entry`, nur über diese Routen schreiben): `id`, `name` (Pflicht, höchstens 120), `from`, `to` (`JJJJ-MM-TT`, `to` ≥ `from`,
höchstens 366 Tage; leer = ein Tag), `yearly` (jedes Jahr; dann zählen nur Tag und Monat, ein Zeitraum darf über den Jahreswechsel gehen),
`kinds` (mindestens eine von `closed`, `no_production`, `no_shipping`, `no_delivery`, `no_orders`; `closed` steht allein), `carrier` (nur mit
`no_shipping`/`no_delivery`), `note`, `updatedBy` (Name des Benutzers), `createdAt`, `updatedAt`. Fehler wie 1. (400 `LD_ORDO__INVALID` mit Text).

#### 5.19.5 Einstellungen und Übernahme
- Bundesland und Wochenende liegen in der Systemkonfiguration (`LdOrdo.calendar.region`, `LdOrdo.calendar.weekend`) und werden nur in der
  Einrichtung gepflegt (Reiter „Kalender“, `/ordo-einrichtung/kalender`, Recht `ld_ordo.setup`).
- Die bisherigen Ordo-Einstellungen `complaintHolidayRegion` und `complaintExtraHolidays` (1.12, 5.7.3) entfallen: Migration 1795003800 übernimmt
  das Bundesland und die freien Tage einmalig als Einträge `closed` („Übernommen aus den Reklamationsfristen“). Reklamationsfristen, Fälligkeit
  der Kundenanfragen (5.17.6), das Reklamationsfenster im Kundenkonto und der Vorschlag „Ersatz-Termin“ rechnen ab 1.29 mit Arbeitstagen (`work`)
  aus dem Kalender. Kein anderes Plugin las die beiden Einstellungen.

#### 5.19.6 Was die Partner tun (Abstimmung über Umgebung LD-DEV)
Nur lesen, Umstellung in den eigenen Sitzungen, Liste mit Datei und Zeile in `fragenkatalog/UEBERGABE-KALENDER.md`:
Mensura (Lieferzeit `production`/`shipping`, Datenschluss `orders`, `calendarSource` „ordo“), Pecunia (Fristen und Mahnungen `work`), Proba
(Erinnerungen `work`), Vectura (Versand `shipping`, Zustellung `delivery` je Dienstleister, Produktionsprofil `production`), Partnerportal
(Annahmeschluss `orders`, Wunschtermin `delivery`), Admin-Design (Kalender-Overlay im Kopf mit `GET /calendar/days`).

### 5.20 Startseite aus Widgets (ab 1.32, Entwurf 2026-12-15, KONZEPT-STATIONEN §11.11, Entscheidungen W1 b, W2 a, Wetter 15.12.)
Wortlaut: „Die Kacheln auf der Startseite eines jeden Arbeitsplatzes könnten wie eine Art Widget aus einer Bibliothek auswählbar sein, sodass
sich jeder User seine Startseite selbst bauen kann.“ W1 b: jeder darf frei umbauen, nur „Jetzt zu tun“ bleibt fest. **Nur ergänzt:** `GET /home`
(5.16.4) und das Ereignis `ordo.home_tiles.collect` bleiben unverändert; Plugins, die nur `addTile` kennen, erscheinen ohne Änderung als Widgets.

#### 5.20.1 Routen (Präfix `/api/_action/ld-ordo`)
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /widgets` | angemeldet (wie `/home`) | `?workspaceId=` (leer = Gesamt-Startseite) | `{workspaceId, workspaceName (ab 1.43.3, null auf der Gesamt-Startseite), mode (ab 1.43.3, edit\|view), custom (eigenes Layout gespeichert), template (Vorlage gespeichert), mayTemplate, generatedAt, items[Widget]}` |
| `GET /widgets/catalog` | angemeldet | `?workspaceId=` | `{workspaceId, areas[{key, label}], stations[{id, name, workspaceId}], widgets[Definition + standard (bool), standardAreas]}` |
| `POST /widgets/layout` | angemeldet | `{workspaceId?, widgets: [{key, size, settings}], arrangement?}` | `{widgets, arrangement}` (gespeichert, normalisiert; ab 1.53.8 `arrangement` `grouped`\|`free`, ohne Angabe bleibt die gespeicherte) |
| `DELETE /widgets/layout` | angemeldet | `?workspaceId=` | 204 („Zurücksetzen“: danach gilt die Vorlage) |
| `POST /widgets/template` | `ld_ordo.chef` oder `ld_ordo.setup` (Admin immer) | `{workspaceId?, widgets, arrangement?}` | `{widgets, arrangement}`; leer = Vorlage der Gesamt-Startseite |
| `DELETE /widgets/template` | wie oben | `?workspaceId=` | 204 (zurück zur Vorgabe aus den ★) |
- Fehler wie 1.; unbekannter oder nicht zugeordneter Arbeitsplatz → 404; ohne Admin-Quelle bzw. ohne Recht → 403.
- **Widget** in `items`: `{id, key, plugin, area, label, description, kind, size, sizes, required, settings, settingsSchema, position, to, data,
  stationId?, workspaceId?, icon?}`. `id` = `key` (bei `kind: station` `key#stationId`). `data` = Kachel wie 5.16.4 (Zahl, Format, Zustand,
  Hinweis, Vergleich, Zeilen ≤ 5, Balken ≤ 31) oder Inhalt der besonderen Arten (5.20.3); `null` = nichts zu zeigen (ruhiger leerer Zustand).
- **Klick:** `to` (Admin-Route `{name, params?, query?}`) führt in die passende, vorgefilterte Liste bzw. Station: bei Ordo-Widgets mit Stationstyp die
  erste Station dieses Typs beim Benutzer (`ld.ordo.station.queue`, `query.ws` = ihr Arbeitsplatz; die des Arbeitsplatzes der Seite zuerst),
  sonst die Route aus der Kachel bzw. Definition. Zeilen (`data.rows[].to`) haben eigene Ziele. Ohne `to` ist das Widget nicht klickbar.

#### 5.20.2 Definition und Bibliothek
`{key (<plugin>.<key>), plugin, area, label, description, size (S|M|L), sizes[], kind, standard (Bereiche mit ★), required, settings[{name,
type, options?[{value, label}], default}], privilege, to, order}` (Schema wie `ldd-widget-settings`, Admin-Design 4.6). Beim Melden reicht je
Einstellung der Typ als Text (`'period'`) oder `{type, options?, default?}`.
- **Größe:** S = eine Zahl, M = kurze Liste, L = Diagramm (Raster von Admin-Design). Fehlt die Definition (Plugin kennt nur `addTile`), leitet Ordo
  sie aus der Kachel ab: mit `series` L, mit `rows` M, sonst S; Bereich aus dem Plugin (Proba Datenprüfung, Opus Produktion, Vectura Logistik,
  Pecunia Buchhaltung, sonst Allgemein); Kurztext = `hint`.
- **Bereiche** (`area`): `general` „Für alle und Allgemeines“, `service`, `artwork`, `production`, `logistics`, `accounting`, `chef`.
- **Einstellungen** (Typ → gespeicherter Name): `period` → `period` (`today|tomorrow|week|month`, je Widget erlaubte `options`), `station` → `stationId`
  (eine eigene Station), `mine` → `mine` (nur mir zugewiesene), `text` → `text` (Notizzettel, höchstens 2000 Zeichen). Unbekanntes fällt weg,
  Fehlendes bekommt die Vorgabe. Namen der Zeiträume als Snippet-Schlüssel `ld-ordo.widgets.period.<wert>`.
- **Sichtbar ist nur, was die Rechte erlauben:** Bereich `general` immer, die übrigen nur, wenn der Benutzer an einem seiner Arbeitsplätze eine Station
  dieser Rollengruppe hat (5.16.4); Chef und Admin alle. Dazu `privilege` des Widgets bzw. der Kachel. Wetter nur, wenn in der Einrichtung an.
- Jedes Widget höchstens einmal je Startseite (Ausnahme `ordo.station`: einmal je Station), höchstens 40.

#### 5.20.3 Ordos Widgets (★ = Standard in der Vorlage des Bereichs)
| Bereich | Widgets (`ordo.<key>`) |
|---|---|
| Allgemein | ★ `now` „Jetzt zu tun“ (Pflicht, immer oben, M/L) · ★ `follow_ups_today` „Meine Wiedervorlagen“ (Zeitraum, nur meine) · `problems_open` „Problem gemeldet/angehalten“ (nur meine) · `deadlines_today` „Termine heute/morgen“ · `overdue` „Überfällig“ (★ Chef) · `search` „Schnellsuche“ · `station` „Station“ (Zähler einer eigenen Station) · `clock` „Datum und Uhrzeit“ · `countdown` „Countdown bis Feierabend“ · `holidays` „Feiertage und Betriebsurlaub“ · `note` „Notizzettel“ · `weather` „Wetter am Standort“ |
| Kundenservice | ★ `orders_today` „Neue Bestellungen“ (Zeitraum) · ★ `inquiries_open` · ★ `complaints_open` (auch ★ Chef, Recht `ld_ordo_complaint:read`) · `offers_follow_up` · `returns_open` · `who_ordered` · `carts_today` · `revenue_today` (Zeitraum) |
| Datenprüfung | `artwork_requests` |
| Produktion | `production_due_today` · `on_hold` |
| Logistik | ★ `ready_to_ship` „Versandbereit“ · `incomplete_orders` · `bundle_hints` |
| Buchhaltung | ★ `handover_open` „Übergabekorb“ · ★ `proofs_unconfirmed` „Nachweise bestätigen“ |
| Chef | ★ `revenue_month` „Umsatz“ (Zeitraum, Vorgabe Monat) · `order_intake` „Auftragseingang“ (L, Bestellungen je Tag, 14 Tage) · `off_path` |

Besondere Arten (`kind`) und ihr `data`:
- `tile` – Kachel (5.16.4). `now`: `value` = Summe, `rows[{label, value, warn, stationId, to}]` (Ordo-Stationen zum Bearbeiten der Seite mit Arbeit,
  „Mir zugewiesen“), `foreignStations[{id, typeKey, plugin, name, workspaceId}]` – Stationen anderer Plugins zählt die Administration über deren Typ.
- `station` – Kachel der Station (Ordo zählt Ordo-Stationen; sonst `data: null`, die Administration zählt über den Typ), dazu `stationId`, `icon`.
- `clock`, `search`, `note` – `data: null`; Uhr/KW rechnet der Browser, Notiz steht in `settings.text` (persönlich, nie in Vorlagen).
- `countdown` – `{end, weekend (ISO, null ohne Arbeitstag in 31 Tagen), workday, endTime, label, weekendLabel}`; Feierabend aus der Einstellung
  `workdayEnd` (HH:MM, Vorgabe 17:00), Arbeitstage aus dem Kalender (5.19, Art `work`).
- `holidays` – Kachel mit `rows[{label, from, to, value (dd.mm. bzw. Zeitraum), holiday, closed}]` (höchstens 5, nächste 120 Tage, gleiche Namen am
  Stück zusammengefasst), `region`.
- `weather` – `{status: ok|setup|error|off, place, weather: {temperature, wind, code, label, icon, days[{date, max, min, code, label, rain}]}}`.

#### 5.20.4 Speichern, Vorlage, Zurücksetzen
- **Eigenes Layout** je Benutzer und Startseite in Shopwares `user_config`, Schlüssel `ld.ordo.widgets.<workspaceId>` bzw. `ld.ordo.widgets.overall`,
  Wert `{version: 1, widgets: [{key, size, settings}]}`.
- **Vorlage** je Arbeitsplatz im neuen Feld `ld_ordo_workspace.homeWidgets` (Migration 1795003900, nur über `POST /widgets/template`), für die
  Gesamt-Startseite in der Systemkonfiguration `LdOrdo.widgets.overallTemplate`. Die Vorlage enthält keine Notizen und keine Stationen.
- Reihenfolge beim Laden: eigenes Layout → Vorlage → Vorgabe („Jetzt zu tun“ und die ★-Widgets der Bereiche der Seite, Allgemein immer).
  „Bereiche der Seite“: die Rollengruppen ihrer Stationen; auf der Gesamt-Startseite wie 5.16.4 nur die Arbeitsplätze zum **Bearbeiten**
  (ohne solche alle), beim Chef nur `chef`. „Jetzt zu tun“ zählt nur Stationen aus Arbeitsplätzen zum Bearbeiten.
  Neue Benutzer haben kein eigenes Layout und starten daher mit der Vorlage; „Zurücksetzen“ (`DELETE /widgets/layout`) holt sie zurück.
- Immer: „Jetzt zu tun“ steht vorn und lässt sich nicht entfernen; Widgets, deren Plugin fehlt oder deren Recht entzogen wurde, fallen weg.
- Das alte Feld `homeTiles` (5.12) und `user_config` `ld.ordo.home*` von `ldd-workspace-home` bleiben lesbar; die Widget-Startseite nutzt sie nicht.

#### 5.20.5 Wetter (Benutzer 15.12.: „ja, mit externem Wetterdienst“)
Abruf bei **Open-Meteo** (`api.open-meteo.com/v1/forecast`, kostenlos, ohne Schlüssel) nur über den Server; übertragen werden nur die Koordinaten des
Betriebsorts (auf zwei Stellen gerundet, ≈ 1 km), keine Kunden- oder Benutzerdaten. Zwischenspeicher 30 Minuten (Fehler 10 Minuten), Zeitlimit 4 s.
Einstellungen (Plugin-Konfiguration „Startseite (Widgets)“): `weatherActive` (Vorgabe an; aus = Widget verschwindet aus Bibliothek und Startseiten),
`weatherPlace`, `weatherLatitude`, `weatherLongitude`. Ohne Koordinaten `status: setup`, bei Fehler `status: error` – die Oberfläche zeigt dann einen
ruhigen leeren Zustand, keinen Fehler.

#### 5.20.6 Ereignis `ordo.home_tiles.collect` (ergänzt, Bestehendes bleibt)
Neu am Ereignis (Getter wie bisher, auf den Namen hören): `getMode()` (`tiles` = `GET /home`, `widgets` = Daten der Startseite, `catalog` =
Bibliothek), `isCatalog()`, `wants(string $plugin, string $key)` (nur diese Widgets rechnen; im Katalog nie, bei `tiles` immer),
`getWidgetSettings(string $plugin, string $key)`, `getRequestedWidgets()`, `addWidget(array $definition)` (5.20.2; in jedem Modus melden).
Im Modus `widgets`/`catalog` enthält `getRoleGroups()` alle Rollengruppen des Benutzers (Chef/Admin alle) und `getStations()` die Stationen aller
seiner Arbeitsplätze. Kacheln mit `stationId` (Stationskacheln) zählen in den Widgets nicht. Laufzeit wie bisher: je Widget höchstens eine Abfrage.

#### 5.20.7 Oberfläche (Admin-Design 4.6)
Ordo-Seite `lo-widget-home` auf der Route `ld.ordo.home` (`workspaceHomeRoutes({ component })`) im `ldd-workspace-frame` mit den Bausteinen
`ldd-widget-grid` (Raster, Ziehen, S/M/L), `ldd-widget` (Rahmen) und `ldd-widget-catalog` (Bibliothek mit Suche und Bereichen). Knöpfe
„Startseite bearbeiten“, „Widget hinzufügen“, „Zurücksetzen“ und (Chef/Einrichtung) „Als Vorlage speichern“. Ohne die Bausteine (älteres
Admin-Design) bleibt die bisherige Startseite `ldd-workspace-home`.

### 5.21 Lesedienst `ordo.station_access` (ab 1.35, Entwurf 2026-12-15, Anfrage Opus für S-OP-2 a)
Öffentlicher Dienst im Container, lose gekoppelt wie `ordo.work_calendar`: `$container->has('ordo.station_access')` prüfen und nur die Methoden
unten aufrufen (keine Ordo-Klassen importieren, Ordo-Tabellen nicht direkt lesen). Zweck: Andere Plugins erfahren, welche Stationen ein
Benutzer über die Ordo-Arbeitsplätze sieht (z. B. Opus: Mitarbeiter ↔ Maschine aus `config.opusStationIds` der Stationen `opus.station`).

| Methode | Antwort |
|---|---|
| `version(): string` | `'1.0'` (erhöht sich nur ergänzend) |
| `isConfigured(): bool` | Gibt es mindestens einen aktiven Arbeitsplatz mit einer sichtbaren Station? Ohne das gilt beim Leser sein eigener Rückfall. |
| `stationsOfUser(string $userId): list<array{id: string, plugin: ?string, typeKey: string, kind: string, name: string, config: array, workspaceId: string, workspaceIds: list<string>, edit: bool}>` | Stationen aller Arbeitsplätze, die die Rollen des Benutzers sehen, je Station einmal |
| `stationsWithWorkspace(string $plugin): list<array{id: string, typeKey: string, config: array}>` (ab 1.52, `version()` `'1.1'`) | aktive, nicht ausgeblendete Stationen des Plugins in mindestens einem aktiven Arbeitsplatz (5.34.9) |

- Grundlage ist dieselbe Rechnung wie `GET stations/mine` (5.12.4): aktive Arbeitsplätze, aktive und nicht ausgeblendete Stationen mit
  verfügbarem Typ; Rollen des Benutzers, abgelaufene Vertretung zählt nicht. **Shop-Admin und Chef (`ld_ordo.chef`)** bekommen alle Stationen
  mit `edit: true`, wie in `stations/mine`.
- `edit`: `true`, wenn mindestens ein Arbeitsplatz der Station für den Benutzer auf „Bearbeiten“ steht. `workspaceId` ist dann der erste
  solche Arbeitsplatz, sonst der erste zum Ansehen; `workspaceIds` nennt alle.
- `edit` beschreibt nur die Stufe am Arbeitsplatz. **Schreiben prüft jedes Plugin weiter an seinem Fachrecht** (Opus: `ld_opus.worker`;
  der Chef hat es ab 1.33 nicht automatisch, 5.14.2).
- `config` wie in `stations/mine`, ohne Kostensatz (`costRate`), wenn der Benutzer kein EK-Recht hat (5.16.6).
- Unbekannter, gelöschter oder ungültiger Benutzer → `[]`. Der Dienst wirft nicht.

### 5.22 Antwort eines Lieferanten von Hand erfassen (ab 1.38, Testtag 16.12. B18)

Wird ein Lieferant im Portal bestellt oder schickt er keine Datei, erfasst ein Mitarbeiter die Antwort in der Akte. Dazu gibt es je Lieferantenbestellung den Knopf „Antwort erfassen“. Ordo übersetzt die Eingabe für den LieferLotse-Dienst `Lohndruckerei\LieferLotse\Service\Inbox\Manual\ManualSupplierReply::record` (öffentlich, lose mit `on-invalid="null"`, ab LieferLotse main dd5c463). LieferLotse wertet die Meldung wie eine automatische Antwort aus. Ordo bekommt sie danach über `SupplierMessageReceivedEvent` wie jede Antwort (3., 5.2): Protokoll, Stand, Vectura-Übergabe und Versandmail laufen gleich.

| Route | Recht | Eingabe | Antwort |
|---|---|---|---|
| `GET /supplier-reply/available` | `ld_ordo_order:read` | – | `{available, allowed}`: `available` = LieferLotse-Dienst vorhanden; `allowed` = Benutzer darf erfassen |
| `POST /supplier-order/{supplierOrderId}/reply` | `ld_ordo_order:read` und eines von `ld_ordo.editor`, `ld_ordo.service`, `ld_ordo.shipping`, `ld_ordo.chef` (sonst 403 `LD_ORDO__FORBIDDEN`) | `{kind confirmation\|delivery_date\|shipment\|problem, reference?, deliveryDate? (JJJJ-MM-TT, Pflicht bei delivery_date), note?, carrier?, trackingCodes? (Liste oder Text), errorText? (Pflicht bei problem), positions?[{lineItemId, quantity, trackingCodes?}]}`; leere `positions` = ganze Lieferantenbestellung; nur Positionen dieser Lieferantenbestellung | `{status processed\|unmatched\|error\|duplicate, target, error, kind}`. Bei `unmatched` oder `error` zeigt die Akte `error`. Ungültige Eingabe, interner Lieferant oder LieferLotse fehlt: 400 `LD_ORDO__INVALID` mit deutschem Text |

- Ordo bildet `supplierOrderNumber` aus `ld_ordo_supplier_order.number`, `orderNumber`, `positionReference` („Best.-Nr. - Pos.“) und `productNumber` selbst. LieferLotse läuft im Systemkontext.
- Ab 1.42 (G-10): Bei `kind: shipment` ist `carrier` Pflicht (400 `LD_ORDO__INVALID` „Bitte den Paketdienst angeben …“), sonst bekommt der Kunde keinen Verfolgungslink. Die Akte belegt `reference` mit `supplierReference` der Lieferantenbestellung vor (G-17) und warnt beim Testlieferanten (`payload.supplierNumber` `SANDBOX`) vor Sendungsnummern ohne `TEST-`.
- Ab 1.43.2 (V-6): Beim Testlieferanten (`supplierNumber` `SANDBOX`) müssen alle Sendungsnummern (oben und je Position) mit `TEST-` beginnen, sonst 400 `LD_ORDO__INVALID` „Testlieferant (Sandbox): Sendungsnummern müssen mit „TEST-“ beginnen …“ mit den abgelehnten Nummern. Der Dialog sperrt „Speichern“ schon vorher.
- Protokoll `supplier_reply_manual` („Versandmeldung von Hand erfasst (2610000-COMDATEK)“), mit Benutzer, Art, Ergebnis und Eingabe.

### 5.23 Keine Sackgassen und Mail-Übersicht (ab 1.40, Entwurf 2026-12-20, Testtag 20.12. B1/B2, Plan Bedienung/Ablauf Stufe 1)

Grundsatz (B1, Benutzer 20.12.): Jede Entscheidung und jeder Abschluss eines Schritts erzeugt eine sichtbare Aufgabe beim Nächsten
(Aufgabe 5.1 oder Position in einer Station); nichts endet nur im Protokoll. Anlass war R-1 (fertiger Opus-Ersatz nur protokolliert, 1.38.2).

#### 5.23.1 Geschlossene Lücken
| Ereignis | bis 1.39 | ab 1.40 |
|---|---|---|
| Reklamation entschieden „Neuproduktion“, Ersatz nicht angestoßen (Einstellung bzw. `startReplacement: false`) | Status `decided`, keine Aufgabe | `complaint_execute` „Neuproduktion anstoßen“ |
| `opus.step.problem_reported` an einem Ersatz-Job (`complaintId`) | nur Protokoll | `complaint_execute` „Problem am Ersatz-Job …“; `opus.step.unblocked` erledigt sie |
| `ld_vectura.shipment.cancelled` / `.exception` einer Ersatzsendung | nur Protokoll bzw. nichts | `complaint_execute` (neu versenden bzw. mit dem Kunden klären) |
| Retoure entschieden „Ersatz“ | Retoure abgeschlossen, sonst nichts | zusätzlich `return_replacement` |
| Ware zur Retoure kommt nach Abschluss an (`vectura.return.received`, `return_received_late`) | nur Verlauf der Retoure | `return_review` „nach Abschluss eingegangen – prüfen“ |
| Position storniert, die beim Lieferanten bestellt ist | Aufgaben der Position erledigt, Lieferant produziert weiter | `supplier_cancel` „Beim Lieferanten stornieren“ |
| `ld_vectura.shipment.exception` (nicht zustellbar, Rücklauf) | nichts | `shipment_problem`; `delivered` erledigt sie |

Ohne Lücke (geprüft 20.12.): Lieferantenantworten (Bestätigung, Versand, `supplier_question`), Proba (Erinnerungen, Anfrage an die Datenprüfung),
Zahlungstor und Erinnerungen, Mahnhinweis, übrige Reklamations- und Retourenschritte, Schadensmeldung und Erstattungsfreigabe (die offene Aufgabe läuft
weiter), Partnerportal Kommission/Referenz (reine Information), fertiger Ersatz-Job (steht seit 1.38.2 in Vecturas „Zu versenden“, also
sichtbar an der Station), von Hand erfasste Lieferantenmeldung „Problem“ (kommt über LieferLotse als `supplier_question` an), Pecunia-/Opus-Meldungen
ohne passende Reklamation bzw. Retoure (gehören zum jeweils anderen Vorgang, z. B. Retoure statt Reklamation; ein Hinweis wäre ein Fehlalarm). Was trotzdem liegen bleibt, zeigt 5.23.2.

#### 5.23.2 „Hängt seit mehr als 2 Tagen“
`GET /statistics/stale` (Recht `ld_ordo.chef`, Tabelle 5.16.5), Reiter „Hängt“ in `ld.ordo.statistics` (`?tab=stale`) und Widget `ordo.stale`
(Bereich `chef`, Größe M, Standard der Chef-Startseite, Zeilen = die fünf ältesten, Klick in die Akte bzw. Reklamation):
- erfasst offene Positionen (Status nicht `shipped`/`delivered`/`cancelled`), offene Reklamationen (nicht `resolved`) und offene Retouren
  (nicht `resolved`/`rejected`/`cancelled`);
- **Bewegung** = jüngster Eintrag im Auftragsprotokoll der Position oder der Akte ohne Position (`ld_ordo_event`, auch Aufgaben und Mails), sonst die
  Anlage; bei Reklamationen und Retouren `updated_at`/`state_changed_at`;
- **Alter** = Arbeitstage (Art `work`, Kalender 5.19) nach dem Tag der letzten Bewegung bis heute (Zeitzone des Benutzers); „hängt“ ab mehr als 2.
  Beispiel: letzte Bewegung Freitag, heute Mittwoch = 3;
- Ziel je Eintrag: Position → `sw.order.detail` mit `query.ordoPosition`, Reklamation → `ld.ordo.complaint`, Retoure → `sw.order.detail`.

#### 5.23.3 Mail-Übersicht in der Akte (B2)
Ordo hört auf Shopwares `MailSentEvent` (nach dem tatsächlichen Versand) und schreibt für jede Mail mit Bestellbezug (`templateData.order`,
`templateData.orderId` oder `data.orderId`) zu einer Bestellung mit Akte einen Protokolleintrag **`mail_sent`**:
`message` „Mail an den Kunden: <Betreff>“ bzw. „Mail an <Adressen>: <Betreff>“, `payload` {`subject`, `recipients[]` (nur Adressen),
`toCustomer` (Empfänger = `order_customer.email`), `eventName`, `templateType` (technischer Name des Mail-Typs), `templateName` (Name des Mail-Typs,
deutsch)}; ohne Inhalt der Mail. Wer: der Benutzer des Kontexts, sonst Automatik. Shopwares `log_entry` taugt nicht (kein Bestellbezug, wird
aufgeräumt). Mails vor 1.40 stehen nicht im Protokoll.
Die Akte zeigt sie im eingeklappten Abschnitt „Mails an den Kunden“ (`lo-order-mails`, vor „Protokoll“, Admin-Design 7.31), in der Akte des
Arbeitsplatzes (`lo-order-file`) und in der Seitenleiste der Bestellansicht (`lo-order-panel`),
Mails an andere Empfänger (Lieferant, intern) nur auf Wunsch. Sichtbar mit `ld_ordo_event:read` und einem von `ld_ordo.service`, `ld_ordo.chef`
(das Panel erscheint auch in den Akten von Proba, Opus und Vectura; ab 1.39 nicht mehr mit `ld_ordo.editor`, das auch Logistik und Produktion
haben – Testtag 20.12.); keine neue Route.
Für Partner: Wer eigene Mails zu einer Bestellung verschickt, gibt `orderId` bzw. `order` in den Vorlagendaten mit, dann erscheint die Mail hier.

### 5.24 Liefertermin-Ampel und Kunde auf einen Blick (ab 1.41, Entwurf 2026-12-20, W3/W4)

#### 5.24.1 Grundsatz
Ordo rechnet beides auf dem Server und liefert es nur lesend; andere Plugins dürfen `GET /deadlines` nutzen (Recht
`ld_ordo_position:read`). Kein neues Feld in der Datenbank, keine Migration.

#### 5.24.2 Liefertermin-Ampel (W3)
`deadline` je Position (in `GET /station/{id}/positions` und `GET /deadlines?positionIds=`), `null` bzw. fehlend = keine Aussage
(Position versendet, geliefert oder storniert, oder ohne Liefertermin):
`{state, basis, dueDate, finishDate, bufferDays, transitDays}`
- `dueDate`: Liefertermin beim Kunden (`lineItem.payload.ldDeliveryDate` von Mensura, sonst `order.customFields.ld_delivery_date`).
- `finishDate` (fertig, geschätzt) nach `basis`:
  - `ready`: versandbereit → nächster Versandtag (Kalender `shipping`).
  - `supplier`: Lieferanten-Position mit `confirmedDeliveryDate` (sonst `deliveryDate`) der Lieferantenbestellung → dieser Tag.
  - `opus`: interne Position mit Opus 0.29 `remaining.throughSeconds` (Kalenderzeit) → jetzt + Restzeit, auf den nächsten
    Produktionstag gerundet, dazu je Schließtag im Zeitraum, der kein normales Wochenende ist (Feiertag, Betriebsferien), ein
    Produktionstag später (Absprache mit Opus 59c3b16).
  - `due`: ohne Schätzung → frühestens der nächste Produktionstag; die Ampel warnt dann nur, wenn der Termin zu nah ist.
- `transitDays`: Laufzeit zum Kunden, 1 Arbeitstag (bei `supplier` 0, der Lieferant liefert zum Kunden).
- `bufferDays` = Arbeitstage (Kalender `work`) von `finishDate` bis `dueDate` minus `transitDays`.
- `state`: `green` ab 2 Tagen Puffer, `yellow` („wird knapp“) bei 0–1, `red` („schafft es nicht“) darunter.
- Ohne Opus 0.29 oder ohne `remaining` rechnet Ordo mit `due`; nichts bricht.

#### 5.24.3 Kunde auf einen Blick (W4)
`GET /order/{ordoOrderId}/customer` (Recht `ld_ordo_order:read`):
`{customerId, customerNumber, name, company, email, orderCount, orders[], complaints {total, open}, dunning, dunningAvailable}`
- Kunde = `order_customer.customerId` der Bestellung; ohne Kundenkonto die Mailadresse (dann `customerId` null, `dunning` null).
- `orders[]`: die letzten 5 **anderen** Bestellungen des Kunden, neueste zuerst: `{orderId, ordoOrderId, orderNumber, orderDate,
  amountTotal, currency, state}` (`state` = technischer Bestellstatus); `orderCount` zählt alle einschließlich der aktuellen.
- `complaints`: Reklamationen des Kunden über alle Bestellungen, `open` = nicht `resolved`.
- `dunning`: nur mit `ld_pecunia.viewer`, `ld_ordo.service` oder `ld_ordo.chef` (Shop-Admin immer), sonst `null`. Felder aus
  Pecunias `pecunia.customer_dunning::forCustomers` (lose, ohne Pecunia-Klasse): `openCount`, `openAmount` (brutto), `overdueCount`,
  `oldestDueDate`, `level`, `levelName`, `kind`, `high`, `invoiceBlocked`, `collection`, `source`, `sourceDate`. `{}` = keine offenen
  Rechnungen. `dunningAvailable` = Pecunia-Dienst vorhanden.
- Die Akte zeigt das als eingeklappten Einschub (5.11.5) „Kunde auf einen Blick“ mit Link „Mehr“ auf Pecunias Kundenkonten.

### 5.25 Versandangaben des Kunden in der Akte (ab 1.42, Entwurf 2026-12-21, Gesamttest G-26)

Neutraler Versand (Partnerportal D3): Die Angaben stehen als Custom Fields an der Bestellung (Partnerportal-Vertrag 9.4). Ordo liest
sie nur über ihre Namen, ohne Abhängigkeit vom Partnerportal oder von Vectura, und zeigt sie in der Akte (Kundenservice, Versand).

`GET /order/{ordoOrderId}/dispatch-notes` → 
```json
{ "reference": "PO-4711", "commission": { "name": "Messe Frühjahr", "reference": "MF-26" },
  "positionCommissions": { "<lineItemId>": { "name": "Filiale Süd", "reference": null } },
  "sender": { "company": "Werbetechnik Muster GmbH", "name": "Max Muster", "street": "Musterweg 5", "zipcode": "90402", "city": "Nürnberg", "countryIso": "DE" },
  "neutral": true,
  "deliveryNote": { "fileName": "lieferschein.pdf", "uploadedAt": "2026-12-21T08:10:00+00:00", "missing": false },
  "empty": false }
```
- `reference` aus `order.customFields.ld_partnerportal_reference`; `commission` aus `ld_partnerportal_commission`; `positionCommissions` nur
  Positionen, deren `order_line_item.customFields.ld_partnerportal_commission` abweicht (hat Vorrang).
- `sender` aus `ld_shipping_sender`, ohne `source`; `null` ohne Schnappschuss oder beim Standardabsender (`source: "default"`).
  `neutral` = `sender` gesetzt oder altes `ld_neutral_shipping` = true.
- `deliveryNote` aus `ld_customer_delivery_note` (Media-ID, private); `missing: true`, wenn die Datei fehlt; `null` ohne Lieferschein.
  Dann zeigt die Akte deutlich „Lieferschein des Kunden beilegen“.
- `empty` = nichts davon gesetzt; die Akte zeigt dann keine Karte.

`GET /order/{ordoOrderId}/delivery-note` liefert die Datei (`Content-Disposition: inline`, `Cache-Control: private, no-store`). Es wird
nur die Media ausgeliefert, die an der Bestellung hängt, nie eine frei gewählte ID. 404 `LD_ORDO__DELIVERY_NOTE_NOT_FOUND` ohne Lieferschein.
Vectura hat für die Versandkarte eine eigene Route (`/api/_action/ld-vectura/order/{orderId}/delivery-note`); beide lesen dasselbe Feld.

### 5.26 Ersatz und Geld, Mahnstand der Rechnung (ab 1.43, Entwurf 2026-12-21, Gesamttest G-35/G-36)

#### 5.26.1 Keine doppelte Regulierung bei Retouren (G-35, mit Pecunia abgestimmt 21.12.)
Ordo prüft im Dialog „Entscheiden“ der Retoure. Pecunia ändert nichts.
- **Ersatz je Position:** Positionen derselben Bestellung aus Reklamationen mit `resolution = reproduction`, deren Ersatz nicht
  zurückgenommen ist (ohne angestoßenen Ersatz nur, solange die Reklamation `decided` bzw. `executing` ist), und aus anderen Retouren mit
  `resolution = replacement` (nicht `rejected`/`cancelled`).
- `GET /return/{id}` liefert `replacementConflicts[]`: je betroffener Position `{orderLineItemId, label, positionNumber, returned, replaced,
  sources[] (z. B. „Neuproduktion RK-10003“), suggested (Retourenmenge minus Ersetztes), overlap}`. Leer = kein Ersatz.
- `POST /return/{id}/decide` mit `refund_full` bzw. `refund_partial`: optional `refundQuantities` {orderLineItemId: Menge, 0 bis Retourenmenge;
  fehlende Positionen = ganze Menge}; alle 0 → 400 („Nichts erstatten“ wählen). Bleibt für eine Position mehr als `suggested` übrig und fehlt
  `confirmDoubleSettlement: true`, antwortet Ordo 400 `LD_ORDO__INVALID` mit Hinweis (Position, Stückzahl, Quelle). Mit Bestätigung wird
  entschieden; Verlauf und Protokoll `return_double_settlement`.
- Gekürzte Mengen stehen in `amount.quantities`; `settle()` bekommt nur diese Mengen, Positionen mit 0 entfallen.

#### 5.26.2 Mahnstand der Rechnung auf der Zahlungskarte (G-36)
`GET /order/{ordoOrderId}/payment` liefert zusätzlich:
- `invoiceDunning`: Antwort von Pecunias `pecunia.customer_dunning` `forOrders([orderId])` für diese Bestellung (ab Pecunia Zahlungsalltag 1.3,
  vorher mit `method_exists` geprüft), gekürzt auf `invoiceNumber, state, closed, level, levelName, kind, openAmount, feeTotal, dueDate, overdue,
  nextDueDate, lastNoticeAt, dunningBlocked, blockReason, collection, source, sourceDate`; `null` ohne Pecunia 1.3, ohne Rechnung, bei Fehler
  oder ohne Recht.
- `invoiceDunningAvailable` (bool): Pecunia 1.3 da und Recht vorhanden.
- Recht wie „Kunde auf einen Blick“ (5.24.3): `ld_pecunia.viewer`, `ld_ordo.service` oder `ld_ordo.chef` (Shop-Admin immer).
- Die Akte zeigt damit Mahnstufe, Gebühren und Mahnsperre („1. Mahnung am …, Gebühren 2,50 €, Mahnsperre: <Grund>“ bzw. „bezahlt nach
  1. Mahnung“) und **nicht** „Zahlung geklärt“, solange die Forderung offen und schon gemahnt ist.

### 5.27 Zählvertrag „zu tun“ und „Info“ (ab 1.44, Entwurf 2026-12-22, E-2/F6, V-K1, Admin-Design 7.45; Entscheidung des Benutzers 22.12.)
Eine Zahl, die man nicht glauben kann, wird nicht benutzt (Volltest 2 A-1 bis A-4, A-28). Deshalb gilt ab 1.44 **eine** Schnittstelle für
alle Stationen: **Jede Station liefert selbst zwei Zahlen, „zu tun“ und „Info“, aus derselben Abfrage wie ihre Liste.** Ordo zählt nicht
für andere Plugins, sondern **sammelt nur ein** und gibt die Antwort unverändert an Leiste, „Mein Tag“, Widgets und Chips weiter.

#### 5.27.1 Begriffe
- **`todo`** („zu tun“): Einträge der Station, bei denen **jetzt eine Handlung dieses Arbeitsplatzes** ansteht (der Status wartet auf ihn).
- **`info`**: übrige Einträge der Liste (Erledigtes wie „Heute versendet“, Archiv, Verlauf; Positionen bei einem Lieferanten, bei denen
  hier nichts zu tun ist; Übersichten). Grau, zählt nicht in Summen, kein Warnton.
- **`warn`**: Anzahl der `todo`-Einträge, die drängen (überfällig, angehalten, „Weg verlassen“); `0` = kein Warnton. Nur `todo` warnt.
- **Eine Quelle:** `todo + info` = Zeilen der ungefilterten Liste der Station. Jede Zeile ist entweder `todo` oder `info`. Eine Zahl ohne
  Zeile dahinter ist ein Fehler des liefernden Plugins (A-28). Die Liste und die Zahlen nutzen **dieselbe** Abfrage (gemeinsamer
  Query-Baustein im Plugin); Filter-Chips der Liste zählen ebenfalls daraus.
- **Je Arbeitsplatz einmal:** Ein Eintrag ist in einem Arbeitsplatz höchstens an **einer** Station `todo`. Übersichten über andere
  Stationen (Leitstand-Liste, „Weg verlassen“ für den Chef ausgenommen) liefern `info`. Das sichert die Station, nicht der Sammler.
- **Ohne Zahl:** Eine Station, die bewusst keine Zahl hat (Statistik, Kennzahlen), antwortet mit `setCount(id, null)` → `todo: null`, `source: server`; die Oberfläche zeigt dort keine Zahl und kein „wird geladen“.
- **Unbekannt:** `todo: null` heißt „noch nicht gezählt oder Fehler“. Die Oberfläche zeigt dann „wird geladen“ bzw. einen Strich, **nie**
  „0“ oder „Nichts zu tun“ (Admin-Design 7.47).
- **Ansehen:** Darf der Benutzer die Station nicht bearbeiten (Arbeitsplatz im Modus `view` oder ohne `editPrivilege`), zeigt die
  Oberfläche `todo + info` grau als Info. Die Station liefert trotzdem beide Zahlen; die Umrechnung macht der Rahmen (7.46), nicht das Plugin.

#### 5.27.2 Server-Ereignis `ordo.station_counts.collect` (für alle Plugins, nur auf den Namen hören)
Ordo löst es aus, wenn Zahlen gebraucht werden (Route 5.27.3, `GET /home`, `GET /widgets`). Getter:
`getStations()` (Arrays wie 5.12.4: `id`, `typeKey`, `plugin`, `config`, `name`), `getContext()` (Admin-Quelle, `isAllowed()`),
`getUserId()`, `getTimeZone()`. Antwort je Station mit
`setCount(string $stationId, ?int $todo, int $info = 0, int $warn = 0)`; ein Plugin antwortet **nur für eigene Stationen** (`plugin`, auch die
Typen „Liste“ `list:<route>/<eintrag>` seines Arbeitsplatzes), Antworten für fremde Stationen verwirft Ordo.
- **Laufzeit:** höchstens eine Abfrage je Stationstyp für alle Stationen zugleich, keine Schleife je Station (wie 5.16.4).
- **Rechte:** Das Plugin prüft nicht, ob der Benutzer bearbeiten darf (das macht der Rahmen); es antwortet nicht (`todo: null` bleibt), wenn
  der Benutzer die Liste gar nicht **lesen** darf.
- **Fehler:** Wirft ein Plugin, schreibt Ordo ins Log; seine Stationen bleiben `null`, die anderen Zahlen kommen.
- Beispiel (Proba):
  ```php
  public static function getSubscribedEvents(): array { return ['ordo.station_counts.collect' => 'counts']; }
  public function counts(object $event): void {
      $mine = array_filter($event->getStations(), fn (array $s) => $s['plugin'] === 'proba');
      if ($mine === [] || !$event->getContext()->isAllowed('ld_proba.viewer')) { return; }
      $rows = $this->queue->countByStation($mine);                    // dieselbe Abfrage wie die Liste, EIN Aufruf
      foreach ($mine as $s) { $event->setCount($s['id'], $rows[$s['id']]['todo'] ?? 0, $rows[$s['id']]['info'] ?? 0, $rows[$s['id']]['warn'] ?? 0); }
  }
  ```

#### 5.27.3 Route (Präfix `/api/_action/ld-ordo`)
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `POST /stations/counts` (erweitert) | angemeldeter Admin-Benutzer (bisher `ld_ordo_position:read`; Ordo-Stationen weiter nur mit diesem Recht) | `{stationIds[]}` jetzt **alle** Stationen, auch fremde | `{<stationId>: {todo, info, warn, count, source}}` |
- `count` (= `todo`, bei `todo: null` auch `null`) bleibt für ältere Aufrufer; neu sind `todo`, `info`, `source` (`server` = Antwort über
  das Ereignis, `none` = kein Plugin hat geantwortet). Stationen, die der Benutzer nicht sieht (5.12.4), fehlen in der Antwort.
- Admin-Design (ab 4.17) holt mit `registerStationNav({ …, countsEndpoint: '/_action/ld-ordo/stations/counts' })` die Zahlen **aller**
  Stationen in **einer** Anfrage (alle 60 s, beim Öffnen, nach `refresh()`) und nimmt `counts(stations)` eines Browser-Typs nur noch für
  Stationen mit `source: none` (Übergang, siehe 5.27.5).
- `GET /home`, `GET /widgets` („Jetzt zu tun“ `ordo.now`, Stationskacheln) und die Summen der Leiste lesen **dieselben** Zahlen: Summe
  eines Arbeitsplatzes = Summe seiner `todo`; „Mein Tag“ = Summe der Arbeitsplätze zum Bearbeiten.

#### 5.27.4 Was Ordo für seine eigenen Stationen liefert
| Typ | `todo` | `info` | `warn` |
|---|---|---|---|
| `ordo.supplier` (Lieferant) | Positionen `released` ohne aktive Lieferantenbestellung (bestellen fällig) | übrige offene Positionen beim Lieferanten (F15/A-3) | angehalten, Weg verlassen (nur `todo`) |
| `ordo.supplier` mit `internal` (**INTERN**) | – | alle (die Arbeit liegt bei Opus) | – |
| `ordo.order_supplier`, `ordo.goods_in`, `ordo.stock_check`, `ordo.payment_proof`, `ordo.handover`, `ordo.partial_delivery`, `ordo.off_path` | alle | – | wie bisher |
| `ordo.tasks` | offene, nicht zurückgestellte Aufgaben | – | überfällig |
| `ordo.offers_open` | Angebote mit fälliger Nachfass-Aufgabe | übrige offene Angebote | = `todo` |
| `ordo.returns` | Retouren `requested`, `received` (Handlung nötig) | übrige offene Retouren | – |
| `ordo.inquiries` | offene und laufende Anfragen | – | Rückruf gewünscht |
| `ordo.complaints` (F16, ab 1.43.5) | offene Reklamationen (`state` ≠ `resolved`) | – | neu eingegangen (`submitted`) |
| Liste `chef` (Leitstand) | – | alle offenen Positionen (Übersicht) | – |
| Listen der Bereiche (`service`, `artwork`, …) | alle Positionen im Bereich | – | wie bisher |
| `ordo.statistics` | – (keine Zahl, `todo: null`, `source: server`) | – | – |

#### 5.27.5 Was die Partner liefern (Abstimmung)
| Plugin | Lieferung |
|---|---|
| **Proba** | Hört auf `ordo.station_counts.collect` für `proba.*` und `list:ld.proba.workspace/*`; „Eingang“ ohne Zeile (A-28) zählt nicht mehr. |
| **Opus** (zugestimmt 22.12.) | `opus.station` (Summe der Maschinen aus `opusStationIds`): `todo` = an der Maschine dran (wartet und ist an der Reihe, in Arbeit, angehalten); `info` = kommt noch (ein früherer Schritt ist offen); `warn` = überfällig (dran oder in Arbeit) plus angehalten, ohne Doppelzählung. **Ausnahme zu 5.27.1:** Was noch kommt, zeigt Opus als eine Sammelzeile „n kommen noch“ statt als Einzelzeilen; heute Erledigtes steht getrennt und zählt in keiner Zahl. `opus.metrics` (Produktionskennzahlen) antwortet wie `ordo.statistics` ohne Zahl (`todo: null`, `source: server`). Opus meldet `opus.station` im Browser selbst (ab 0.18); Ordos Übergangstyp entfällt. |
| **Vectura** (zugestimmt 22.12., gebaut auf Vectura-main 1a12a87) | Versandstationen (`…/ship`, `…/pickup`, `…/returns` `todo`, „Heute versendet“ `…/done` `info`): `todo` = versandbereit/zu packen, Abholung offen; „Heute versendet“ und Verlauf `info` (A-2). |
| **Pecunia** (zugestimmt 22.12.) | Überfällig `todo` mit Warnung, Erstattungen `todo`; Offene Zahlungen, Rechnungen, Kundenkonten, Export, OP-Liste `info`. Nachweise zählt Ordo (`ordo.payment_proof`). |
| **LieferLotse** (zugestimmt 22.12.: keine eigenen Stationen, hört nicht auf das Ereignis) | Lieferantenstationen, falls eigene: `todo` = Bestellung bzw. Nummer einzutragen, sonst `info`. |
| **Admin-Design** (zugestimmt 22.12.; als **4.18.0**, `arbeitsplatz/zaehlung` d9607b9, Freigabe durch Umgebung offen; `countsEndpoint` erst nach Einspielen von 4.18 setzen; todo 0 + info > 0 zeigt die Info-Zahl grau, fehlende Zahl ohne sonstige Arbeit = keine Summe) | `countsEndpoint`, Anzeige `todo`/`info`/`null` nach 7.45 und 7.47, Umrechnung beim Ansehen (7.46). |
- **Übergang:** Bis ein Plugin auf das Ereignis hört, liefert Ordo für dessen Stationen `source: none`; der Rahmen nimmt dann das
  Browser-`counts` (`{count, warn, info: true|false}` wie bisher: `info: true` → alles Info). Nach dem Abschlusstest entfällt der Übergang
  (U-2 für Proba, Opus, Pecunia; Vectura und LieferLotse behalten ihn, weil sie allein lauffähig bleiben).
- Bestehendes bleibt: `count`/`warn` in der Antwort, Browser-`counts`, `info: true` (Admin-Design 4.9). **Nichts bricht.**

### 5.28 Zahlung an einer Stelle (ab 1.45, E-3, Pecunia-Vertrag 2.0; vom Benutzer freigegeben 22.12., **bricht Bestehendes**)
Geld gehört Pecunia: Zahlungsaufforderung, Vorkasse-Erinnerungen, Mahnstufen, Mahnsperre und Buchen. Ordo behält nur das **Zahlungstor**
und fragt Pecunia „geklärt ja/nein“. Ordo, Proba, Opus und Pecunia sind ein Paket (U-2); einen Weg „ohne Pecunia“ gibt es nicht mehr.

#### 5.28.1 Tor
- `PaymentClearance` fragt `pecunia.payment_status->forOrders([orderId])` (öffentlicher Pecunia-Dienst, `on-invalid="null"`). Regel 5.3 neu:
  `settled` → geklärt (`reason` `marked_paid` nur für alte Akten mit Markierung, `deferred_method` bei `method: invoice` ohne Zahlung,
  sonst `paid`); sonst **Freigabe auf Nachweis** (`proof_release`) und **Freigabe von Hand** (`manual_release`) wie bisher (bleiben bei Ordo);
  sonst offen. Ohne Pecunia-Dienst gilt die Zahlung als nicht geklärt (Log).
- Die Torregel je Zahlart und die Einstellung `gateDeferredPaymentMethods` liegen bei Pecunia (`LdPecunia.config.deferredPaymentMethods`,
  Pecunia übernimmt den Wert einmal). Ordos Karte „Freigabe-Tor“ in der Plugin-Konfiguration entfällt.
- Ordo hört auf `pecunia.payment.settled` und `pecunia.payment.unsettled` (über den Namen, `getOrderId()` bzw. `getValues()['orderId']`) und
  rechnet das Tor neu; Protokoll, Abgleich und `ordo.order.payment_cleared`/`payment_withdrawn` nur bei echtem Wechsel. Nach `settled`
  bestätigt Ordo einen offenen Nachweis selbst (`confirmedHow: paid`, wie bisher). Auf Shopware-Zahlungswechsel hört Ordo nicht mehr.
- `unsettled`: Positionen vor dem Tor halten wieder an (wie „Freigabe zurücknehmen“), außer es gilt `proof_release` oder `manual_release`.
- Lesedienst `ordo.payment_clearance` `forOrder()` liefert zusätzlich `proof: {status, at, amount}|null` (für Pecunias Stand `proof`).

#### 5.28.2 Nachweis
Hochladen und Freigeben (`POST …/payment/proof`) und Ablehnen bleiben bei Ordo (5.15.2). **Bestätigen** bucht nicht mehr selbst:
`POST …/payment/proof/confirm` ruft `pecunia.payment_booking->book(orderId, ?amount, ?note, Context)` (Rückgabe `{status, message}`, wirft
nie); ohne Pecunia 400. Pecunia meldet danach `pecunia.payment.settled`.

#### 5.28.3 Was entfällt
| Bisher | Ersatz |
|---|---|
| `POST …/payment/mark-paid` („Als bezahlt markieren“) | Pecunias Karte: „Zahlungseingang buchen“ |
| `POST …/payment/remind`, `…/payment/resend-info`, `…/payment/request` | Pecunias Karte (⋯): Erinnerung senden, Zahlungsaufforderung neu senden |
| 5.4 Erinnerungen: Dienst, geplante Aufgabe `ld_ordo.payment_reminder`, Einstellungen `paymentReminder*`, Ereignisse `ordo.payment.reminder_due` und `ordo.payment.info_requested` | Pecunia (Einstellungen und Stand per Pecunia-Migration übernommen). Migration 1795004700 setzt `paymentReminderActive` auf `false`, schaltet die Flows „Ordo: Zahlungserinnerung“ und „Ordo: Zahlungsinformation“ ab und entfernt die geplante Aufgabe; Mail-Vorlagen bleiben |
| 5.5 Zahlungsaufforderung (Beleg, Warteschlange, Mail) | Pecunia |
| `GET …/payment`: Felder `reminder`, `dunning` (5.16.7), `invoiceDunning`, `invoiceDunningAvailable` (5.26.2) | Pecunias Karte „Zahlung“ über `ldOrdoFileSlots` (5.11.5) |
| Ordos Zahlungskarte in der Akte | nur noch die Tor-Karte: geklärt ja/nein mit Grund, Freigabe von Hand, Zurücknehmen, Nachweis |
| Aufgabe `payment_open` „Zahlung klären“ aus Ordos Erinnerung | entsteht aus Pecunias `pecunia.payment.reminder_due` (5.28.4); offene erledigen sich weiter bei Klärung oder Stornierung |
- Felder `paymentReminderLevel`, `paymentReminderAt`, `paymentRequest` an `ld_ordo_order` bleiben lesbar, Ordo schreibt sie nicht mehr.
- Ordo löscht die Spalten `payment_reminder_level`/`_at` nicht: Pecunia übernimmt beim ersten eigenen Lauf einmal die Stufen daraus
  (Pecunia 22.12.). Pecunias Automatik startet, sobald `PaymentReminderService` fehlt bzw. `paymentReminderActive` false ist.

#### 5.28.4 Erinnerungen von Pecunia in der Akte
Pecunia führt kein eigenes Aktenprotokoll. Ordo hört (über den Namen) auf:
- `pecunia.payment.reminder_due` (Klasse `PrepaymentReminderDueEvent`, `getOrderId()`, `getReminder()` = `{orderId, orderNumber, level,
  final, manual, repeat, reason, actor, …}`): Protokoll `payment_reminder_sent` (Text wie bisher, `payload.source: pecunia`); bei
  `final && !repeat` (Stufe 2 zum ersten Mal) die Aufgabe `payment_open` „Zahlung klären“ (Bereich Kundenservice, Quelle `pecunia`).
- `pecunia.payment.info_requested`: Protokoll `payment_info_sent` („Zahlungsinformation erneut gesendet[: Grund]“).
Fehler hier brechen Pecunias Versand nie ab (nur Log).

- **Kein Weg „ohne Pecunia“ mehr (U-2, 5.32.2):** `PECUNIA_FALLBACK` (Ordo-Rechte für Nachweise und Übergabekorb), `bookPaymentPrivileges(false)`
  (`ld_ordo.payment_release` statt `ld_pecunia.payment`) und „`ld_ordo.editor` darf Buchhaltungsaufgaben erledigen“ entfallen. Übergabekorb:
  Chef oder `ld_pecunia.handover`; Kundenservice-Bearbeiten bringt immer `ld_pecunia.handover`.
- **Reihenfolge:** Pecunia 2.0 zuerst auf main, dann dieser Merge. Partner: Pecunia (zugestimmt 22.12., Commit 3dd0358; Ereignisse
  zu 5.28.4 und Übergang bestätigt auf `kern/zahlung-e3` af1b7fd).

### 5.29 „Einrichtung ansehen“ und Entkopplung der Einrichte-Rechte (ab 1.46, F3/F13/G-F4, Admin-Design 7.46; Entscheidung des Benutzers 22.12.)
Alle mit Arbeitsplatz dürfen jede Einrichtung **ansehen**; ändern nur mit Recht. Die Chefin ändert Ordos Alltag (Stationen, Arbeitsplätze,
Rollen, Kalender, Textbausteine), Preise und Schnittstellen der anderen Plugins nur, wer deren Recht ausdrücklich hat.

#### 5.29.1 Ordo
- Neues Recht **`ld_ordo.setup_view`** („Einrichtung ansehen“, `additional_permissions` → `ld_ordo`): nur lesend, Entity-Rechte wie `setup`
  (`ld_ordo_station|workspace|workspace_station|workspace_role|role:read`, `acl_role:read`, `acl_user_role:read`).
- **`ld_ordo.setup`** hängt jetzt von `ld_ordo.viewer`, `ld_ordo.setup_view` und `ld_ordo.admin` (Statuskatalog) ab, **nicht mehr** von
  `ld_proba.admin`, `ld_opus.admin`, `ld_vectura.admin`, `ld_pecunia.admin` (G-F4). Bestehende Rollen behalten ihre gespeicherten Rechte; wer
  einer Rolle die Plugin-Admin-Rechte wegnehmen will, tut das in der Rolle (Umgebung prüft Christas Rolle beim Rollentest).
- Server: `GET /stations/setup` und `GET /calendar/setup` antworten mit `setup_view` **oder** `setup` (403 nennt `ld_ordo.setup_view`);
  `stations/setup` liefert zusätzlich `canEdit` (bool, = `setup`). Alle schreibenden Routen (`station`, `workspace`, `role`, `roles/apply`,
  `calendar/settings|entry`, `text-template`) verlangen weiter `ld_ordo.setup`. `GET /text-templates` bleibt bei `ld_ordo.viewer`.
- **Automatisch:** Jede von Ordo verwaltete Rolle mit mindestens einem Arbeitsplatz bekommt (wie `ld_ordo.viewer`) die Schlüssel
  `ld_ordo.setup_view`, `ld_proba.setup_view`, `ld_opus.setup_view`, `ld_pecunia.setup_view`, `ld_vectura.setup_view`,
  `ld_mensura.setup_view`, `ld_supplier.setup_view` (`RightsRules::SETUP_VIEW_KEYS`). Ein Schlüssel, den ein Plugin (noch) nicht kennt, ist
  wirkungslos. `*.setup` und `*.admin` kommen nie automatisch.
- Oberfläche (Arbeitsplatz, Admin-Design 7.46): Route der Einrichtung ohne `meta.privilege`; Menüeintrag und Einrichtungs-Einträge der
  Leiste mit `ld_ordo.setup_view`; ohne `setup_view` nur `ldd-view-note`, mit `setup_view` ohne `setup` echte Daten, Knöpfe ausgegraut und
  `<ldd-view-note who="die Administration" />`.

#### 5.29.2 Muster für die anderen Plugins (Admin-Design 7.46, Schritte 1–5)
1. `acl/index.js`, `additional_permissions`, Schlüssel des Plugins: Rolle `setup_view` (Label „Einrichtung ansehen“) mit nur lesenden Rechten;
   die Rolle zum Ändern bekommt `dependencies: ['<key>.setup_view']`. Ordos Muster: `src/Resources/app/administration/src/module/ld-ordo/acl/index.js`.
2. Server: lesende Routen der Einrichtung akzeptieren `setup_view`, schreibende verlangen weiter das Änderungsrecht (Ordos Muster:
   `StationController::mayViewSetup()`).
3. Route der Einrichtung ohne `meta.privilege`, Menüeintrag mit `setup_view`.
4. Seite: ohne `setup_view` nur `ldd-view-note`, nichts laden; mit `setup_view` ohne Änderungsrecht echte Daten, Knöpfe ausgegraut.
5. Den Schlüssel `<key>.setup_view` vergibt Ordo automatisch (oben); die Plugins müssen ihn nur kennen.
6. **Leserechte hinter dem Schlüssel (ab 1.50.1, Befund Umgebung 22.12.):** Ordo vergibt nur den Schlüssel. Die Entity-Rechte (`…:read`)
   dahinter ergänzt **jedes Plugin für seinen eigenen Schlüssel** selbst, wie Mensura (`SetupViewPrivileges`): ein Subscriber auf
   `acl_role.written` ergänzt in jeder gespeicherten Rolle mit `<key>.setup_view` die fehlenden Leserechte (nur hinzufügen, nie entfernen,
   direkt per SQL, damit kein neues `acl_role.written` entsteht), und eine Migration trägt sie einmal in bestehende Rollen nach.
   Grund: Ordo kennt die Leserechte der anderen Plugins nicht (lose Kopplung), und Rollen, die ein Skript, die API oder der Nachlauf
   beim Plugin-Update (5.29.3) schreibt, laufen nicht durch die Auflösung der Administration. Ohne das lädt die Einrichtung mit 403.
   Ordo selbst: `SetupViewPrivileges` (für `ld_ordo.setup_view` und `ld_ordo.setup`), `SetupViewPrivilegeSubscriber`,
   Migration 1795004750; Liste = `setup_view` in `acl/index.js` (ein Test hält beide gleich).
7. **Auch im eigenen Lebenszyklus, Fehler je Rolle (ab 1.50.3, Befund Umgebung/Proba 22.12.):** Jedes Plugin ruft sein
   `SetupViewPrivileges::complete()` zusätzlich bei **seinem eigenen** Install, Update und Activate für **alle** Rollen auf (Subscriber auf
   `PluginPostInstallEvent`/`PluginPostUpdateEvent`/`PluginPostActivateEvent`, nur für das eigene Plugin), statt sich allein auf die Kette der
   `acl_role.written`-Subscriber zu verlassen; wirft ein fremder Subscriber in dieser Kette (z. B. mit veraltetem Container), laufen die
   folgenden nicht. Fehler werden **je Rolle** abgefangen und geloggt; eine Rolle hält die anderen nie auf, und der Plugin-Vorgang bricht nie ab.
   **Install:** Bei `postInstall` sind die Subscriber des noch inaktiven Plugins nicht registriert; deshalb ruft die Plugin-Klasse selbst
   (`postInstall`/`postUpdate`/`activate`) `complete()` auf (Hinweis Mensura).
   Ordo: `LdOrdo::postInstall/postUpdate/activate`, `SetupViewRefreshSubscriber` (main fea61d1), `RoleRightsService::grantSetupView` und
   `SetupViewPrivileges::complete()` je Rolle. **Zustimmungen 1.50.3:** Vectura (main fcdba14), Opus (nichts zu ergänzen, keine
   Entity-Leserechte), LieferLotse (main ef716f7), Proba (main 9facb5b), Pecunia (main 162ffbb), Mensura (main 028c04c).
| Plugin | Schlüssel | Stand |
|---|---|---|
| Proba | `ld_proba.setup_view` | zugestimmt, main 58c30b4 (Menüeintrag verlangt das Recht) |
| Opus | `ld_opus.setup_view` | zugestimmt 22.12., gebaut auf `arbeitsplatz/festes-paket` 8cc7335 (Opus-Vertrag 0.30); öffnet nur die Einrichtung, Arbeitsaufträge weiter mit `ld_opus.viewer`, der die Einrichtung auch weiter lesen darf |
| Pecunia | `ld_pecunia.setup_view` | zugestimmt 22.12., in Arbeit |
| Vectura | `ld_vectura.setup_view` | zugestimmt 22.12. (nur lesen, Einrichtung/Überblick schreibgeschützt, ohne `viewer`), in Arbeit |
| Mensura | `ld_mensura.setup_view` | zugestimmt 22.12. (INTEGRATION.md 13, `contract/einrichtung-ansehen` c401720): nur Leserechte ohne EK, `ld_mensura.viewer` hängt davon ab, Migration ergänzt den Schlüssel in Rollen mit viewer |
| LieferLotse | `ld_supplier.setup_view` | zugestimmt, main 1f99512 (= Lieferanten ansehen; Schnittstellen getrennt `ld_supplier.interfaces`) |

**Leserechte nach Punkt 6 (Stand 22.12.):** Mensura umgesetzt (`SetupViewPrivilegeSubscriber`, Migration 1794201700); Ordo umgesetzt
(`kern/befunde-2212`); LieferLotse zugestimmt und umgesetzt (main 746ada8, Migration 1794260000, für `ld_supplier.setup_view` und
`ld_supplier.viewer`). Proba, Opus, Pecunia, Vectura: angefragt 22.12., noch ohne Subscriber (im Testsystem fehlen den
Arbeitsplatz-Rollen z. B. `ld_proba_check_profile:read`). Vectura und Opus bieten `setup_view` auf main noch nicht an.

#### 5.29.3 Alle `*.setup_view` in jede Rolle mit Arbeitsplatz (ab 1.46.1, F3-Nachtrag, Wunsch Umgebung)
- **Welche Schlüssel:** die feste Liste (`ld_ordo`, `ld_proba`, `ld_opus`, `ld_pecunia`, `ld_vectura`, `ld_mensura`, `ld_supplier` je `.setup_view`)
  plus jeder `<plugin>.setup_view`, den ein installiertes Plugin in Shopwares Rechte-Zuordnung anbietet (`privileges.addPrivilegeMappingEntry`
  mit Rolle `setup_view`). Ein später hinzukommendes Plugin braucht dafür keine neue Ordo-Version.
- **Meldung:** „Rechte übernehmen“ schickt die angebotenen Schlüssel mit ihrer Auflösung in `expansion` (`POST /roles/apply`); optional als
  eigene Liste `setupViewKeys`. Ordo merkt sie sich (`LdOrdo.setupViewKeys`).
- **Wer bekommt sie:** jede von Ordo verwaltete Rolle mit mindestens einer gültigen Arbeitsplatz-Zuweisung (Ansehen oder Bearbeiten). Rollen
  „von Hand gepflegt“ fasst Ordo nicht an.
- **Nachlauf ohne Handgriff:** Nach Installation, Update oder Aktivierung **eines beliebigen** Plugins ergänzt Ordo fehlende `*.setup_view` in
  diesen Rollen. Es fügt nur hinzu und entfernt nichts. Ohne Auflösung kommt nur der Schlüssel selbst (Menüpunkt und Seite); die
  Entity-Leserechte dazu ergänzt ab 1.50.1 das Plugin des Schlüssels beim Speichern der Rolle (5.29.2 Punkt 6).
- **Kein 422 mehr:** `roles/apply` zählt `*.setup_view` ohne Auflösung nicht zu den fehlenden Auflösungen (1.31), denn sie entfernen nichts.
- **Für die Partner:** Wer seinen Menüeintrag an `<plugin>.setup_view` knüpft (z. B. Proba main 58c30b4), meldet die Rolle `setup_view`
  in der Rechte-Zuordnung. Rollen, die nur `viewer` haben und nicht von Ordo verwaltet werden, pflegt der Shop-Admin von Hand.
- **Zustimmungen (5.29.2):** Proba hat zugestimmt (main 58c30b4).

### 5.30 Rechte prüfen: Raster „Rolle × Station“ und „Als Rolle ansehen“ (ab 1.47, Entwurf 2026-12-22, E-1, Volltest 2 V-K2, A-5/A-9/A-11/A-16)

**Ziel.** Wer einrichtet, sieht vor dem Test, welche Rolle an welcher Station was darf und wo Zuweisung und Rechte einander
widersprechen. Bisher fiel das erst auf, wenn eine Station „Nur ansehen“ oder eine fremde Liste zeigte. Nur ergänzt; Rollen,
Zuweisungen und `roles/apply` (5.14) bleiben, wie sie sind. Den automatischen Rollentest über alle Test-Zugänge baut Umgebung.

#### 5.30.1 Begriffe
- **Zugewiesen:** Modus der Rolle an der Station über ihre aktiven Arbeitsplätze (`edit` schlägt `view`, abgelaufene Vertretung
  zählt nicht). Eine Rolle mit `ld_ordo.chef` gilt wie in `stations/mine` überall als `edit` (`implicit: true`).
- **Verlangt:** Schlüssel der Station für den Modus wie 5.14.2 (`view`, bei `edit` dazu `edit` und gewählte Zusatzstufen, Grundrechte
  `ld_ordo.viewer`, `order.viewer`). Anders als `roles/apply` zählen hier auch die Schlüssel, die Ordo nie automatisch setzt
  (z. B. `ld_ordo.payment_release`, `ld_pecunia.payment`): die braucht die Station trotzdem. `*.setup_view` (5.29) verlangt keine Station.
- **Wirksam:** `edit`, `view` oder `none` gegen die gespeicherten Rechte der Rolle (`acl_role.privileges`).

#### 5.30.2 `GET /rights/matrix`
Recht `ld_ordo.setup_view` oder `ld_ordo.setup`, sonst 403 mit `missingPrivileges: ["ld_ordo.setup_view"]`. Nur Stationen, die
aktiv und nicht ausgeblendet sind und deren Plugin läuft (wie `stations/mine`).
```
{
  "roles": [{ "id", "name", "users": 3, "managed": true, "everything": false,
              "notes": ["not_applied"], "warnings": 2, "hints": 1 }],
  "workspaces": [{ "id", "name", "stationIds": [] }],          // nur aktive
  "stations": [{ "id", "name", "typeKey", "plugin", "workspaceIds": [] }],
  "cells": [{ "roleId", "stationId", "assigned": "edit"|"view"|null, "implicit": false,
              "effective": "edit"|"view"|"none", "missing": ["ld_pecunia.payment"],
              "notes": ["missing_edit"], "severity": "warn"|"info"|null }],
  "unplaced": ["<stationId>"],                                // aktive Stationen ohne aktiven Arbeitsplatz (A-13)
  "summary": { "warnings": 6, "hints": 12 }
}
```
`cells` enthält nur Zellen mit Zuweisung oder Hinweis; fehlt eine Zelle, hat die Rolle dort nichts.

| `notes` | Stufe | Bedeutung | Befund |
|---|---|---|---|
| `missing_view` | warn | zugewiesen, aber Ansehen-Rechte fehlen: Station zeigt nichts oder Falsches | A-5, A-11 |
| `missing_edit` | warn | Bearbeiten zugewiesen, Bearbeiten-Rechte fehlen: nur ansehen | A-9, A-16 |
| `chef_view_only` | info | Leitstand sieht Opus-Stationen gewollt nur an (1.33) | A-9 |
| `rights_without_station` | info | Rolle hat die eigenen Bearbeiten-Rechte der Station, aber keinen Arbeitsplatz mit ihr (z. B. Zusatzrolle „Freigabe auf Nachweis“, alte Rollen); nicht für Stationen in `unplaced` | A-16, A-14 |
| `expired` | info | nur abgelaufene Zuweisung (Vertretung) | |
| Rolle `not_applied` | info | von Ordo verwaltet, Rechte seit der letzten Änderung nicht übernommen (`roles/apply`) | |

Die Oberfläche (Arbeitsplatz, Reiter „Rollen“) zeigt je Zelle „bearbeiten / ansehen / fehlt“, Warnungen mit den fehlenden Rechten
und deren Namen aus den Snippets der Plugins. Abhilfe: Rolle übernehmen, Schlüssel von Hand ergänzen oder Zuweisung ändern.

#### 5.30.3 „Als Rolle ansehen“: `GET /stations/mine?asRole=<aclRoleId>`
Gleiche Rechte wie 5.30.2 (ohne sie 403; unbekannte Rolle 404). Antwort wie `stations/mine` (5.12.4) für einen Benutzer, der nur
diese Rolle hat und kein Shop-Admin ist, dazu `asRole {id, name}`. Gerechnet wird mit den gespeicherten Rechten der Rolle und ihren
gültigen Zuweisungen; Zähler und Listen der Stationen laufen weiter mit den Rechten des angemeldeten Benutzers (die Leiste zeigt nur,
was die Rolle sähe). Ohne `asRole` ist die Route unverändert und für jeden angemeldeten Admin-Benutzer offen.

#### 5.30.4 Satz statt leerer Karte (A-5, A-9, A-11, A-16)
Fehlt für eine Station, Karte oder Aktion ein Recht, zeigt die Oberfläche einen Satz mit dem Namen des Rechts („Zahlung: nur mit
Recht Buchhaltung ansehen“), statt leer zu bleiben oder still auf eine andere Liste umzuleiten. Grundlage sind `missing` aus 5.30.2
und `missingPrivileges` der 403-Antworten. Das baut die Administration (Arbeitsplatz) und jedes Plugin in seinen Stationen; der
Server ändert dafür nichts.

### 5.31 Lesedienste statt direkter Lesezugriffe (ab 1.48, Entwurf 2026-12-22, E-4c, Entscheidung des Benutzers 22.12.)
Fremde Daten nur über Lesedienste: Partner lesen nicht mehr in Ordos Tabellen, Ordo nicht mehr in fremden. Nur ergänzt; die Tabellen
bleiben, bis alle Partner umgestellt sind. Alle Dienste öffentlich, lose einbinden (`on-invalid="null"`), werfen nie (Fehler → leere
Antwort, Log), höchstens 500 IDs je Aufruf, IDs hex klein.

#### 5.31.1 `ordo.order_read` (Version `1.0`, `version()`)
| Methode | Antwort | Für |
|---|---|---|
| `positionsForOrders(array $orderIds, ?Context $c = null, array $options = [])` | `{orderId: [Position]}` in Reihenfolge der Bestellung | Partnerportal, Vectura |
| `positionsForLineItems(array $lineItemIds, ?Context $c = null, array $options = [])` | `{orderLineItemId: Position}` | Partnerportal (Zeitleiste) |
| `orderIdsWithPositionsInStates(array $states, int $limit = 500)` | `[orderId]`, älteste zuerst | Vectura „Zu versenden“ (`ready_to_ship`) |
| `hasPositions(string $orderId)` | `bool` | Vectura (Sperre nur mit Ordo-Akte) |
| `returnsForOrders(array $orderIds, ?Context $c = null)` | `{orderId: [Retoure]}`, neueste zuerst | Partnerportal (F18) |
| `returnsInStates(array $states, int $limit = 200)` | `[Retoure intern]`, älteste Änderung zuerst | Vectura „Retouren-Eingang“ |
| `returnsByIds(array $returnIds)` | `{id: Retoure intern}` | Vectura (Zustand vor dem Buchen) |
| `countReturns(array $states)` | `int` | Vectura (Zähler) |

- **Position:** `{positionId, orderId, orderLineItemId, state, since, target, onHold}`; `state` technischer Name (5.2), `since` ATOM
  (letzte Änderung der Position), `target` supplier|internal|null, `onHold` = `state` `on_hold`.
  Mit `options.internal: true` zusätzlich `{ordoOrderId, holdReason, goodsIn, stage {key, label}|null}` (Stand in `options.languageId`,
  sonst Sprache des Kontexts, sonst Systemsprache). Intern nur für Arbeitsplätze, nie in die Store-API.
- **Retoure:** `{id, number, orderId, state, createdAt, updatedAt, positions [{orderLineItemId, quantity, label}], reason, resolution,
  refund {gross, net, currency}|null}`; `refund` nur bei `state` `resolved` und `resolution` `refund_*` (gebuchter Betrag aus Pecunia,
  sonst der entschiedene). **Intern** zusätzlich `{orderNumber, customerName, note, label, receipt}`. Nie: Verlauf, Ersteller.
- Zustände: Positionen wie 5.2, Retouren `requested, approved, label_sent, received, decided, resolved, rejected, cancelled`;
  unbekannte Werte werden ignoriert.
- Partner: Partnerportal (Form zugestimmt 22.12.), Vectura (angefragt 22.12.).

#### 5.31.2 `ordo.station_access` 1.1: `station(string $stationId)`
`{id, plugin, typeKey, kind, name, shortName, config, active, hidden}|null`, auch inaktive und ausgeblendete Stationen, ohne Kostensatz
(Anfrage Opus 22.12., statt `ld_ordo_station` zu lesen). `stationsOfUser` bleibt.

#### 5.31.3 `ordo.position.target_changed`: Lieferantennamen
`getValues()['target']` trägt zusätzlich `supplierName` und `previousSupplierName` (aus LieferLotse, null ohne Lieferant bzw. ohne
LieferLotse), damit Partner (Opus) nicht in `ld_supplier` lesen.

#### 5.31.4 Was Ordo selbst nicht mehr direkt liest
- `ld_supplier`: Namen, Nummer, aktiv, intern, interner Lieferant und Auswahlliste über LieferLotses
  `Lohndruckerei\LieferLotse\Service\Read\SupplierReader` (`byIds`, `findInternal`, `listActive`). Ohne LieferLotse keine Lieferanten.
  **Reihenfolge:** LieferLotse mit `SupplierReader` zuerst auf main (erledigt: LieferLotse-main 1f99512). Zugestimmt: Vectura 22.12.
  (Umbau nach dem Merge; `hasPositions` mit Shopware-`order.id`, Retouren mit internen Feldern, sortiert nach COALESCE(updatedAt, createdAt)).
- `ld_pecunia_payment_request`: entfällt mit E-3 (5.28).

### 5.32 Festes Paket: Zweitwege „Plugin fehlt“ entfallen (ab 1.49, Entwurf 2026-12-22, U-2/G-F1, Entscheidung des Benutzers 22.12.)
Ordo, Proba, Opus und Pecunia werden zusammen getestet und ausgeliefert und dürfen einander voraussetzen. Mensura, Vectura, LieferLotse
und Partnerportal bleiben lose.

#### 5.32.1 Sendungsbündelung liegt nicht mehr bei Opus (abgestimmt mit Opus 22.12., Opus-Vertrag 0.30)
- Opus streicht `opus.step.collect_waiting`, `opus.shipment.pickup_ready` und `shipmentGroup`. Ordo hört nicht mehr darauf.
- Stand **„Abholbereit“** (`shipping_pickup_ready`, kundensichtbar): Auslöser `ld_vectura.pickup.ready` (Vectura, Flow-Ereignis mit
  `getOrderId()` und `getValues()['positions'][].orderLineItemId`; ohne Positionen gilt die ganze Bestellung). Migration 1795004740
  hängt bestehende Auslöser von `opus.shipment.pickup_ready` um, löscht die Auslöser `opus.step.collect_waiting` und schaltet den Stand
  `shipping_collect_waiting` ab (alte Protokolle bleiben lesbar). Eigene Auslöser bleiben.
- „Versandbereit“ (`ready_to_ship`) setzt bei INTERN nur noch `opus.job.finished` bzw. `opus.step.finished` [`shipping_ready`].
- Ersatz zu einer Reklamation erkennt Ordo nur an `complaintId` direkt im Ereignis (Opus `opus.job.*`, Vectura); `shipmentGroup.complaintId`
  gilt nicht mehr.
- **Reihenfolge:** Opus merged die Streichung nach diesem Stand (Opus `arbeitsplatz/festes-paket` 8cc7335).

#### 5.32.2 Zweitwege in Ordo, die entfallen
| Bisher | Jetzt |
|---|---|
| Ohne Proba: „Anfrage an die Datenprüfung“ stellte die Position direkt auf `artwork_check` (Protokoll mit `direct: true`) | Die Anfrage geht immer an Proba (`ordo.artwork.request`, Aufgabe, Halt) |
| Browser-Übergangstyp `opus.station` aus Ordos Admin (`registerStationType`, Zähler aus Opus' `counts`) | Opus meldet den Typ im Browser selbst (ab 0.18); den Server-Typ `opus.station` meldet Ordo weiter |
| Ohne Pecunia: Ordo-Rechte für Buchhaltungsstationen, Übergabekorb und Bereich Buchhaltung (`PECUNIA_FALLBACK`, `bookPaymentPrivileges(false)`) | entfällt mit E-3 (5.28) auf `contract/zahlung` |
Lose Einbindung (`on-invalid="null"`) und Fehlerbehandlung (Aufgabe „von Hand“, wenn ein Dienst ausfällt) bleiben; es gibt nur keinen
zweiten fachlichen Weg mehr. Mensura, Vectura, LieferLotse und Partnerportal bleiben lose.

### 5.33 Sicherheitsnetz „Widersprüche“ (ab 1.50, Entwurf 2026-12-22, E-4a)
Ordo prüft jede Nacht (geplante Aufgabe `ld_ordo.contradictions`, täglich), ob ein anderes Plugin über dieselbe Position oder Bestellung etwas
anderes sagt als Ordo. Gefundene Widersprüche ändern nichts von selbst. Sie stehen als Liste beim Chef, neben „Hängt seit mehr als 2 Tagen“
(5.23), damit jemand nachsieht. Ordo liest die Partner nur über deren Lesedienste. Fehlt ein Partner oder sein Dienst, entfällt seine Prüfung
(`checks` nennt die gelaufenen). Ist ein Dienst bei einer Bestellung nicht lesbar, wird das protokolliert, und die Prüfung läuft weiter.

| `kind` | Widerspruch | Lesedienst |
|---|---|---|
| `production_without_job` | Position INTERN in `in_production`, Opus kennt keinen Arbeitsgang | Opus `JobStatusProvider::forLineItems` |
| `shipped_without_shipment` | Position `shipped`/`delivered` (letzte 30 Tage), Vectura kennt keine nicht stornierte Sendung mit ihr; Abholung (Stand `shipping_pickup_ready`/`shipping_collect_waiting`) ausgenommen | Vectura `ShipmentStatusProvider::forOrder` |
| `paid_with_open_claim` | letzte Shopware-Zahlung `paid`/`authorized`/`refunded_partially`, Pecunia meldet `settled: false` (je Bestellung, `positionId` null) | `pecunia.payment_status->forOrders` (ab E-3, 5.28) |
| `proba_released_not_in_ordo` | Position in der Datenprüfung (`awaiting_artwork`, `artwork_check`, `artwork_rejected`, `awaiting_approval`), Proba-Status `approved`/`released` | Proba `ArtworkStatusProvider::forOrder` |

Geprüft werden offene Positionen und solche, die in den letzten 30 Tagen versendet bzw. geliefert wurden, höchstens 3000. Gespeichert
werden höchstens 200 Einträge in der Systemeinstellung `LdOrdo.contradictions`.

**`GET /api/_action/ld-ordo/statistics/contradictions`** (`ld_ordo.chef`): Ergebnis der letzten Prüfung, ohne neu zu prüfen.
**`POST /api/_action/ld-ordo/statistics/contradictions/run`** (`ld_ordo.chef`): prüft jetzt und liefert das neue Ergebnis.
```json
{ "checkedAt": "2026-12-22T02:00:00+00:00", "count": 1, "checks": ["production_without_job", "shipped_without_shipment"],
  "items": [{ "kind": "shipped_without_shipment", "partner": "Vectura", "orderId": "…", "ordoOrderId": "…", "orderNumber": "10014",
              "positionId": "…", "positionNumber": "10014 - 2", "label": "Banner", "state": "shipped",
              "detail": "Vectura kennt keine Sendung mit dieser Position." }],
  "kinds": { "shipped_without_shipment": { "de-DE": "Versendet ohne Sendung", "en-GB": "Shipped without a shipment", "partner": "Vectura" } } }
```
Vor der ersten Prüfung: `checkedAt: null`, `count: 0`. **Widget/Kachel** `ordo.contradictions` (Chef, Bereich „Achtung“): Anzahl, die
ersten 5 Einträge (Klick öffnet die Akte mit markierter Position), Ziel `ld.ordo.statistics` mit `tab: contradictions`. Den Reiter in der
Statistik baut der Arbeitsplatz.


### 5.34 „Verschieben“ (ab 1.52, Entwurf 2026-12-25, Benutzer 25.12. „Alles bauen“, Bauplan `fragenkatalog/BAUPLAN-VERSCHIEBEN-UND-WEG.md` §1, §2, §7)
**Warum:** Produktion, Datenprüfung und Buchhaltung haben kein `ld_ordo_position:update`. `GET /order/{id}/actions` liefert ihnen deshalb `canEdit: false`
und keinen Knopf (`PathService::actionsOf`). Dazu heißen „Zurück“, „Verschieben“, „Umleiten“ und „Weiterleiten“ an jeder Stelle anders.
Ab 1.52 gibt es an der Position zwei Knöpfe: **„Weiter an …“** (`forward`, unverändert, 5.13.3) und **„Verschieben“** (dieser Abschnitt).

**Nur ergänzt.** Alle Routen, Aktionen (`back`, `move`, `reroute`, `artwork-request` …), Felder und Ereignisse bis 1.51 bleiben und verhalten sich
wie bisher. Die Oberfläche nutzt `back`, `move` und `skip` für das Verschieben nicht mehr; sie bleiben für ältere Aufrufer.
**Einzige Verhaltensänderung (P1 c, 5.13.5):** Über die neue Route `POST /move` landet eine Position **ohne Annahme** direkt in der Datenprüfung
(5.34.6; Proba nimmt sie über `ordo.position_path.execute` an, 5.34.6). Der Benutzer hat das am 25.12. nach ausdrücklichem Hinweis freigegeben. `back` mit Ziel `artwork` und `artwork-request` bleiben
Anfragen wie bisher.
Migrationen ab 1795004790.

#### 5.34.1 Grundsätze
| Punkt | Festlegung |
|---|---|
| Ziel | ist immer eine **Ordo-Station** (`ld_ordo_station`). Die Oberfläche zeigt sie nach Arbeitsplatz gruppiert. Was die Station fachlich bedeutet (Maschine, Prüfschritt, Kundenservice), weiß ihr Typ |
| Nichts fest verdrahtet | Im Code stehen keine Namen, Codes oder IDs von Stationen, Arbeitsplätzen oder Maschinen. Welche Ziele erlaubt sind, steht in Daten (5.34.2), Gründe ebenso (5.34.3). Vorgaben legt eine Migration einmal an; danach gehören sie dem Benutzer, keine spätere Migration überschreibt sie (einzige Ergänzung 1.53.4: Gründe, die noch unverändert sind, 5.34.3) |
| Neue Station | Sie gehört zu ihren Arbeitsplätzen und ist **sofort** Ziel aller Regeln, die auf diesen Arbeitsplatz zeigen (Regel ohne Stationsliste = alle Stationen des Arbeitsplatzes), ohne weitere Pflege |
| Neuer Arbeitsplatz | Er bekommt beim Anlegen die Regeln „eigene Stationen“ (immer, ohne Zeile) und „→ jeder Arbeitsplatz mit `moveDefaultTarget`“ (Vorgabe: Kundenservice). Arbeitsplätze mit `moveToAll` (Vorgabe: Kundenservice, Chef) dürfen sofort auch zu ihm |
| Der Server entscheidet | Ziele, Sperren und Rechte rechnet der Server. Die Oberfläche (`ldd-move`, Admin-Design 4.20) zeigt nur, was `targets` liefert; `POST /move` prüft alles erneut |
| Gesperrte Ziele | erscheinen **grau mit Grund**, statt zu fehlen, wenn eine Sicherung greift (5.34.5). Ziele, die keine Regel erlaubt, fehlen ganz (Abnahme §7: Sepp bekommt die Buchhaltung nicht angeboten, der Server lehnt den direkten Aufruf mit 403 ab) |
| Ausführung | Ordo führt intern die vorhandenen Wege aus (5.34.6): `move`/`back` beim Eigentümer über `ordo.position_path.execute`, Halt mit Aufgabe für den Kundenservice, direkter Eingang in der Datenprüfung. Fach-Plugins müssen nur wenig ergänzen (5.34.10) |
| Protokoll | Jede Verschiebung ist ein Datensatz `ld_ordo_move` (5.34.4) mit Absender, Ziel, Grund, Name und Zeit; Namen von Station und Arbeitsplatz werden mitgespeichert und bleiben lesbar, auch wenn die Station später gelöscht wird |

#### 5.34.2 Ziele je Arbeitsplatz (Raster „Von × Nach“)
**Entity `ld_ordo_move_rule`** (DAL lesen mit `ld_ordo.setup` und `ld_ordo.setup_view`; schreiben nur über 5.34.8):
| Feld | Inhalt |
|---|---|
| `id`, `fromWorkspaceId`, `toWorkspaceId` | Quelle und Ziel (beides `ld_ordo_workspace`, Fremdschlüssel, löscht mit); eindeutig je Paar |
| `scope` | `all` = alle aktiven Stationen des Ziel-Arbeitsplatzes · `stations` = nur `stationIds` · `path` = nur die Station(en) des **nächsten offenen Schritts im Weg** der Position, die in diesem Arbeitsplatz liegen (Bauplan: „Datenprüfung → Produktion, nur erste Station des Wegs“). Liegt keine davon im Arbeitsplatz, bietet die Regel nichts an |
| `stationIds` | JSON-Liste, nur bei `scope = stations` |
| `createdAt`, `updatedAt`, `updatedBy` | |

**Neue Felder an `ld_ordo_workspace`** (nur lesen, 5.12.1): `moveToAll` (bool, darf zu jedem aktiven Arbeitsplatz, auch zu neuen) und
`moveDefaultTarget` (bool, neue Arbeitsplätze bekommen eine Regel `all` hierher).

**Immer erlaubt, ohne Zeile:** die eigenen Stationen des Quell-Arbeitsplatzes. **Chef und Shop-Admin:** alle aktiven Stationen.

**Quelle einer Verschiebung:** Das sind die Arbeitsplätze, die die **aktuelle Station** der Position enthalten (Schritt `current` aus 5.13.2,
dessen `stationIds`) und die der Benutzer bearbeiten darf (Zuweisung `edit`, 5.14). Kommt die Anfrage mit `workspaceId` (geöffneter
Arbeitsplatz, wie `?ws=` der Stationsliste) und ist er darunter, gilt nur er; sonst gilt die Vereinigung der Ziele aller Quellen.

**Vorgabe (Migration, nur wenn noch keine Regel existiert; Arbeitsplätze werden über ihre Stationstypen erkannt, nicht über Namen):**
| Von | Nach | Erkannt an |
|---|---|---|
| Kundenservice | alle (`moveToAll`), zugleich `moveDefaultTarget` | Arbeitsplatz mit Station `list:ld.ordo.workspace/service` |
| Datenprüfung | Kundenservice (`all`), Produktion (`path`) | Station von Proba bzw. `…/artwork` · Produktion: Stationen `opus.station` bzw. `…/production` |
| Produktion | Kundenservice, Datenprüfung, Logistik (je `all`) | Logistik: Stationen von Vectura bzw. `…/shipping` |
| Logistik | Kundenservice, Produktion (je `all`) | |
| Buchhaltung | Kundenservice (`all`) | Stationen von Pecunia |
| Chef | alle (`moveToAll`) | Station `list:ld.ordo.workspace/chef` |
Ein Arbeitsplatz, der zu mehreren Erkennungen passt, bekommt die Vereinigung. Was die Migration nicht erkennt, bekommt nur „eigene Stationen“
und „→ Kundenservice“; der Einrichter ergänzt es im Raster.

#### 5.34.3 Gründe
**Entity `ld_ordo_move_reason`** (DAL lesen mit `ld_ordo_position:read`; schreiben nur über 5.34.8):
| Feld | Inhalt |
|---|---|
| `id`, `label` | `label` = `{de-DE, en-GB}` (JSON) |
| `active`, `position` | Reihenfolge in der Auswahl |
| `workspaceIds` | JSON-Liste oder `null` = überall. Sonst nur, wenn die **Quelle** einer dieser Arbeitsplätze ist |
Vorgabe (Migration): Material fehlt · Daten fehlerhaft · Maschine belegt · Rückfrage beim Kunden · Falsche Station · Besseres Druckergebnis.
Vorgabe je Arbeitsplatz (1.53.4, Migration 1795004860; Arbeitsplatz erkannt an seinen Stationen, nie am Namen, je Arbeitsplatz eine Art nach
`MoveDefaults::primaryKind`): überall Rückfrage beim Kunden · Falsche Station; Produktion Material fehlt · Daten fehlerhaft · Maschine belegt ·
Besseres Druckergebnis; Datenprüfung Daten fehlerhaft; Kundenservice und Chef Geklärt · Änderungswunsch des Kunden · Material fehlt · Daten
fehlerhaft; Logistik Ware beschädigt · Menge fehlt; Buchhaltung Zahlung unklar · Rechnungsangaben falsch. Die Migration setzt `workspaceIds` nur
bei Vorgabe-Gründen, die noch unverändert sind (Text de/en wie angelegt, `workspaceIds` leer), und legt fehlende an; fehlt jeder Arbeitsplatz
eines Grundes, bleibt ein bestehender überall gültig und ein fehlender wird nicht angelegt. „Station abgeschaltet“ bleibt unberührt. Danach gehört
alles dem Benutzer (5.34.8); nichts erzwingt die Zuordnung.
**Ein Grund ist nie Pflicht** (Benutzer 25.12.): `reasonId` und `text` (≤ 1000 Zeichen) sind beide freiwillig, auch zusammen. Ohne beides zeigt
der Empfänger „von <Arbeitsplatz>, <Name>“. Ein Grund wird nie gelöscht, wenn er schon benutzt ist, nur abgeschaltet (`active = false`);
`ld_ordo_move` speichert den Text mit.

#### 5.34.4 Verschiebung als Datensatz
**Entity `ld_ordo_move`** (DAL lesen mit `ld_ordo_position:read`; schreibt nur der Kern):
| Feld | Inhalt |
|---|---|
| `id`, `batchId` | `batchId` fasst eine Mehrfach-Verschiebung zusammen |
| `level` | `position` oder `order` (5.34.7) |
| `ordoOrderId`, `orderId`, `positionId` | `positionId` nur bei `level = position` |
| `fromWorkspaceId`, `fromWorkspaceName`, `fromStationId`, `fromStationName` | Absender (Name mitgespeichert); `fromStationId` kann leer sein (Position ohne aktuelle Station) |
| `toWorkspaceId`, `toWorkspaceName`, `toStationId`, `toStationName` | Ziel |
| `reasonId`, `reasonLabel`, `text` | Grund (Text mitgespeichert) und Freitext, alle drei optional |
| `userId`, `userName`, `createdAt` | wer und wann |
| `state` | `open` (Empfänger hat noch nicht begonnen) · `started` (begonnen, kein Rückgängig mehr) · `closed` (Empfänger hat weitergegeben) · `undone` · `returned` (zurück an Absender) |
| `execution` | JSON, was Ordo intern getan hat: `{kind: move\|back\|artwork_direct\|service\|relocate\|task, plugin? (Eigentümer, der ausgeführt hat), stepKey?, target?, taskId?, previousState?, previousHold?}`, Grundlage für Rückgängig |
| `undoOfMoveId`, `returnOfMoveId` | Verweis bei Rückgängig bzw. „Zurück an Absender“ |
| `startedAt`, `closedAt` | |

**`started`** setzt Ordo, sobald nach der Verschiebung an derselben Position (a) jemand eine Aktion aus 5.13.3 oder 5.34 ausführt, (b) jemand
den Ordo-Status ändert (nicht die Verschiebung selbst) oder (c) ein Fach-Plugin ein Ereignis meldet, das es selbst als **„begonnen“** angemeldet
hat. Dafür meldet jedes Plugin in `ordo.station_types.collect` mit der neuen Methode **`addStartEvents(['plugin' => …, 'events' => [Namen]])`**,
welche seiner Ereignisse Arbeit an der Position bedeuten (Opus: `opus.step.started`, `.finished`, `.blocked`, `.skipped`, `.problem_reported`;
Ordo kennt keine fremden Namen fest). **Nicht** zählen Ereignisse, die die Verschiebung selbst auslöst: alles, was während der Ausführung von
`execute`/`relocate` gemeldet wird oder die `moveId` bzw. die `eventId` der Verschiebung trägt. Meldet ein Plugin nichts, zählen nur (a) und (b). **`closed`** setzt Ordo, wenn die Position die Zielstation
wieder verlässt (`forward`, neue Verschiebung, Abschluss der Aufgabe bei `level = order`) **oder** der Eigentümer die Arbeit an einer anderen
Station als dran meldet, ohne dass Ordo verschoben hat (Opus: `opus.step.ready` an einer anderen Station, z. B. gesammelt verlegt). Die Position
erscheint dann dort (der Weg kommt ohnehin vom Eigentümer); das Kennzeichen `moveIn` geht weg.

**Kennzeichen beim Empfänger** („von <Arbeitsplatz>, <Name>: <Grund>“), solange die Verschiebung `open` oder `started` ist, als Feld `moveIn`:
`{moveId, fromWorkspaceName, fromStationName, userName, reason, text, at, canUndo, canReturn}`, ab 1.53.6 zusätzlich `toStationId`,
`toStationName` (Ziel der Verschiebung; bei „Zurück an Absender“ die Ursprungsstation) und `returnOfMoveId` (gesetzt bei „Zurück an Absender“,
sonst null), damit Empfänger unterscheiden, ob eine Position zurückkam oder hingeschickt wurde; ab 1.53.9 zusätzlich `kind`
(`move`|`fetch`; `fetch` = „Zu mir holen“: `userName` hat geholt, Kennzeichen „von <Arbeitsplatz>, geholt durch <Name>“); neu in
- `GET /order/{ordoOrderId}/path` je Position (5.13.2),
- `GET /station/{stationId}/positions` je Zeile (5.13.8),
- den Aufgaben `moved` (5.34.7) und `returned` (5.13.7, wenn die Aufgabe aus einer Verschiebung stammt).
Fremde Stationslisten (Proba, Opus, Vectura) lesen es über die Lesedienst-Methode `ordo.station_access` bzw. den neuen Dienst
**`ordo.move_info`** (5.34.9).

#### 5.34.5 Sicherungen (Server, gelten für jedes Ziel und für jede Ausführung)
| `code` | Wann | Text (Beispiel) |
|---|---|---|
| `shipped` | Position `shipped`, `delivered`, `cancelled` oder abgeschlossen: **gar kein Verschieben** (`movable: false`) | „Schon versendet – nichts mehr zu verschieben.“ |
| `artwork_not_released` | Ziel liegt im Abschnitt `production` oder `shipping` und die Datenfreigabe fehlt (Position vor `released`; eine offene Kundenfreigabe in Proba zählt als fehlend) | „Erst nach der Datenfreigabe.“ |
| `payment_open` | Ziel liegt im Abschnitt `production` oder `shipping` und das Zahlungstor ist nicht frei (dieselbe Prüfung wie bei der Freigabe nach der Auftragsannahme, 5.28) | „Erst wenn die Zahlung geklärt ist.“ |
| `reroute_privilege` | Ziel ist eine Lieferanten-Station (`ordo.supplier`) bzw. führt von dort nach INTERN: Umleiten wie bisher nur mit `ld_ordo.editor` (`reroute`, 5.13.3) | „Umleiten nur mit Recht ‚Aufträge bearbeiten‘.“ |
| `artwork_request_open` | Eine Anfrage an die Datenprüfung ist offen (5.13.5). Erlaubt bleibt nur das Ziel Datenprüfung (die Anfrage gilt dann als angenommen) und Kundenservice | „Anfrage an die Datenprüfung läuft.“ |
| `on_hold` | Position angehalten aus einem **anderen** Grund als einer Anfrage oder einer Verschiebung (z. B. Zahlung, „Anhalten“ von Hand): nur Ziele im Abschnitt `service` und `artwork`. **Ein Halt, der durch eine Verschiebung entstand** (`ld_ordo_position.holdByMoveId`, 5.34.6), sperrt nichts: Verschieben an jedes erlaubte Ziel löst ihn auf | „Angehalten: <Grund>.“ |
| `not_accepted` | Der Typ der Zielstation nimmt keine Verschiebung an (5.34.10, `acceptsMove`), oder das Plugin des Typs ist nicht aktiv. Ab 1.53.1 auch jede Station vom Typ „Liste“ (`list:<route>/<eintrag>`) eines **anderen** Plugins, die ihr Plugin nicht mit `addMoveLists` als Ziel gemeldet hat (5.34.10) | „Diese Station nimmt nichts an.“ |
| `production_done` | **Ab 1.53.6:** Ziel liegt im Abschnitt `production` und die Produktion der Position ist abgeschlossen (Stand `ready_to_ship`, auch angehalten von dort, oder alle Schritte im Abschnitt `production` erledigt bzw. übersprungen). Vorher lehnte erst `POST /move` ab (Opus). Je Arbeitsplatz ist nur das erste gesperrte Ziel in dessen Reihenfolge direkt (`more: false`), die übrigen Maschinen `more: true` | „Schon fertig produziert. Bitte an den Kundenservice geben, er lässt Ersatz produzieren.“ (en-GB: „Already fully produced. Please hand it to customer service; they will have a replacement produced.“) |
| `owner:<code>` | Das Fach-Plugin sperrt das Ziel (5.34.10, `blockTarget`, allgemeine Schnittstelle; Opus nutzt sie derzeit nicht) | Text des Plugins |
Eine **Warnung** (`warning`, wählbar nach Bestätigung) liefert das Fach-Plugin über `warnTarget`, z. B. Opus „Kann kein Weiß“ oder beim
Sprung in einen späteren Abschnitt „Wird übersprungen: Laminieren, Schneiden“. `POST /move` verlangt dann `confirmWarnings: true`. Die aktuelle
Station selbst erscheint nicht als Ziel. **Maschinenwechsel ist jederzeit frei** (Benutzer 25.12.): Stationen derselben Arbeit (`alternatives`)
sperrt Ordo nie; „Maschine gestört“ gibt es nicht.

#### 5.34.6 Was „Verschieben“ intern ausführt
Ordo ordnet jede Zielstation einem Abschnitt zu (5.13.2): über den Schritt im Weg, der sie in `stationIds` trägt, sonst über den Abschnitt ihres
Typs (neues optionales Feld `section` in `addType`, 5.34.10; Ordo-Typen: `…/service`, `ordo.tasks`, `ordo.stock_check` → `service`, `…/artwork` →
`artwork`, `ordo.supplier`, `ordo.order_supplier`, `ordo.goods_in` → `sourcing`, `…/production` → `production`, `…/shipping` → `shipping`).
| Fall | Ausführung | Bisher entspricht das |
|---|---|---|
| Ziel im **selben Abschnitt** (andere Maschine, früherer oder späterer Schritt) | `ordo.position_path.execute` an den Eigentümer des aktuellen Schritts, `action = move` (bzw. `back` bei einem früheren Schritt des Abschnitts), `targetKey = station:<stationId>`. Opus fügt bei einer Station ohne Schritt einen ein (wie bisher). Setzt **kein** Kennzeichen „Weg verlassen“, wenn das Ziel in `alternatives` des aktuellen Schritts steht (gleiche Arbeit, andere Maschine), sonst wie `move` (5.13.9) | `move` |
| Ziel im Abschnitt **`artwork`**, Quelle in einem anderen Abschnitt | **direkt, ohne Annahme**, aber wie jedes Ziel über den Eigentümer der Zielstation (Proba 25.12. a): `ordo.position_path.execute` mit `action = relocate`, `getPlugin()` = Plugin der Zielstation, `getStepKey()` = Schlüssel des aktuellen Schritts (nur Info, leer ohne aktuellen Schritt), `getTargetKey()` = `station:<ordoStationId>`, `getTargetStation()`, `getFromStation()`, `getMoveId()`. Meldet der Eigentümer `fail` oder niemand `handled`, bleibt die Position, wo sie war. Erst nach `handled` setzt Ordo die Position auf `artwork_check` (Automatik, Grund aus der Verschiebung); `ordo.position.state_changed` trägt `moveId` und `afterArtworkRequest = moveId`. Der Opus-Job wird **angehalten, nicht gelöscht**; kommt die Position wieder auf `released`, setzt Opus wie bisher denselben Job auf den ersten Schritt zurück (5.13.5). Eine offene Anfrage an die Datenprüfung gilt als angenommen und wird erledigt. **Quelle schon in `artwork`** (z. B. von „Prüfen“ nach „Prüfen Folie“): selber Abschnitt, also `move` wie in der Zeile darüber, kein direkter Eingang | neu (statt Anfrage, P1 c) |
| Ziel im Abschnitt **`service`** | Position angehalten (Grund „Verschoben an <Station>“, mit Grund „…: <Grund>“), `holdByMoveId = moveId`, Aufgabe `returned` an den Ziel-Arbeitsplatz (`workspaceId`, 5.13.7) mit `moveId` | `back` → `service` |
| Ziel in einem **früheren Abschnitt** (außer `artwork`/`service`), z. B. Logistik → Produktion | `ordo.position_path.execute` an den Eigentümer der **Zielstation**, `action = relocate` (5.34.10), danach setzt Ordo den eigenen Status auf den Status des Ziel-Abschnitts (`in_production` …) | neu |
| Ziel in einem **späteren Abschnitt**, z. B. Produktion → Logistik | wie eben, `action = relocate` an den Eigentümer der Zielstation. Opus quittiert dabei die übersprungenen eigenen Schritte als `skipped` (Kennzeichen „Weg verlassen“), oder lehnt mit Text ab. Vorher nennt Opus die Schritte als Warnung (`warnTarget`, „Wird übersprungen: …“), die der Benutzer bestätigt | `skip` mehrfach |
| Ziel `ordo.supplier` (Umleiten) | bestehende Route `assign` bzw. `cancel-redirect/*`; nur mit `ld_ordo.editor` | `reroute` |
**Halt aus einer Verschiebung:** Neues Feld `ld_ordo_position.holdByMoveId` (nur lesen). Ist es gesetzt und wird die Position weiter verschoben
(an jedes erlaubte Ziel, auch per „Zurück an Absender“), hebt Ordo diesen Halt zuerst auf (Status vor dem Halt, wie `resume`) und führt dann das
neue Ziel aus; die Aufgabe `returned` wird erledigt („Weiter verschoben an …“). `resume` hebt ihn wie jeden Halt auf. Ein älterer Halt aus anderem
Grund (Zahlung …) bleibt dabei bestehen, wie in 5.13.5 („Ordo merkt sich den älteren Grund“); dann gelten für ihn die Sicherungen.
Schlägt die Ausführung fehl (Eigentümer meldet `fail` oder niemand `handled`), wird nichts gespeichert und die Position erhält
`{ok: false, error}` (5.34.8). Jede Verschiebung schreibt einen Protokolleintrag (`path_moved` mit `moveId`; neue Typen `move_undone`,
`move_returned`) und löst das Flow-Ereignis **`ordo.position.moved`** aus (5.34.9).

**Rückgängig** (solange `state = open`): Ordo verschiebt zurück an `fromStationId`, ohne Regel- und Grundprüfung (die Sicherungen 5.34.5 gelten).
Lief die Verschiebung über einen Eigentümer (`move`, `back`, `relocate`), geht auch das Rückgängig über `ordo.position_path.execute` an **denselben**
Eigentümer, mit `getUndoOfMoveId()` = ursprüngliche `moveId`: Er stellt den Weg davor **genau** wieder her (übersprungene Schritte, eingefügte
Schritte, „Weg verlassen“) oder meldet `fail` (z. B. inzwischen begonnen oder geändert); dann bleibt alles, wie es ist,
auch bei `artwork_direct` (Rückgängig über `execute` an den Eigentümer der damaligen Zielstation, z. B. Proba, mit `action = relocate`,
`getUndoOfMoveId()` und `getTargetKey()` = `station:<fromStationId>`; erst nach `handled` stellt Ordo den Status zurück). Bei `service` über den gespeicherten `previousState`/`previousHold`; die Aufgabe `returned` bzw. `moved` wird als erledigt
geschlossen („Rückgängig gemacht“). Dürfen: wer verschoben hat, und Chef.
**Grundregel für alle Ausführungen** (Verschieben, Rückgängig, „Zurück an Absender“): Liegt das Ziel in einer Station eines Fach-Plugins, fragt Ordo dieses
Plugin über `ordo.position_path.execute`; `ordo.position.moved` ist nur zur Information.
**Zurück an Absender** (solange `open` oder `started`): neue Verschiebung an `fromStationId`, ohne Regelprüfung (der Absender war ja die
Quelle), Grund freiwillig, `returnOfMoveId` gesetzt. Dürfen: wer die Zielstation bearbeiten darf.
Gibt es die Absender-Station nicht mehr (abgeschaltet), schlägt der Server die nächste passende Station desselben Arbeitsplatzes vor (5.34.11).
**Ab 1.53.6:** Nimmt die Ursprungsstation grundsätzlich nichts an (`not_accepted` bzw. `owner:not_accepted`, z. B. eine Liste von Vectura), geht die
Rückgabe trotzdem: Ordo stellt den Stand von vor der Verschiebung wieder her wie beim Rückgängig (Eigentümer mit `getUndoOfMoveId()`, Status und
Halt von davor, Aufgabe `returned` erledigt, Einfrieren endet) und legt eine neue Verschiebung mit `returnOfMoveId` und Ausführung `restore` an
(`moveIn.toStationId` = Ursprungsstation, `ordo.position.moved` mit `kind: return`). Sie lässt sich nicht rückgängig machen (`canUndo: false`).
Rechte, `open`/`started`, „versendet“ und Lieferanten-Stationen gelten weiter.

#### 5.34.7 Bestellungen statt Positionen (Buchhaltung)
Wer an Bestellungen arbeitet (Pecunia, auch künftige Stationen ohne Positionen), verschiebt die **Bestellung als Aufgabe**: `level = order`,
Aufgabe neuen Typs **`moved`** an den Ziel-Arbeitsplatz (`workspaceId`, `area` aus dem Ziel; sichtbar wie 5.13.7) mit Bezug `ordoOrderId`,
Absender und Grund. Positionen ändern sich dabei nicht. Rückgängig = Aufgabe schließen; „Zurück an Absender“ = neue Aufgabe an den Absender.
`closed`, sobald die Aufgabe erledigt ist. Statt `ordoOrderIds[]` darf der Aufrufer `orderIds[]` (Shopware-Bestellungen) schicken (Pecunias Listen
kennen nur diese, Umgebung 25.12. C); Ordo ordnet sie seiner Akte zu, Bestellungen ohne Akte stehen mit Fehler in `results` (`orderId`).
Ab 1.53.1 nehmen `POST /move-targets` und `POST /move` bei `level = order` optional **`fromStationId`** an: die Station, auf der der Benutzer steht (z. B. Pecunia „Überfällig“). Ordo übernimmt sie als Absender-Station nur, wenn sie zum (einzigen) Quell-Arbeitsplatz gehört, sonst bleibt sie leer. „Zurück an Absender“ geht an diese Station (Aufgabe `moved` mit `moveIn`); ohne alte Station an die erste Station des Absender-Arbeitsplatzes statt eines Fehlers.

#### 5.34.8 Admin-Routen (Präfix `/api/_action/ld-ordo`)
Recht **`ld_ordo.move`** „Positionen verschieben“ (neu, 5.34.9); dazu muss der Benutzer die **Quelle** bearbeiten dürfen (5.34.2: aktuelle
Station in einem seiner `edit`-Arbeitsplätze, bzw. das Bearbeiten-Recht des Stationstyps wie `mayStep`, 5.13.3). `ld_ordo_position:update`
wird **nicht** verlangt. Chef und Shop-Admin dürfen immer.
| Methode, Pfad | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /position/{positionId}/move-targets?workspaceId=` | `ld_ordo.move` (ohne Quelle: leere Liste, `movable: false`, `reason`) | – | 5.34.8a |
| `POST /move-targets` | `ld_ordo.move` | `{positionIds[] (≤ 100), workspaceId?}` oder `{ordoOrderIds[] \| orderIds[], level: "order", workspaceId?}` | wie 5.34.8a für alle zusammen: ein Ziel ist `enabled` nur, wenn es für **alle** gilt; `blockedFor` nennt, für wie viele nicht |
| `POST /move` | `ld_ordo.move` | `{positionIds[] (≤ 100) \| ordoOrderIds[] \| orderIds[] + level: "order", toStationId, reasonId?, text?, workspaceId?, confirmWarnings?}` | `{batchId, results: [{positionId \| ordoOrderId, ok, moveId?, error?, path?}]}`; 200 auch bei Teilerfolg, jede Position einzeln in eigener Transaktion |
| `POST /move/{moveId}/undo` | Verschiebender oder Chef | – | `{moveId (der Rückgängig-Eintrag), path}`; 400 `LD_ORDO__INVALID` „Der Empfänger hat schon begonnen.“ |
| `POST /move/{moveId}/return` | Bearbeiten der Zielstation | `{reasonId?, text?}` | `{moveId, path}` |
| `GET /move/reasons?workspaceId=` | `ld_ordo_position:read` | – | `{reasons: [{id, label}]}` für die Quelle |
| `GET /order/{ordoOrderId}/moves` | `ld_ordo_position:read` | – | `{moves[]}` (5.34.4, neueste zuerst) für Akte und Protokoll |
| `GET /move/setup` | `ld_ordo.setup` oder `ld_ordo.setup_view` | – | `{workspaces[] {id, name, moveToAll, moveDefaultTarget, stations[] {id, name}}, rules[], reasons[]}` |
| `POST /move/rules` | `ld_ordo.setup` | `{rules[] {fromWorkspaceId, toWorkspaceId, scope, stationIds?}, workspaces?[] {id, moveToAll?, moveDefaultTarget?}}` | 204; ersetzt alle Regeln (Raster speichert als Ganzes), Protokoll |
| `POST /move/reason` | `ld_ordo.setup` | `{id?, label {de-DE, en-GB}, active?, workspaceIds?, position?}` | `{id}` |
| `GET /station/{stationId}/relocate-preview` | `ld_ordo.setup` | – | 5.34.11 |
| `POST /station/{stationId}/relocate` | `ld_ordo.setup` | `{toStationId, reasonId?, text?, deactivate: true}` | `{moved, failed[] {positionId, error}, deactivated}` |
Fehler wie 1.: 400 `LD_ORDO__INVALID` mit Text (Ziel gesperrt mit dem Text aus 5.34.5, Grund unbekannt oder abgeschaltet, Warnung nicht bestätigt
`LD_ORDO__MOVE_WARNING`), 403 ohne Recht oder Ziel nicht erlaubt, 404.

**5.34.8a Antwort `move-targets`** (Beispiel für `ldd-move`, Admin-Design 4.20; Sepp, Produktion, Position an der Station „Mimaki A“):
```json
{
  "movable": true,
  "source": { "workspaceId": "…", "workspaceName": "Produktion", "stationId": "…", "stationName": "Mimaki A" },
  "groups": [
    { "key": "back", "label": "Zurück an",
      "targets": [
        { "stationId": "…", "name": "RIP", "workspaceId": "…", "workspaceName": "Produktion", "waiting": 4, "enabled": true },
        { "stationId": "…", "name": "Prüfen", "workspaceId": "…", "workspaceName": "Datenprüfung", "waiting": 2, "enabled": true,
          "hint": "Kommt direkt in den Eingang. Die Produktion wartet so lange." } ] },
    { "key": "same", "label": "Gleiche Arbeit, andere Maschine",
      "targets": [
        { "stationId": "…", "name": "Mimaki B", "workspaceId": "…", "workspaceName": "Produktion", "waiting": 1, "enabled": true },
        { "stationId": "…", "name": "Roland", "workspaceId": "…", "workspaceName": "Produktion", "waiting": 3, "enabled": true,
          "warning": { "code": "owner:capability", "text": "Kann kein Weiß." } } ] },
    { "key": "handover", "label": "Abgeben an",
      "targets": [
        { "stationId": "…", "name": "Kundenservice", "workspaceId": "…", "workspaceName": "Kundenservice", "waiting": 7, "enabled": true },
        { "stationId": "…", "name": "Verpackung", "workspaceId": "…", "workspaceName": "Logistik", "waiting": 5, "enabled": true,
          "warning": { "code": "owner:skips_steps", "text": "Wird übersprungen: Laminieren, Schneiden." } },
        { "stationId": "…", "name": "Fertigung", "workspaceId": "…", "workspaceName": "Produktion", "waiting": 2, "enabled": false,
          "blocked": { "code": "payment_open", "text": "Erst wenn die Zahlung geklärt ist." } } ] }
  ],
  "reasons": [ { "id": "…", "label": "Maschine belegt" }, { "id": "…", "label": "Besseres Druckergebnis" } ],
  "moveIn": null
}
```
- Gruppen: **`back`** = Stationen früherer Schritte im Weg der Position und frühere Abschnitte · **`same`** = `alternatives` des aktuellen
  Schritts (vom Eigentümer gemeldet, 5.34.10) · **`handover`** = alle übrigen erlaubten Stationen, nach Arbeitsplatz sortiert. Leere Gruppen fehlen.
- `label`/`name` in der Sprache des Benutzers; `waiting` = Zähler der Station wie in der Leiste (zu tun, 5.27), `null`, wenn unbekannt.
  Ab 1.53.6 zählt Ordo je Anfrage jede Station nur einmal (auch bei `POST /move-targets` mit vielen Positionen) und hält die Zähler je
  Benutzer bis zu 20 s; nach einer eigenen Verschiebung, einem Rückgängig oder „Zurück an Absender“ zählt Ordo für alle neu.
- **Ab 1.53.6 `hint` am Ziel der Datenprüfung** (Ausführung `artwork_direct`): „Kommt direkt an „<Station>“. Die Produktion wartet so lange.“
  bzw. „… Der Versand wartet so lange.“ (en-GB „Goes straight to “<Station>”. Production waits until then.“ / „… Shipping waits until then.“),
  nur, wenn der aktuelle Schritt der Position im Abschnitt `production` bzw. `shipping` liegt; sonst ohne `hint`. Andere Hinweise wie bisher.
- Nicht verschiebbar: `{"movable": false, "reason": {"code": "shipped", "text": "Schon versendet – nichts mehr zu verschieben."}, "groups": []}`.
- Mit offener Verschiebung an diese Station liefert `moveIn` wie 5.34.4 (für „Zurück an Absender“ und „Rückgängig“ im selben Menü).
- **Ab 1.53.3 ohne Lieferanten-Stationen:** Ziele mit Ausführung `reroute` (Station `ordo.supplier` bzw. Abschnitt `sourcing` außerhalb des
  Abschnitts der Position, 5.34.6) fehlen in allen Antworten, für jede Rolle, auf Positions- und Bestellebene (`level = order`: Typ
  `ordo.supplier` oder Abschnitt `sourcing`). Den Lieferanten wechselt man über „Lieferant wechseln“ im Menü „⋯“. `POST /move` (auch
  „Zurück an Absender“ und Verlegen) an eine solche Station lehnt Ordo weiter mit 400 `LD_ORDO__INVALID` und dem Hinweistext ab.
- **Ab 1.53.3 Feld `more` (bool) an jedem Ziel**, auch an gesperrten. `false` = direkt im Fenster, `true` = eingeklappt; `ldd-move`
  (Admin-Design) zeigt `more: true` unter „Weitere Ziele“, erreichbar bleibt alles. Direkt (`false`) sind, nur aus Daten abgeleitet:
  1. Stationen aus dem Weg der Position (`stationIds` aller Schritte, frühere und kommende);
  2. `alternatives` des aktuellen und der kommenden Schritte (dieselbe Arbeit an einer anderen Maschine);
  3. je anderem erlaubten Arbeitsplatz genau **ein Einstieg**, wenn dort keine Station aus 1./2. Ziel ist: die erste freie Station in der
     Reihenfolge des Arbeitsplatzes, sonst die erste, die Verschiebungen grundsätzlich annimmt (gesperrt nur aus einem Grund der Position,
     z. B. `payment_open`). Der Quell-Arbeitsplatz bekommt keinen Einstieg.
  Eine Station aus 1./2., die grundsätzlich nichts annimmt (`not_accepted`, auch `owner:not_accepted`), bleibt `true` und zählt nicht als
  Einstieg. Alles Übrige ist `true`. Bei `POST /move-targets` mit mehreren Positionen ist ein Ziel direkt, sobald es für eine davon direkt ist.
  Bei `level = order` gilt die Vereinigung der Wege aller Positionen der Bestellungen (ohne `alternatives`, es gibt keinen aktuellen
  Schritt), sonst je Arbeitsplatz ein Einstieg wie 3. Ältere Aufrufer, die `more` nicht kennen, zeigen weiter alle Ziele.

**Antwort `POST /move`** (zwei Positionen, eine scheitert):
```json
{ "batchId": "…", "results": [
  { "positionId": "…", "ok": true, "moveId": "…", "path": { "current": "opus:step:4712", "steps": [] } },
  { "positionId": "…", "ok": false, "error": "Erst nach der Datenfreigabe." } ] }
```
`ldd-move` zeigt danach „2 verschoben · Rückgängig“ bzw. „1 von 2 verschoben – 1 Fehler“ mit den Texten.

#### 5.34.9 Recht, Ereignisse, Lesedienst
- **`ld_ordo.move`** (zusätzliche Berechtigung von Ordo, Abhängigkeit `ld_ordo.viewer`, Entity-Rechte `ld_ordo_position:read`, `ld_ordo_move:read`,
  `ld_ordo_move:create`, `ld_ordo_move_reason:read`, `ld_ordo_event:create`, `ld_ordo_task:create`; **kein** `ld_ordo_position:update`).
  **Automatisch** (5.14.2): jede verwaltete Rolle mit mindestens einem Arbeitsplatz zum **Bearbeiten** bekommt `ld_ordo.move` als Grundrecht.
  Beim Plugin-Update übernimmt Ordo die Rechte der **verwalteten** Rollen einmal neu (wie `ld_ordo.role_expiry`, aus den gespeicherten
  `privileges`), damit die Abnahme ohne Klick läuft. Von Hand gepflegte Rollen fasst Ordo nicht an (5.14.1); dort trägt der Einrichter das Recht ein.
- **Opus-Rechte aus der Rechte-Ableitung (5.14.2, Opus 0.31 Punkt A):** Eine verwaltete Rolle, die automatisch `ld_opus.worker` bekommt, bekommt
  auch **`ld_opus.route`** („Produktionsweg anpassen“, wirkt in Opus nur an eigenen Stationen); eine verwaltete Rolle mit `ld_ordo.chef` bekommt
  **`ld_opus.route_all`**. Beide nie aus „Ansehen“; „nie automatisch“ (5.14.1) bleibt unverändert. Fehlt Opus, entfallen sie.
- **Flow-Ereignis `ordo.position.moved`** (`ScalarValuesAware`, `getValues()['move']`): `{moveId, batchId, kind: move|undo|return, undoOfMoveId, returnOfMoveId, level,
  positionId, lineItemId, orderId, fromWorkspaceId, fromStationId, toWorkspaceId, toStationId, toSection, toPlugin, reason, text, actor, eventId}`.
  Dafür gibt es keine Shopware-Mail (intern).
- **`ordo.station_access` (5.21) Version `1.1`, neue Methode** `stationsWithWorkspace(string $plugin): list<array{id, typeKey, config}>`: alle aktiven,
  nicht ausgeblendeten Stationen des Plugins, die in **mindestens einem aktiven Arbeitsplatz** liegen (Opus: Warnung `station_without_workspace`
  über `config.opusStationIds`). Fehlt die Methode (älterer Stand), entfällt nur die Warnung.
- **Lesedienst `ordo.move_info`** (Dienst-ID, lose wie 5.31): `forPositions(array $positionIds): array` → `{<positionId>: {moveIn|null, frozen: bool}}`,
  `forLineItems(array $lineItemIds): array` → `{<lineItemId>: {positionId, moveIn|null, frozen: bool}}` (Bestellpositionen ohne Ordo-Position fehlen) und
  `forStation(string $ordoStationId): array` → offene Verschiebungen an diese Station. Fehlt ein Eintrag, gibt es kein Kennzeichen.
  **Ab 1.53.6** tragen `forPositions(array $positionIds, ?Context $context = null)` und `forLineItems(…, ?Context $context = null)` je Position
  zusätzlich **`canMove`** (bool): darf der Benutzer aus `$context` die Position verschieben, gleiche Regel wie `canMove` in
  `GET /order/{id}/actions` (1.53.5: Recht `ld_ordo.move` und eine Quelle, d. h. die Position liegt an einer Station eines Arbeitsplatzes, den er
  bearbeiten darf; Chef/Shop-Admin immer). Ohne `$context` bzw. ohne Admin-Benutzer (Automatik, Integration ohne Admin) `false`. Ein Aufruf für
  alle Positionen; Ordo lädt je Bestellung einen Weg (nicht je Position), Chef und Benutzer ohne Recht bzw. ohne bearbeitbaren Arbeitsplatz ganz
  ohne Weg. Proba, Opus und Vectura blenden „Verschieben“ damit aus.
- `ordo.position.state_changed` bekommt optional `moveId` und `customerFrozen`; eingefroren kommt es ohne Flow-Builder-Schnittstelle (5.34.14).

#### 5.34.10 Was die Partner liefern (möglichst über die vorhandenen Ereignisse)
**Erweiterung von `ordo.position_path.collect` (5.13.2), nur ergänzt:**
| Neu | Bedeutung |
|---|---|
| Schritt-Feld `alternatives` | Liste von Ordo-Stations-IDs, die **dieselbe Arbeit** machen (Opus: aktive Stationen desselben Prozesses). Gruppe `same`, kein „Weg verlassen“ |
| `blockTarget(string $positionId, string $stationId, string $code, string $text)` | Sperre aus Fachsicht (`owner:<code>`), allgemeine Schnittstelle; nie für Stationen derselben Arbeit. Jedes Plugin meldet für Stationen seiner eigenen Typen, auch Proba (Proba 25.12. g) |
| `warnTarget(string $positionId, string $stationId, string $code, string $text)` | Warnung (gilt wie `blockTarget` für alle Plugins), wählbar nach Bestätigung, z. B. Fähigkeiten passen nicht |
| `setStationSection(string $stationId, string $section)` | Abschnitt **je Station** (Benutzer 25.12., offener Punkt c): z. B. Opus meldet die Station mit seinem Kennzeichen `shipping` als `shipping` (nie nach Kürzel), die übrigen `opus.station` bleiben bei der Vorgabe des Typs (`production`). Ohne Meldung gilt `section` aus `addType`; Ordo nutzt den Wert auch für `move-targets`, `relocate-preview` und die Sicherungen |
`getStations(string $typeKey)` liefert ab 1.52 zusätzlich `section` (Stand nach den Meldungen).

**Erweiterung von `ordo.position_path.execute` (5.13.4), nur ergänzt:** neue Aktion **`relocate`** (an den Eigentümer der **Zielstation**) und
neue Lesemethoden `getTargetStation()` `{id, typeKey, plugin, name, config, section, workspaceName}`, `getFromStation()` (gleiche Form oder `null`; `workspaceName` ab 1.53.1 = Arbeitsplatz, aus dem bzw. in den verschoben wird, sonst `null`). `getReason()` ist bei `move`/`relocate` aus einer Verschiebung ab 1.53.1 nur „<Grund> – <Text>“ (leer ohne beides), nicht der Protokollsatz „Verschoben an … von …“,
`getMoveId()` und `getUndoOfMoveId()` (gesetzt beim Rückgängig, 5.34.6; der Eigentümer merkt sich je `moveId` den Weg davor). Für `move`/`back` im selben Abschnitt kommt `getTargetStation()` ebenfalls mit. Antwort wie bisher `handled()`/`fail()`.

**Erweiterung von `ordo.station_types.collect` (5.12.2):** `addType` mit optional `section` (Vorgabe-Abschnitt der Stationen dieses Typs, je Station
überschreibbar mit `setStationSection`; ohne beides nur über den Weg) und `acceptsMove` (bool, Vorgabe `true` für Typen mit `kind = flow`, `false` für `overview`; ein Plugin darf auch einen `flow`-Typ mit `false`
anmelden, z. B. Proba „wartet auf Kunde“ und „Freigabe“). Neue Methode
**`addMoveLists(['plugin' => …, 'typeKeys' => ['list:<route>/<eintrag>', …]])`** (ab 1.53.1): Listen des eigenen Plugins, die verschobene Positionen annehmen (z. B. Proba „Eingang“ und „Prüfung“); alle anderen Listen fremder Plugins sind `not_accepted`, Ordos eigene Listen nehmen an. Neue Methode
**`addRelocator(['typeKey' => …])`**: der Typ kann beim Abschalten seine wartende Arbeit selbst verlegen (5.34.11). Neue Methode
**`addStartEvents(['plugin' => …, 'events' => [Namen]])`**: Ereignisse, die „begonnen“ bedeuten (5.34.4). Neue Methode
**`addCustomerEvents(['plugin' => …, 'events' => [Namen]])`**: Ereignisse, bei denen der Kunde etwas tun muss oder selbst gehandelt hat; sie beenden das
Einfrieren (5.34.14), z. B. Proba: Rückfrage an den Kunden, Datenanforderung, neue Freigabe-Aufforderung, Freigabe durch den Kunden, neuer Upload,
Wunsch nach Datentausch.
**Was Ordo aus diesen Ereignissen liest** (tolerant wie der Statuskatalog, fehlt etwas, zählt das Ereignis nicht): aus `getValues()` (sonst
`getPayload()`), oberste Ebene oder unter dem Plugin-Schlüssel (z. B. `values['proba']`), die Position über `positionId`, sonst `lineItemId`
(Ordo ordnet sie seiner Position zu); dazu `actor` und `moveId`/`eventId`. **Automatische Einträge** (`actor` mit `type = system` bzw. `'system'`,
Automatik) setzen nie `started`.

| Plugin | Liefert | Ohne das |
|---|---|---|
| **Opus** (0.31) | `alternatives` je Schritt aus dem Prozess der Station; `warnTarget` aus den Fähigkeiten und beim Sprung in einen späteren Abschnitt (übersprungene Schritte); `execute` `move` mit `station:<id>` auch zu Stationen anderer Prozesse **im Job** (bisher schon) und `relocate` **in** Opus-Stationen (früherer Abschnitt: Job an dieser Station fortsetzen bzw. Schritt einfügen; späterer: offene Schritte `skipped`, oder `fail` mit Text); auf `ordo.position.state_changed` mit `to = artwork_check` und `moveId` den Job wie bei `on_hold` blockieren (Kennung „von Ordo angehalten“), Neustart wie bisher über `afterArtworkRequest`; Hörer auf `ordo.position.state_changed` nutzt nur Namen und `getValues()` (5.34.14); `addType` `section: production` und `setStationSection(…, 'shipping')` für Verpackung/Versand; `addRelocator` für `opus.station` (verlegt wartende Arbeitsgänge beim Abschalten einer Station); `addStartEvents` (`opus.step.started`, `.finished`, `.blocked`, `.skipped`, `.problem_reported`); Rückgängig über `getUndoOfMoveId()`; `opus.step.ready` an anderer Station wie bisher | Gruppe `same` leer, keine Warnungen aus Fachsicht; Ziele in Opus nur innerhalb des Jobs |
| **Proba** | `ordo.position_path.execute` mit `relocate` in eigene Stationen beantworten (Position in den Eingang legen, mit Absender und Grund, wie „Anfragen von außen“, aber schon angenommen; `handled` bzw. `fail`), ebenso `move` zwischen eigenen Stationen und Rückgängig mit `getUndoOfMoveId()`; `ordo.position.moved` nur zur Information; `addStartEvents` und `addCustomerEvents`; `blockTarget`/`warnTarget` für eigene Stationen; `acceptsMove: false` für „wartet auf Kunde“ und „Freigabe“; ob eine erteilte Kundenfreigabe zurückgenommen wird, entscheidet nur Proba; solange `frozen`, keine automatische Kundenmail und keine neue Freigabe-Aufforderung ohne ausdrücklichen Auslöser eines Mitarbeiters (5.34.14); `addType` `section: artwork` für eigene Typen | Position steht bei Ordo in `artwork_check`, Probas Eingang zeigt sie nicht |
| **Vectura** | optional: `addType` `section: shipping`, `acceptsMove` und `relocate` für eigene Stationen (z. B. „Paketschein“) | Vectura-Stationen sind `not_accepted`; Logistik bekommt Arbeit über Opus' Verpackungs-Stationen |
| **Pecunia** | nichts am Server; im Browser `ldd-move` mit `level: order` | – |
| **Admin-Design** (4.20) | `ldd-move` liest 5.34.8a, sendet `POST /move`, zeigt Rückgängig und „Zurück an Absender“, Kennzeichen aus `moveIn` | – |

#### 5.34.11 Station abschalten, auf der noch Arbeit liegt
`POST /station/{id}/deactivate` (5.12.3) antwortet weiter mit 400, solange die Station nicht leer ist (ab 1.53.2 nicht für Listen, s. 5.12.3; der Dialog fragt dort nur nach), außer die Liste ist der aktuelle Schritt von Positionen, die sonst keine aktive Station mit Arbeitsplatz zeigt (400, nie verwaiste Positionen). Dasselbe gilt für `relocate` mit `deactivate: true`: Eine Liste geht danach nur aus, wenn nichts verwaist; sonst bleibt sie aktiv (`deactivated: false`, Eintrag in `failed` mit `positionId: null` und dem Text). Ziele in `relocate-preview` und `relocate` sind ab 1.53.2 nur aktive Stationen, deren Typ annimmt (`acceptsMove`, keine Übersicht), mit bekanntem Abschnitt und in mindestens einem aktiven Arbeitsplatz; andere Ziele lehnt `relocate` mit 400 ab. Neu im Dialog „Station abschalten“:
- **`GET /station/{id}/relocate-preview`** → `{count, items[] {positionId, positionNumber, label}, suggestion: {stationId, name} | null, targets[]}`.
  `count` zählt Ordo für eigene Typen selbst; für fremde Typen fragt Ordo den Eigentümer (bestehendes `StationCountsCollectEvent`). Vorschlag =
  nächste passende Station: zuerst `alternatives` (dieselbe Arbeit), sonst eine andere Station desselben Typs in denselben Arbeitsplätzen, sonst `null`.
- **`POST /station/{id}/relocate`** verlegt alles nach `toStationId` und schaltet bei `deactivate: true` ab, wenn danach nichts mehr liegt.
  - Typ **mit** Relocator (`addRelocator`): Ordo schickt **nur** das Server-Ereignis **`ordo.station.relocate`** (nur der Name; `getStation()`,
    `getTargetStation()`, `getReason()`, `getActor()`, `handled(int $moved, array $failed = [])`), der Eigentümer verlegt seine wartende Arbeit
    selbst (Opus: wie „gesammelt verlegen“). Ordo verschiebt dann **nicht** zusätzlich je Position; die Positionen folgen über den Weg, offene
    Verschiebungen dorthin schließen sich (5.34.4).
  - Typ **ohne** Relocator: Verschiebung je Position (Grund Vorgabe „Station abgeschaltet“, `level = position`, Sicherungen gelten).
- Was nicht verlegt werden kann, steht in `failed` mit Text; die Station bleibt dann aktiv. **Nie verwaiste Positionen.**
- Alte Protokolleinträge und `ld_ordo_move` behalten den Namen der Station.
- Löscht der Einrichter einen Arbeitsplatz, verschwinden seine Regeln (Fremdschlüssel); offene `moveIn` an seine Stationen bleiben lesbar.

#### 5.34.12 Einrichtung (Reiter „Verschieben“ in `/ordo-einrichtung/verschieben`)
Raster „Von × Nach“ (Zeilen und Spalten = aktive Arbeitsplätze in ihrer Reihenfolge): je Zelle „–“, „alle Stationen“, „nur erste Station des Wegs“
oder „ausgewählte Stationen …“; Diagonale fest „eigene Stationen“. Je Zeile die Häkchen „darf zu allen“ (`moveToAll`) und je Spalte
„Vorgabe für neue Arbeitsplätze“ (`moveDefaultTarget`). Darunter die Liste der Gründe (Name de/en, aktiv, Text Pflicht, nur für …). Speichern mit
Warnung, wenn ein Arbeitsplatz danach nirgends hin verschieben darf außer zu sich selbst. Mit `ld_ordo.setup_view` nur lesend (5.29).

#### 5.34.14 Der Kunde merkt nichts: Kundenstand einfrieren (Benutzer 25.12.)
Verschieben ist intern. Kundentext, Statusanzeige, Kundenkonto, Portal und Mails bleiben gleich, auch wenn Ordo intern `on_hold` oder
`artwork_check` setzt oder Opus den Job auf den ersten Schritt zurücksetzt.

**Einfrieren:** Setzt eine Verschiebung den Ordo-Status zurück oder hält die Position an (Fälle `artwork`, `service`, früherer Abschnitt in 5.34.6),
merkt sich Ordo den Kundenstand **vor** der ersten solchen Verschiebung im neuen Feld `ld_ordo_position.customerFreeze` (nur lesen, JSON oder
`null`): `{state, customerStageId, customerStageSetAt, changedAt, moveId, at}`. Weitere Verschiebungen, solange eingefroren, ändern ihn nicht.
Verschiebungen im selben Abschnitt (andere Maschine) und nach vorn ändern den Kundenstand ohnehin nicht und frieren nichts ein.

**Solange eingefroren:**
| Stelle | Verhalten |
|---|---|
| Store-API Auftragsstand (Kundenkonto, `store-api.yaml`) und alles, was ihn liest (Partnerportal, Lesedienste mit Kundensicht) | `state`, `changedAt` und `customerStage` kommen aus `customerFreeze`; die Store-API-Version bleibt (keine neuen Felder für den Kunden) |
| Kundensichtbare Stände (`customerStage`, KONZEPT E25, Stand-Katalog 5.x) | Neue Stände aus Ereignissen (z. B. „Druckdaten werden geprüft“ aus Proba, Neustart in Opus) werden intern protokolliert, aber nicht als Kundenstand gesetzt |
| Ereignis `ordo.position.state_changed` (Flow Builder, Grundlage kundenseitiger Mails; Opus und Proba hören auf den Namen) | Für Statuswechsel aus einer Verschiebung, dem Aufheben ihres Halts und alle Wechsel, solange eingefroren, verschickt Ordo es unter **demselben Namen mit denselben `getValues()`**, aber als einfaches Ereignis **ohne** Flow-Builder-Schnittstelle (`FlowEventAware`): Shopware startet keinen Flow, also keine Mail; Opus und Proba bekommen es wie immer, zusätzlich mit `moveId` und `customerFrozen: true`. **Pflicht für Hörer:** nur den Namen und `getValues()` nutzen, nicht auf `FlowEventAware` prüfen |
| Shopware-Bestellstatus (5.13.11) | Ordo rechnet ihn mit dem eingefrorenen Status; er geht ohnehin nie rückwärts. Kein Wechsel, keine Shopware-Mail |
| Lieferstatus, Zahlung, Belege | unberührt (Verschieben ändert sie nicht) |
| Kundenmails der Fach-Plugins | **Proba** schickt für eine eingefrorene Position keine automatische Kundenmail und keine neue Freigabe-Aufforderung, solange ein Mitarbeiter das nicht ausdrücklich auslöst (neue Daten oder neue Freigabe nötig: dann endet das Einfrieren, s. u.); Proba liest das über `ordo.move_info` (`frozen`) bzw. `customerFrozen` im Ereignis. Opus und Vectura schicken in diesem Ablauf keine Kundenmails |

**Ende des Einfrierens** (Ordo setzt `customerFreeze = null`, danach gilt wieder der echte Stand):
- die Position erreicht auf dem Regelweg wieder den eingefrorenen Status oder einen späteren (z. B. nach erneuter Freigabe wieder `released` bzw.
  `in_production`); der Kundenstand springt damit nie rückwärts. Ein Kundenstand, der in der Zwischenzeit regulär weiter wäre, wird erst dann gezeigt;
- der Kunde muss wirklich etwas tun oder handelt selbst: ein Plugin meldet ein Ereignis aus `addCustomerEvents` (5.34.10), z. B. Proba fragt beim
  Kunden nach (`proba.artwork.question`), fordert neue Daten oder eine neue Freigabe an, oder der Kunde gibt frei, lädt neu hoch oder wünscht einen
  Datentausch. **Eine Nachricht des Kundenservice an den Kunden beendet das Einfrieren nicht** (Benutzer 25.12.): Der
  Stand bleibt gleich, der Service schreibt gezielt;
- Storno, Versand oder Abschluss der Position.
**Interne Vorgänge beenden das Einfrieren nie** (ab 1.53.1, Umgebung 25.12.): auch nicht „Lieferant wechseln“ an einer durch eine Verschiebung angehaltenen Position. Der Wechsel löst den Halt als Teil der Verschiebung (Stand davor, ohne Flow); fällt die Position dabei auf einen früheren Stand (z. B. Kunde sieht „In Produktion“, Rückgabe „Material fehlt“, Wechsel an einen Lieferanten → `released`), sieht der Kunde weiter den eingefrorenen Stand, bis er regulär wieder erreicht oder überschritten ist, der Kunde etwas tun muss, oder bei Storno, Versand, Abschluss.

Das Ende protokolliert Ordo (`customer_freeze_ended`, Grund). Im Arbeitsplatz zeigt die Akte bei eingefrorenen Positionen „Kunde sieht: <Stand>“.

#### 5.34.13 Abnahme (Bauplan §7, Ordo-Teil)
- Sepp (Produktion) verschiebt eine Position mit Grund an den Kundenservice; Heiner sieht „von Produktion, Sepp: Material fehlt“ und schickt
  sie mit „Zurück an Absender“ zurück oder verschiebt sie an ein anderes erlaubtes Ziel (der Halt aus der Verschiebung löst sich dabei). Ohne Grund
  geht es auch („von Produktion, Sepp“).
- Der Kunde merkt von keiner Verschiebung etwas: gleicher Stand im Kundenkonto und Portal, keine Mail (5.34.14).
- Liegt der Auftrag an Maschine A (aktueller Schritt dort, wartet noch), verschiebt Sepp ihn auf Maschine B desselben Prozesses (Gruppe `same`,
  kein „Weg verlassen“; Opus gibt demselben Schritt die neue Station). Den Weg am RIP planen ist Opus' Produktionsweg (Opus 0.31), nicht Verschieben.
- Sepp bekommt die Buchhaltung nicht angeboten; `POST /move` dorthin → 403.
- Neue Teststation anlegen und in einen Arbeitsplatz legen: ohne Codeänderung Ziel. Teststation mit Arbeit abschalten: Verlegen wird angeboten,
  nichts verwaist.
- Unbezahlte Position bzw. Position ohne Datenfreigabe: Ziele in Produktion und Logistik grau mit Grund, `POST /move` → 400 mit demselben Text.
- Verschieben in die Datenprüfung: Position ohne Annahme in Probas Eingang, Opus-Job angehalten; nach erneuter Freigabe Neustart am ersten Schritt.

#### 5.34.15 Werkzeugkasten: ein Knopf an fester Stelle, „Zu mir holen“, „Zurückgeben“ (ab 1.53.7, Benutzer 25.12.)
Wortlaut Benutzer: Knopf „an jeder Station, wo es um die Position geht … für jeden Mitarbeiter an gleicher Stelle“; Zurückholen „Ja, mit Hinweis“.
Feste Wörter: `fragenkatalog/BEGRIFFE-VERSCHIEBEN.md` (Weiter an … · Verschieben · Zurückgeben · Zu mir holen · Rückgängig; Lieferant wechseln).
Nur Texte ändern sich; Schlüssel, Routen, Fehlercodes und Rechte bleiben (`back`, `reroute`, `/move/{moveId}/return` …).

**Kasten (Admin-Design):** Platz 1 „Weiter an …“, Platz 2 `moveButton`, Platz 3 `returnButton`, danach „…“. Plätze sind fest; was gerade nicht
geht, ist grau mit `reason` im Tooltip und rückt nicht nach. Keine dieser Funktionen zusätzlich im Menü „…“.

**`moveButton`** (je Position): `{mode, text, reason}`
| `mode` | wann | `text` (de / en) |
|---|---|---|
| `move` | Position liegt an einer Station eines Arbeitsplatzes, den der Benutzer bearbeitet (Quelle nach 5.34.2), oder Chef | „Verschieben“ / „Move“ |
| `fetch` | liegt woanders, ein eigener Arbeitsplatz darf sie holen (`fetchScope` unten) | „Zu mir holen“ / „Bring to me“ |
| `none` | beides nicht erlaubt | „Verschieben“ / „Move“, grau |
`reason` (übersetzt, nur bei `none`, sonst null), z. B. „Liegt gerade bei Produktion, Druck Mimaki A. Verschieben kann nur, wer dort arbeitet.“,
„Schon versendet. Ändern geht nur über eine Reklamation.“, „Abgeschlossen.“, „Dir fehlt das Recht zum Verschieben.“
`canMove` (1.53.5/1.53.6) bleibt unverändert für ältere Oberflächen (alte Regel: nur eigene Quelle bzw. Chef; `fetch` zählt dort nicht).

**`returnButton`** (je Position): `{enabled, text, reason, target}`; `text` „Zurückgeben“ / „Return“.
`target` = `{stationId, stationName, workspaceName, via}` oder null: die Station, von der die Position kam.
- `via: 'move'`: offene Verschiebung an diese Station (`moveIn`) → wie „Zurück an Absender“ (5.34.8, `POST /move/{moveId}/return`).
- `via: 'path'`: sonst der letzte erledigte Schritt im Weg (dessen Station, bei mehreren die zuletzt benutzte) → wie Verschieben dorthin.
`enabled` nur, wenn der Benutzer die Position bewegen darf (`moveButton.mode = move`) und es ein Ziel gibt; sonst grau mit `reason`
(„Kam nicht von einer anderen Station.“, „Schon versendet. …“). Grund freiwillig, wie bei jedem Verschieben.
Ausführen: **`POST /position/{id}/return`** `{reasonId?, text?, confirm?}` (`ld_ordo.move`) → wie `POST /move` (gleiche Antwort, Warnungen
`LD_ORDO__MOVE_WARNING`, Rückgängig); der Server wählt das Ziel selbst nach obiger Regel.

**Wo die Felder stehen** (eine Berechnung je Anfrage für alle Positionen, keine Abfrage je Zeile):
- `GET /order/{ordoOrderId}/actions`: `positions[id].moveButton`, `positions[id].returnButton`.
- `ordo.move_info` `forPositions`/`forLineItems` (mit `$context`): `moveButton`, `returnButton` je Position (ohne Benutzer: `mode none`).
- Ordos Listen, die Positionen zeigen (Stationsliste, Arbeitsplatz-Karten, Aufgaben mit Position): dieselben Felder je Zeile.

**Holen (`fetch`)**
- Neues Feld am Arbeitsplatz **`fetchScope`**: `none` („nein“) · `visited` („nur, was schon bei uns war“) · `any` („von jeder Station“).
  In `GET /move/setup` je Arbeitsplatz und in der Einrichtung (Reiter „Verschieben“) änderbar, mit Hilfetext und Beispiel.
  Vorgabe (Migration, erkannt an den Stationstypen wie 5.34.2): Kundenservice und Chef `any`, alle anderen `visited`.
- `visited`: Die Position lag schon einmal an einer Station dieses Arbeitsplatzes (erledigter Schritt im Weg oder Verschiebung von dort, Protokoll).
- `GET /position/{id}/move-targets` liefert bei `fetch` zusätzlich `mode: 'fetch'` und nur die **eigenen** Stationen des holenden Arbeitsplatzes
  als Ziele (mit `more` wie 5.34.8a). `POST /move` prüft dieselbe Regel am Server (403 sonst).
- Ausführung wie Verschieben (5.34.6): Halt an der Quelle (`holdByMoveId`), Opus-Job angehalten, Kundenstand eingefroren (5.34.14),
  Rückgängig und „Zurückgeben“ wie sonst, Protokoll. Die Verschiebung trägt `kind: 'fetch'`.
- Wird an der Quelle schon gearbeitet (Opus-Schritt begonnen, Prüfung in Arbeit): vorher `LD_ORDO__MOVE_WARNING` mit
  „Daran wird gerade gearbeitet: <Station>, <Person>. Trotzdem zu dir holen?“ (Person, wenn bekannt), dann `confirm: true`.
- Gesperrt (`mode none`): versendet, abgeschlossen, offene Datenanfrage beim Kunden, Lieferanten-Station (dort „Lieferant wechseln“).
- Wer vorher daran war, sieht es: Ereignis `ordo.move.*` mit `kind: 'fetch'`, `byUserName`, `fromStationId`, Grund; Opus zeigt es am angehaltenen
  Schritt, `ordo.move_info` liefert dafür je Position `moveOut` = `{moveId, kind, byUserName, workspaceName, toStationName, reason, at}` der
  letzten offenen Verschiebung weg von ihrer bisherigen Station.

### 5.35 „Abweichung von der Bestellung“ (ab 1.53, Entwurf 2026-12-25, Benutzer 25.12., Bauplan §3 „Abweichung von der Bestellung“)
**Worum es geht:** Passt die Produktion den Weg an und weicht dabei von der Bestellung ab (z. B. Laminat glänzend statt matt), meldet Opus das.
**Der Auftrag läuft weiter**, es hält nichts an. Der Kundenservice bekommt einen Hinweis und entscheidet:
| `decision` | Bedeutung | Kunde sieht |
|---|---|---|
| `notice` (**Vorgabe**, gilt auch ohne Entscheidung) | Hinweis auf Rechnung und Lieferschein | Hinweistext auf Rechnung und Lieferschein (Pecunia) |
| `surcharge` | Nachberechnung über die vorhandene Funktion (5.17.4), vorbelegt mit Position und Text | die Nachberechnungsposition (ihre Bezeichnung trägt den Text); den Hinweis zusätzlich nur, wenn die Bezeichnung geändert wurde und den Text nicht mehr enthält |
| `silent` | stillschweigend | nichts; nur intern in Akte und Protokoll |
Preis und Rechnung ändern sich nur über `surcharge` (also nur von Hand, mit Absprache, wie 5.17.4). **Nur ergänzt.** Migrationen ab 1795004850.

#### 5.35.1 Meldung von Opus: `opus.order.deviation_changed` (Opus 0.31 §5a, Stand 0711418)
Ordo übernimmt das Ereignis von Opus unverändert (nur der Name, `getValues()` wie alle `opus.*`-Ereignisse). Es kommt nach dem Commit, nur wenn sich
der Stand eines Jobs ändert, mit `jobId`, `orderId`, `lineItemId`, `actor`, `eventId` und
`deviation {items[] {key, label {de-DE, en-GB}, ordered {de-DE, en-GB}, changed {de-DE, en-GB}, by, at}, clearedKeys[], revision}`.
- `items` ist immer der **volle** Stand des Jobs. Geänderte Werte, weggelassene und zusätzliche Schritte kommen in derselben Form, mit fertigem Text
  für Bestellt und Geändert (z. B. „Laminat“: „3J Laminat matt“ → „entfällt“; „Schneiden“: „bestellt“ → „entfällt“; „Laminat“: „nicht bestellt“ → „3J Laminat matt“).
- **Schlüssel** einer Abweichung ist `jobId` + `key`. Ordo speichert `key` nur als Kennung und wertet ihn nie aus (kein eigenes `kind`).
- Ein `key` in `clearedKeys` oder einer, der im vollen Stand fehlt, ist hinfällig (`state = withdrawn`; offene Aufgabe erledigt, beim Kunden erscheint nichts mehr).
- **Reihenfolge:** `revision` je Job. Ein Ereignis mit kleinerer oder gleicher `revision` als die zuletzt verarbeitete ändert nichts (vertauschte oder doppelte
  Ereignisse; dieselbe `eventId` ohnehin nicht). Verlorene Ereignisse heilt das nächste, weil es den vollen Stand trägt; zum Nachlesen gibt es
  `orderDeviations` in Opus' `JobStatusProvider`.
- Was als Abweichung gilt, entscheidet nur Opus (zum Start Material und Laminat, je Einstellungsart umstellbar).

#### 5.35.2 Entity `ld_ordo_deviation` (DAL lesen mit `ld_ordo_order:read`; schreibt nur der Kern)
| Feld | Inhalt |
|---|---|
| `id`, `sourcePlugin` (`opus`), `jobId`, `sourceKey` (= `key`, eindeutig mit `jobId`), `revision` | Kennung; `revision` = zuletzt verarbeitete des Jobs |
| `ordoOrderId`, `orderId`, `positionId`, `lineItemId` | |
| `label`, `ordered`, `changed` (je JSON `{de-DE, en-GB}`), `reportedBy`, `reportedAt` | wie gemeldet (`by`, `at`) |
| `customerText` | Hinweistext für Rechnung und Lieferschein. Vorgabe bildet Ordo nur aus den gemeldeten Texten in der Sprache der Bestellung: „<label>: <ordered> → <changed>“, z. B. „Laminat: 3J Laminat matt → entfällt“; änderbar (≤ 500 Zeichen) |
| `decision` | `null` (noch nicht entschieden, wirkt wie `notice`), `notice`, `surcharge`, `silent` |
| `chargeId` | bei `surcharge` die Nachberechnung (5.17.4) |
| `state` | `open` (gemeldet oder geändert, nicht entschieden), `decided`, `withdrawn` |
| `decidedBy`, `decidedAt`, `reason` | `reason` = interne Notiz zur Entscheidung (nie beim Kunden) |

**Geänderter Ist-Wert nach der Entscheidung** (`changed` anders als gespeichert): Die Entscheidung gilt nicht mehr. `decision` wird `null`
(wirkt wie Hinweis), `state = open`, `customerText` wird neu vorbelegt (außer der Kundenservice hatte ihn von Hand geändert: dann bleibt er und
die Aufgabe nennt den neuen Wert), neue Aufgabe `deviation`. **Ausnahme `surcharge`:** Sie bleibt bestehen (die Nachberechnung ist gebucht); der
Kundenservice bekommt eine neue Aufgabe „Wert geändert – vorhandene Nachberechnung <Bezeichnung> prüfen“. Protokoll `deviation_changed`.

#### 5.35.3 Ablauf, Routen, Aufgabe
- Bei einer Meldung legt Ordo die Abweichung an, schreibt das Protokoll (`deviation_reported`) und legt die Aufgabe **`deviation`** an (Bereich `service`;
  Arbeitsplatz: der mit Station `list:ld.ordo.workspace/service`, sonst Bereich; Chef sichtbar) „Abweichung von der Bestellung: <Text> – Hinweis, Nachberechnung
  oder stillschweigend?“. Die Position bekommt in Listen und Akte ein Kennzeichen „Abweichung“ (Feld `deviation` an `GET /station/{id}/positions` und am Weg, 5.13.2).
| Route | Recht | Anfrage | Antwort |
|---|---|---|---|
| `GET /order/{ordoOrderId}/deviations` | `ld_ordo_order:read` | – | `{deviations[]}` (5.35.2, ohne `withdrawn` nur mit `?all=1`) |
| `POST /deviation/{id}/decide` | `ld_ordo.service` oder `ld_ordo.editor` (Chef immer) | `{decision: notice\|silent, customerText?, reason?}` | `{deviation}`; Aufgabe erledigt, Protokoll `deviation_decided`. `surcharge` geht hier nicht (400 „Bitte über ‚Nachberechnen‘“) |
| `POST /order/{ordoOrderId}/charge` (5.17.4, erweitert) | `ld_ordo.charge` | zusätzlich optional `deviationId` | wie bisher; bei `charged` setzt Ordo die Abweichung auf `surcharge` mit `chargeId`. Bei `invoice_exists`/`already_paid` bleibt sie unverändert |
Die Akte (`lo-order-panel`) zeigt die Abweichungen der Position mit den drei Knöpfen; „Nachberechnen“ öffnet den vorhandenen Dialog vorbelegt
(`kind: deviation`, `label` = `customerText`, `lineItemId`, `deviationId`). Eine Entscheidung lässt sich ändern, solange keine Rechnung existiert
(`surcharge` nur zurück über eine Gutschrift, wie jede Nachberechnung).
- Flow-Ereignis **`ordo.order_deviation.decided`** (`getValues()['deviation']`: `{deviationId, orderId, lineItemId, decision, customerText, actor, eventId}`),
  ohne Kundenmail.

#### 5.35.4 Lesedienst für Pecunia `ordo.deviation_info` (Dienst-ID, lose wie 5.31)
`forOrder(string $orderId): array` → Liste `{deviationId, lineItemId, positionNumber, customerText, decision, chargeId}` der Hinweise, die **gedruckt
werden sollen**, in der Reihenfolge der Positionen: alle nicht zurückgezogenen Abweichungen mit `decision` `null` oder `notice`, dazu `surcharge` nur,
wenn die Bezeichnung der Nachberechnung `customerText` nicht mehr enthält (sonst stünde der Text doppelt da). Ohne `silent`. Pecunia druckt `customerText` als
Hinweis auf **Rechnung und Lieferschein** (Stelle und Gestaltung bestimmt Pecunia; Umgebung 25.12. A). Das Auftragsblatt (Proba) entsteht schon bei der
Bestellung, vor jeder Abweichung; Zahlungsaufforderung, Gutschrift und Storno bekommen keinen Hinweis. **`lineItemId`** ist die Bestellposition auf
**oberster Ebene**, wie sie auf der Rechnung steht, nie eine Kindposition (Umgebung 25.12. B). Findet Pecunia sie auf dem Beleg nicht, druckt es den
Hinweis in einem Block „Hinweise zur Ausführung“ unter den Positionen. Belege, die schon erzeugt sind, ändern sich nicht;
Ordo zeigt dann in der Akte „Rechnung schon erstellt – Hinweis erscheint erst auf einer neuen Rechnung“.
Fehlt der Dienst bei Pecunia (älterer Stand), erscheint kein Hinweis; das ist kein Fehler.

#### 5.35.5 Was die Partner liefern
| Plugin | Liefert |
|---|---|
| **Opus** (0.31, Stand 0711418) | `opus.order.deviation_changed` mit vollem Stand, `clearedKeys` und `revision` (5.35.1); `orderDeviations` im `JobStatusProvider` zum Nachlesen |
| **Pecunia** | liest `ordo.deviation_info` beim Erzeugen von Rechnung und Lieferschein und druckt `customerText` bei der Position bzw. im Block „Hinweise zur Ausführung“ |
| **Admin-Design** | nichts Neues (Kennzeichen über das vorhandene Chip-Muster) |
