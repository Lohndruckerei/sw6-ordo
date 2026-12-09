# Ordo – Konzept

Ordo ist der **Auftragsworkflow und Leitstand** der Lohndruckerei. Jeder Kundenauftrag läuft von der
Annahme bis ins Archiv durch Ordo. Mitarbeiter arbeiten in einer schlanken Vollbild-Oberfläche in der
Shopware-Administration und sehen nur den Bereich, den ihre Rolle braucht.

Stand: 2026-11-12 · Status: Konzept, Gerüst angelegt · Fragen und Entscheidungen: Abschnitt 11

---

## 1. Ziele

1. **Ein Ort für jeden Auftrag:** Status, Daten, Lieferant oder Produktion, Zahlung, Versand,
   Kommunikation und Dokumente auf einen Blick.
2. **Automatisch, wo möglich, und von Hand, wo nötig:** Regeln entscheiden vor (Lieferant, interne
   Produktion, Termin); jeder Schritt lässt sich von einem Mitarbeiter übersteuern, und die Übersteuerung
   wird protokolliert.
3. **Einfach zu bedienen:** jede Rolle hat einen eigenen Arbeitsplatz mit Aufgabenliste („Was ist als
   Nächstes zu tun?“), großen Schaltflächen, Ampeln nach Termin und Hilfetext an jedem Feld.
4. **Nichts doppelt:** Shopware, Mensura, LieferLotse und Vectura erledigen, was sie schon können.
   Ordo steuert und verbindet (Abschnitt 3).
5. **Nachvollziehbar:** Jede Statusänderung, Mail, Freigabe und Preisänderung steht in der Auftragsakte
   (Zeitpunkt, Benutzer bzw. „Automatik“, Grund).

## 2. Plugin-Familie und Aufgabenteilung

```
                         Shopware 6.7 (Bestellung, Zahlung, Lieferung, Dokumente, Flow/Rule Builder, Rollen)
                                                      ▲
  ┌──────────────┬──────────────────┬─────────────────┼──────────────────┬──────────────────┐
  │ LdMensura    │ LdLieferLotse    │ LdOrdo          │ LdProba          │ LdOpus            │ LdVectura
  │ Konfiguration│ Lieferanten,     │ Workflow,       │ Druckdaten:      │ interne           │ Versand,
  │ EK/VK,       │ Bestelldateien,  │ Leitstand,      │ Upload, Preflight│ Produktion:       │ Sendungen,
  │ Lieferanten- │ Transporte       │ Arbeitsplätze   │ Korrekturabzug,  │ Stationen,        │ Labels,
  │ vorschlag    │ (FTP/SFTP/Mail)  │ Rollen, Archiv  │ Kundenfreigabe   │ Routing, Laufzettel│ Termine
  └──────────────┴──────────────────┴─────────────────┴──────────────────┴──────────────────┘
```

| Plugin | Zuständig | Nicht zuständig |
|---|---|---|
| **Ordo** (dieses) | Auftragsakte je Bestellung und Position, Positionsstatus, Freigabe-Tor (Daten + Zahlung), Weiterleitung intern/extern, gespeicherte Lieferantenbestellungen mit Status, Terminbestätigung und -verschiebung (über Vectura), Zahlungsinformationen und Zahlungslinks, Rechnungsauslösung, Auftragsänderung mit Preisänderung, Kommunikationsprotokoll, Archiv, DATEV-Übergabe, Arbeitsplätze und Rollen, Dashboard-Kacheln | Preise rechnen (Mensura), Lieferanten-Stammdaten und Dateiübertragung (LieferLotse), Druckdaten prüfen (Proba), Arbeitsschritte der Produktion (Opus), Versandkosten, Sendungen und Labels (Vectura) |
| **Proba** | Upload je Position (Shop und Admin), automatische Prüfung, Prüfbericht, Korrekturabzug, Freigabe- und Ablehnungs-Link in der Mail, Fehlermeldungen (Vorlagen und Freitext), Druckdaten-Archiv auf externem Server | Entscheidung, wohin der Auftrag geht |
| **Opus** | Arbeitsstationen, Routing-Regeln (Konfiguration → Arbeitsschritte), Jobs und Arbeitsschritte, Laufzettel mit QR-Code, Stationsansichten | Kundenkommunikation, Rechnung |
| **Vectura** | Versandart, Versandkosten, Sendungen, Tracking, Labels, Termine (`confirm/hold/resume/reschedule`), Versandmitteilungen aus Lieferanten-Dateien | Auftragsstatus |

**Warum drei Plugins statt einem?** Proba hat einen eigenen Teil im Shop-Frontend (Upload, Freigabe) und
lässt sich ohne Ordo testen; Opus wird an Arbeitsplätzen in der Halle betrieben und hat eigene Regeln.
Getrennt bleiben die Plugins klein, einzeln testbar und unabhängig aktualisierbar. Ordo bindet die
Oberflächen von Proba und Opus in seine Arbeitsplätze ein; ist eins der Plugins nicht installiert,
blendet Ordo den Bereich aus.

## 3. Was Ordo nutzt, statt es selbst zu bauen

| Vorhanden | Woher | Nutzung in Ordo |
|---|---|---|
| Bestell-, Zahlungs-, Lieferstatus | Shopware State Machines (`order.state`, `order_transaction.state`, `order_delivery.state`) | bleiben die kundensichtbaren Status; Ordo setzt sie über Übergänge, nie direkt in der Datenbank |
| Rechnung, Lieferschein, Gutschrift, Storno, Nummernkreise | Shopware-Dokumente | Ordo löst sie aus; neuer Dokumenttyp nur für die **Auftragsbestätigung** (gibt es in Shopware nicht) |
| E-Rechnung (ZUGFeRD/XRechnung, EN 16931) | Shopware ab 6.6.10 | für die Rechnung verwenden; Pflicht zur Ausstellung ab 2027/2028 |
| Mailvorlagen, Flow Builder | Shopware | alle Kundenmails als Mail-Template-Typen; Ordo löst Flow-Ereignisse aus, damit Mails und Automatik ohne Programmierung angepasst werden können |
| Rule Builder | Shopware | Bedingungen für Automatik (z. B. Kundengruppe, Zahlungsart) |
| Benutzer und Rollen | Shopware ACL | keine eigene Benutzerverwaltung |
| Auftragsbearbeitung mit Neuberechnung | Shopware-Bestellbearbeitung (versioniert) | Grundlage für Änderungen am Auftrag (Abschnitt 6) |
| Konfiguration, EK/VK, Lieferantenvorschlag | Mensura-Schnappschuss `ld_mensura_order_line_item` | Anzeige, Marge, Vorschlag für die Zuordnung |
| Lieferantenkandidaten, Bestelldatei, Versand an Lieferant | LieferLotse `SupplierResolver`, `SupplierOrderBuilder`, `SupplierOrderService` | Ordo entscheidet und ruft auf; LieferLotse bestellt nie von selbst |
| Liefertermin aus der Bestellung | LieferLotse `DeliveryDateResolver`, Mensura `ldDeliveryDate`, Vectura `ld_delivery_date` | Ordo rechnet keinen eigenen Termin |
| Sendungen, Tracking, Labels, Termine | Vectura (in Entwicklung) | Ordo ruft auf; bis Vectura so weit ist, nur manuelle Sendungserfassung über Shopware-Tracking-Codes |

## 4. Statusmodell

Zwei Ebenen, damit der Kunde wenige, klare Status sieht und intern genau gesteuert werden kann.

### 4.1 Kundensicht (Shopware, Bestellung)
`Offen` → `In Bearbeitung` → `Abgeschlossen` (bzw. `Storniert`); Zahlung und Lieferung mit ihren
Shopware-Status. Neue Shopware-Status nur, wenn der Kunde sie wirklich sehen muss (Entscheidung offen).

### 4.2 Positionsstatus (Ordo, je Bestellposition)

| Status | Bedeutung | Blockiert? | Wer handelt |
|---|---|---|---|
| `new` Neu | Bestellung eingegangen, noch nicht geprüft | – | Automatik |
| `awaiting_info` Warten auf Infos | Rückfrage an den Kunden (z. B. unklare Bestellung, fehlende Kundennummer) | ja | Kunde, Kundenservice |
| `awaiting_artwork` Daten fehlen | Kunde hat noch keine Druckdaten geliefert | ja („Auftrag verzögert sich“) | Kunde, Erinnerung |
| `artwork_check` In Datenprüfung | Proba prüft automatisch oder ein Mitarbeiter prüft | – | Datenprüfung |
| `artwork_rejected` Neue Daten nötig (bis 1.13 „Daten fehlerhaft“) | Fehlermeldung an Kunden versendet | ja | Kunde |
| `awaiting_approval` Warten auf Kundenfreigabe (bis 1.13 „Warten auf Freigabe“) | Korrekturabzug versendet | ja | Kunde |
| `awaiting_payment` Warten auf Zahlung | Vorkasse bzw. Nachforderung offen | ja | Kunde, Buchhaltung |
| `released` Für Produktion frei (bis 1.13 „Freigegeben“) | Daten **und** Zahlung in Ordnung – darf produziert/bestellt werden | – | Automatik oder Kundenservice |
| `supplier_ordered` Beim Lieferanten bestellt | Lieferantenbestellung übertragen | – | Automatik/Kundenservice |
| `in_production` In Produktion | interner Job in Opus läuft (Station sichtbar) | – | Produktion |
| `ready_to_ship` Versandbereit | intern fertig bzw. Lieferant meldet fertig | – | Versand |
| `shipped` Versendet | Sendung mit Tracking | – | Versand/Lieferant |
| `delivered` Zugestellt | laut Tracking zugestellt | – | Automatik |
| `on_hold` Angehalten | manuell gestoppt (Rückfrage, Problem) mit Grund | ja | jeder Berechtigte |
| `cancelled` Storniert | Position storniert | – | Kundenservice |

**Automatik aus Opus (Probedurchlauf 2026-12-09):** Interne Positionen (Ziel `internal`, ohne Lieferantenbestellung)
gehen beim ersten gestarteten oder beendeten Opus-Schritt von „Für Produktion frei“ auf „In Produktion“ und bei
„fertig für den Versand“ (`opus.job.finished`, Schritt `shipping_ready`, `opus.step.collect_waiting`,
`opus.shipment.pickup_ready`) auf „Versandbereit“; Grund „Automatik: Opus …“ im Protokoll. Nur vorwärts, andere Status
bleiben (`ProductionStateRules`). „Komplett versendet“ setzt weiter die Versandmeldung von Vectura (E33).

**Positionen ohne Druck (2026-12-09, Probedurchlauf, Benutzer „Ordo behebt bis 14.12.“):** Braucht eine Position keine
Druckdaten (keine Mensura-Konfiguration, kein `ldProba.required`; dieselbe Regel wie Proba `requiresArtwork`), gilt die
Druckdaten-Hälfte des Tors als offen (`not_required`). Ordo gleicht schon beim Bestelleingang ab: Vorkasse offen → „Warten auf
Zahlung“, Zahlung geklärt → „Für Produktion frei“; Grund „Keine Druckdaten nötig (…)“. Einen Opus-Job legt Opus weiter nur
bei `proba.artwork.released` an.

**Freigabe-Tor:** Eine Position geht erst an Lieferant oder Produktion, wenn Druckdaten freigegeben sind
**und** die Zahlung erfüllt ist (bezahlt, Rechnungskauf oder SEPA erlaubt). Das Tor öffnet automatisch
oder per Knopf „Freigeben“ mit Grund.

**Point of no Return:** Ab `supplier_ordered` bzw. `in_production` sind Datentausch und kostenlose
Stornierung nicht mehr möglich (Kundenhinweis im Shop, Wortlaut in den AGB festlegen).

Technisch: eigene State Machine `ld_ordo_position.state` über die Shopware-State-Machine-Tabellen,
damit Übergänge, Verlauf und Flow-Ereignisse einheitlich funktionieren.

## 5. Ablauf eines Auftrags

1. **Auftragsannahme** – Bestellung eingegangen (`CheckoutOrderPlacedEvent`). Ordo legt die
   Auftragsakte an, übernimmt Konfiguration und EK/VK aus Mensura und prüft die Zielmarge.
2. **Terminbestätigung** – Vectura bestätigt den Termin (`schedule/confirm`), Ordo versendet die
   Auftragsbestätigung (Mail + AB-Dokument).
3. **Zuordnung** – je Position Vorschlag: interne Produktion (Opus-Regeln) oder Lieferant
   (Mensura-Vorschlag, sonst LieferLotse-Priorität). Automatisch nach Regeln oder von Hand.
4. **Druckdaten** – Proba prüft beim Upload. Fehler → Fehlermeldung (Vorlage oder Freitext) mit Link zum
   erneuten Upload. Korrekturabzug → Mail mit Knöpfen „Freigeben“ / „Neue Daten hochladen“.
5. **Termin anpassen** – fehlen Daten, Freigabe oder Zahlung nach dem Annahmeschluss, verschiebt Vectura
   den Termin (`hold`/`resume`/`reschedule`) automatisch; der Kunde wird informiert. Von Hand jederzeit.
6. **Zahlung** – Vorkasse: Zahlungsinformation bzw. Zahlungslink, Erinnerung. Status aus Shopware.
7. **Freigabe-Tor** → Lieferantenbestellung über LieferLotse (gespeichert mit Status) bzw. Job in Opus.
8. **Überwachung** – Lieferant: Bestätigung, Versandmitteilung (Import über LieferLotse-Eingang und
   Vectura-Parser), Warnung bei Verzug. Intern: aktuelle Station sichtbar.
9. **Versand** – Versandarbeitsplatz: Adresse, Versanddienstleister (Vorschlag, änderbar), Lieferschein,
   Label. Versandmitteilung an den Kunden mit Tracking.
10. **Zusammenführen und Rechnung** – sind alle Positionen versendet (intern und extern), erzeugt Ordo die
    Rechnung (E-Rechnung) und sendet sie. Teillieferungen werden abgebildet (Entscheidung offen:
    Teilrechnung ja/nein).
11. **Buchhaltung** – DATEV-Übergabe (Abschnitt 8).
12. **Archiv** – Auftrag abgeschlossen; Akte, Dokumente und Kommunikation bleiben les- und suchbar.

## 6. Änderungen am Auftrag

Der Kundenservice kann jederzeit (bis zum Point of no Return ohne Rückfrage, danach mit Warnung):

- eine Position **an einen anderen Lieferanten oder in die interne Produktion umleiten** – eine
  bestehende Lieferantenbestellung wird storniert (LieferLotse-Vorlage `ld_supplier_order_cancel`) und
  neu bestellt;
- **Auftragsdaten bearbeiten** (Menge, Konfiguration, Adresse, Versandart) über die
  Shopware-Bestellbearbeitung; Konfigurationsänderungen rechnet Mensura neu.

Ändert sich der Preis, führt ein Assistent durch die Folgen:

1. Differenz anzeigen (alt/neu, netto/brutto, Marge).
2. Kunde informieren (Mail mit Begründung, optional Zustimmung einholen).
3. Neue Auftragsbestätigung; ist schon eine Rechnung erstellt: Storno bzw. Gutschrift und neue Rechnung
   (nie ein Dokument überschreiben – GoBD); neuer Lieferschein, falls noch nicht versendet.
4. Mehrbetrag: Zahlungsnachforderung per Mail mit Zahlungslink; Minderbetrag: Gutschrift/Erstattung.

## 7. Arbeitsplätze, Rollen und Oberfläche

**Oberfläche:** Vollbild-Arbeitsplatz in der Shopware-Administration (eigene Route ohne Shopware-Menü,
öffnet auf Wunsch als eigenes Browserfenster). Mitarbeiter mit ausschließlich Ordo-Rechten sehen und
erreichen keine anderen Shopware-Bereiche. Design aus `ld-admin-design` (Präfix `lo-`).

| Rolle | Arbeitsplatz | Sieht | Darf |
|---|---|---|---|
| **Chef** | Leitstand + alle | alles inkl. EK/Marge, Kennzahlen | alles, Workflow-Administration |
| **Kundenservice** | Auftragsliste, Auftragsakte | alle Aufträge, Status jeder Station | Zuordnen, Umleiten, Bearbeiten, Mails, Termin, Freigabe-Tor; EK/Marge nur mit Recht |
| **Datenprüfung** | Prüf-Warteschlange (Proba) | Positionen mit Druckdaten, Prüfbericht | Freigeben, Fehlermeldung, Korrekturabzug |
| **Produktion** | Stationen (Opus) | nur eigene Stationen + wo ein Auftrag gerade liegt | Arbeitsschritt starten/beenden, Problem melden |
| **Versand** | Versand-Warteschlange | Adressen, Versandart, Pakete | Dienstleister ändern, Lieferschein, Label |
| **Workflow-Admin** | Einstellungen | Regeln, Stationen, Vorlagen, Fristen | konfigurieren |

Rechte als ACL-Schlüssel `ld_ordo.*` (Bereiche je Arbeitsplatz, `purchase` für EK/Marge, `admin`),
die Rollen werden in Shopware aus diesen Rechten zusammengestellt; Ordo liefert Vorschläge.

**Umsetzung (Schritt 4):**
- Vollbild-Arbeitsplatz `#/ordo/<bereich>` (Shopware-`coreRoute`, ohne Menü); Knopf „Arbeitsplatz öffnen“ in der
  Ordo-Liste öffnet ihn als eigenes Fenster. Akte im Arbeitsplatz unter `#/ordo/<bereich>/akte/<id>`.
- Rechte: `ld_ordo.viewer`/`editor` (Leitstand) und Zusatzrechte `ld_ordo.chef`, `.service`, `.artwork`,
  `.production`, `.shipping`, `.purchase` (setzt `ld_mensura.purchase` voraus, Server prüft beide:
  `OrdoAcl::canSeePurchase`), `.admin` (reserviert für die Workflow-Einstellungen).
- Warteschlangen je Bereich (`PositionState::AREAS`): Kundenservice = neu, Rückfrage, Zahlung, freigegeben,
  beim Lieferanten, angehalten · Datenprüfung = Daten fehlen/in Prüfung/fehlerhaft/Freigabe · Produktion =
  freigegeben, in Produktion · Versand = versandbereit · Chef = alle offenen. Älteste Bestellung zuerst;
  Termin und Ampel folgen mit Schritt 7.
- Je Station „Abschließen“ (`PositionState::COMPLETE`, nächster Schritt) und „Weiterleiten“ an jede Station
  (Aktion `move_<status>`, überspringen oder zurückschieben, Grund Pflicht, protokolliert).
- Serverseitig (`OrdoAcl::mayHandle`): Wer `ld_ordo.editor` hat (Chef, Kundenservice), schaltet jeden Status;
  Datenprüfung, Produktion und Versand nur Positionen in ihrer Warteschlange.
- Rollenvorschläge „Ordo – Chef/Kundenservice/Datenprüfung/Produktion/Versand“ legt die Migration an, wenn der
  Name fehlt; danach frei änderbar. Benutzer mit nur Ordo-Rechten (plus ggf. Mensura-EK) leitet die
  Administration von jeder anderen Seite auf den Arbeitsplatz (`workspace-guard.js`); Daten schützt der Server.

**Bedienregeln** (zusätzlich zu `ld-admin-design/DESIGN.md`): Aufgabenliste statt Menüs; Sortierung nach
Termin, Ampel rot/gelb/grün (nie nur Farbe); eine Hauptaktion je Ansicht; große Schaltflächen an
Produktions- und Versandplätzen (Touch, Scanner); Hilfetext mit Praxisbeispiel an jedem Feld;
Erklärkarte je Arbeitsplatz; jede Aktion mit Bestätigung bzw. „Rückgängig“, wo möglich.

**Dashboard:** Kacheln im Shopware-Dashboard (Aufträge je Status, überfällige Aufträge, Umsatz,
Marge unter Ziel) mit Sprung in den passenden Arbeitsplatz. Sichtbar je nach Recht.

## 8. Zahlung, Rechnung, DATEV, Archiv

- **Zahlung:** Status aus `order_transaction`; Ordo zeigt ihn, versendet Vorkasse-Informationen und
  Zahlungslinks (Anbieter offen) und Erinnerungen.
- **Rechnung:** Shopware-Rechnung mit E-Rechnung (ZUGFeRD/XRechnung), ausgelöst bei vollständiger
  Lieferung aller Positionen.
- **DATEV:** monatliche DATEV-Datei (DATEV-Format, EXTF-Buchungsstapel) + Rechnungsbelege zum Herunterladen
  wie heute im SW5-Shop; die Buchhaltung liest sie in Lexware ein (Import mit Lexware testen). Vor eigener
  Entwicklung vorhandene Shopware-6-DATEV-Erweiterungen prüfen.
- **Archiv:** Aufträge bleiben in Shopware; Ordo bietet eine Archivsuche (Kunde, Nummer, Zeitraum,
  Lieferant, Produkt). Dokumente und Druckdaten unveränderbar; Aufbewahrung: Rechnungen 8 Jahre,
  Geschäftsbriefe 6 Jahre. Druckdaten liegen im Modul „Ordo Archiv“ (8a).
- **Kommunikation:** jede Mail an Kunde und Lieferant (Text, Anhänge, Zeitpunkt) sowie eingehende
  Lieferantendateien in der Auftragsakte.

## 8a. Ordo Archiv (Entwurf, E21)

Eigenes Modul in Ordo für die langfristige, unveränderbare Ablage der Druckdaten (und später weiterer Belege je
Position, z. B. Auftragsblatt, Korrekturabzug). Proba und Opus liefern ein und lesen, Ordo verwaltet.

- **Ablage austauschbar:** eigenes Shopware-Dateisystem (Flysystem) für das Archiv, per Einstellung auf Webserver
  (privates Dateisystem), lokalen Server/Netzlaufwerk (SMB/SFTP, E4) oder andere Ablage (z. B. S3) umstellbar.
  Pfad `{Jahr}/{Bestellnummer}/{Position}/{Version}_{Dateiname}`.
- **Unveränderbar:** Dateien werden nur angelegt, nie überschrieben; neue Version = neuer Eintrag. sha256 beim
  Einliefern geprüft und gespeichert; doppelte Einlieferung (gleiche Position, Art und sha256) liefert den
  vorhandenen Eintrag zurück.
- **Zugriff:** eigenes Recht `ld_ordo.archive` (lesen und herunterladen) für Mitarbeiter von Ordo, Proba, Opus und die
  Leitung – immer, unabhängig vom Auftragsstand. Jeder Abruf wird protokolliert. Links für Lieferanten und Kunden
  bleiben bei Proba (eigene Gültigkeit), nicht im Archiv.
- **Suche** in der Archivsuche (8.): Bestellung, Kunde, Position, Zeitraum, Lieferant.
- **Aufbewahrungs- und Löschregel (Benutzer, 2026-11-30): frei einstellbar.** Aufbewahrungsdauer in der
  Plugin-Einstellung, je Art (`artwork`, `job_sheet`, `proof` …) getrennt überschreibbar; „unbegrenzt“ ist möglich.
  Frist ab Abschluss des Auftrags. Nach Ablauf löscht eine geplante Aufgabe die Dateien; der Archiveintrag bleibt als
  Nachweis (wer, wann, sha256, „gelöscht am … nach Regel …“) und der Löschlauf steht im Auftragsprotokoll. Vor dem
  Löschen zeigt eine Liste, was beim nächsten Lauf fällig ist; einzelne Aufträge lassen sich davon ausnehmen
  („nicht löschen“, z. B. Stammkunde mit Nachdruck).
- **Ablageort (Benutzer, 2026-12-03):** zunächst das private Shopware-Dateisystem (`plugins/ld_ordo/archiv`); für den
  Echtbetrieb ist das Netzlaufwerk (E4, SMB/SFTP auf der NAS) vorgesehen – Umstellung über den Dienst
  `ld_ordo.archive.filesystem` (INTEGRATION.md), ohne Code-Änderung.
- **Umgesetzt (Kern, 2026-12-03):** Abschluss des Auftrags = alle Positionen versendet, geliefert oder storniert
  (`ld_ordo_order.completed_at`, wird bei Wiederöffnen geleert); Vorgabe „unbegrenzt“ und Löschlauf aus, bis der Benutzer
  Dauer und Löschlauf einstellt. Ablage vorerst im privaten Shopware-Dateisystem, austauschbar (INTEGRATION „Ordo Archiv“).

## 9. Datenmodell (Entwurf)

Präfix `ld_ordo_`. Fremde Daten nur per ID ohne Fremdschlüssel (lose Kopplung).

| Entity | Inhalt |
|---|---|
| `ld_ordo_order` | Auftragsakte je Bestellung: Gesamtstatus, Zielmarge-Warnung, Verantwortlicher, Notizen |
| `ld_ordo_position` | je Bestellposition: State-Machine-Status, Ziel (`internal`/`supplier`), `supplierId`, Grund der Zuordnung (Regel/Hand), Termin, Sperrgrund |
| `ld_ordo_supplier_order` | gespeicherte Lieferantenbestellung: Nummer, Lieferant, Positionen, Status (`sent`, `failed`, `confirmed`, `shipped`, `cancelled`), Transport-Ergebnis, Datei |
| `ld_ordo_event` | Auftragsprotokoll: Art, Text, Daten (JSON), Benutzer/Automatik, Zeitpunkt |
| `ld_ordo_message` | Kommunikation: Richtung, Kanal, Empfänger, Betreff, Mail-Template, Anhänge |
| `ld_ordo_rule` | Automatik-Regeln (Zuordnung, Freigabe, Erinnerungen) mit Shopware-Regel-ID |
| `ld_ordo_message_template` | vordefinierte Texte (Fehlermeldungen, Rückfragen) für den Kundenservice |
| `ld_ordo_archive_file` | Ordo Archiv (8a): Bestellung, Position (IDs lose), Herkunft (`proba`/`opus`/`ordo`), Art (`artwork`, `job_sheet`, `proof` …), Version, Dateiname, Pfad, sha256, Größe, MIME, eingeliefert von/am, Abrufe(Anzahl, zuletzt), gelöscht am und Lösch-Nachweis (Regel, Frist, Lauf) |

## 10. Fahrplan

| Schritt | Inhalt |
|---|---|
| 1 | Gerüst, Dokumentation, Docker, Design-Anbindung ✔ |
| 2 | SOM-Spiegel aufsetzen und heutigen Ablauf auswerten → Konzept schärfen ✔ (docs/SOM-AUSWERTUNG.md) |
| 3 | Auftragsakte + Positionsstatus (State Machine), Protokoll, Auftragsliste im Leitstand ✔ (v0.2.0) |
| 4 | Vollbild-Arbeitsplatz, Rollen und Rechte ✔ (Branch backend/arbeitsplatz) |
| 5 | Lieferantenzuordnung + gespeicherte Lieferantenbestellungen (LieferLotse) ✔ (Branch backend/auftragsverteilung); offen: Umleiten nach Bestellung mit Storno-Mail, Status der Lieferantenbestellung aus Versandmitteilungen |
| 6 | Proba Stufe 1 (Upload, Prüfung, Freigabe) und Freigabe-Tor. **6a ✔** (Branch backend/freigabe-tor): Druckdaten-Hälfte – Proba-Status schaltet den Positionsstatus (`ArtworkGate`, `ArtworkSync`, `ArtworkSubscriber` auf `proba.artwork.*` inkl. `status_changed`, `ordo:order:sync --artwork`), Tor öffnet bei Proba `approved` und Zahlung `paid`/`authorized`. **Vertrag 0.1 Kundensicht ✔** (Branch contract/kundensicht, E9): Store-API Auftragsstand je Position. Offen: **6b** Zahlungs-Hälfte (Rechnungskauf/SEPA nach E1, Neuprüfung bei Zahlungseingang); Kundensicht im Frontend; Upload-Adresse je Position im Kundenkonto (von Proba) |
| 7 | Zahlung, Termine (Vectura), Kundenmails |
| 8 | Opus Stufe 1 (Stationen, Routing, Laufzettel) |
| 9 | Versandarbeitsplatz (Vectura), Versandmitteilungen |
| 10 | Rechnung bei Vollständigkeit, Auftragsänderung mit Preisänderung |
| 11 | DATEV, Archiv (Archivsuche; „Ordo Archiv“ für Druckdaten nach 8a, kann wegen Proba Stufe 5 vorgezogen werden), Dashboard-Kacheln |
| später | Android-App für Mitarbeiter (Station abschließen, Auftragsstand) – **eigenes Projekt**; Ordo/Opus bieten dafür eine Admin-API |

## 11. Entscheidungen

Alle Punkte entschieden am 2026-11-12/13. Neue offene Fragen hier ergänzen.

| # | Thema | Entscheidung |
|---|---|---|
| E1 | Zahlung | **Standard-Plugins der Zahlungsanbieter**, kein Eigenbau (z. B. Mollie oder Stripe, Auswahl bei Shop-Einrichtung). Zahlarten wie heute: Vorkasse, PayPal, Klarna, Kreditkarte, Rechnung. **Rechnungskauf nur für Wiederverkäufer oder nach manueller Freigabe** (Shopware Rule Builder an der Zahlart + Freigabe-Schalter am Kunden in Ordo). Zahlungslinks/Nachforderungen über den gewählten Anbieter. |
| E2 | Versand | Interne Produktion versendet mit **GLS**, ein Wechsel des Dienstleisters muss möglich sein (Vectura: Dienstleister austauschbar). **Externe Lieferanten versenden selbst** (DHL, UPS, DPD, Spedition …) – Ordo übernimmt nur deren Sendungsnummern (Versandmitteilung, Tracking-Link je Dienstleister). |
| E3 | Druckdatenprüfung | **Open Source zuerst** (Ghostscript/qpdf/pdfcpu), **manuelle Prüfung und Freigabe immer möglich**. Schnittstelle so bauen, dass **callas pdfToolbox** später ohne Umbau eingesetzt werden kann. |
| E4 | Druckdaten-Archiv | **Netzlaufwerk wie heute**; Anbindung vom Shop-Server (SMB/SFTP) bei der Einrichtung klären. |
| E5 | DATEV | monatliche DATEV-Datei (DATEV-Format/Buchungsstapel) zum Herunterladen, Import durch die Buchhaltung in **Lexware**. Offen: Berater-/Mandantennummer, Kontenrahmen, Probe-Import mit Lexware. |
| E6 | Zielmarge | **Standardwert + je Mensura-Kalkulation überschreibbar**; Warnung bei Unter- und Überschreiten. |
| E7 | Fristen | **Erinnern, kein automatisches Storno:** Erinnerung nach 2 und 5 Werktagen (einstellbar), danach Aufgabe für den Kundenservice; Storno nur von Hand. |
| E8 | Rechnung | eine Rechnung bei vollständiger Lieferung, Teilrechnung nur von Hand; Erzeugung in Shopware 6 (heute SW5-Shop). |
| E9 | Kundensicht | **klare Stufen je Position** im Kundenkonto („Daten fehlen“, „In Prüfung“, „Freigabe nötig“, „Zahlung offen“, „In Produktion“, „Versendet“) mit Knopf für die nötige Aktion (Upload, Freigabe, Bezahlen). Shopware-Bestellstatus bleiben unverändert. |
| E10 | Geräte | **PC/Laptop** und **Etiketten-/Labeldrucker** an Produktion und Versand; kein Scanner, keine Tablets. Später evtl. Android-App (eigenes Projekt). Oberfläche also für Maus/Tastatur, aber mit großen Knöpfen. |
| E11 | Korrekturabzug | **auf Kundenwunsch** (Option im Konfigurator/Checkout) und **wenn die Datenprüfung es verlangt** (Mitarbeiter entscheidet). |
| E12 | SOM | nur Ideengeber, kein Nachbau (docs/SOM-AUSWERTUNG.md) |
| E13 | Umstieg | kein Parallelbetrieb mit SOM; laufende Aufträge vor dem Umzug abschließen, Rest ggf. übertragen; kein Archiv-Import |
| E14 | Mandant | nur Aufträge der Lohndruckerei (Displayhaus entfällt) |
| E15 | Dateiformate | PDF bevorzugt (volle Prüfung), zusätzlich JPG/PNG/TIFF (nur Maße/Auflösung prüfbar) |
| E16 | Lieferantenbestellung senden (2026-11-18) | **nur per Knopf** „An Lieferant senden“ durch Chef/Kundenservice, sobald die Positionen freigegeben sind; automatisches Senden nach Freigabe als Einstellung, **standardmäßig aus**. Ordo legt jede Lieferantenbestellung als Datensatz (`ld_ordo_supplier_order`) mit Ergebnis an; Veto über `SupplierOrderRequestedEvent`, solange das Freigabe-Tor zu ist. |
| E17 | Bündeln (2026-11-18) | je Bestellung und Lieferant **eine** Lieferantenbestellung; sie geht erst, wenn **alle** Positionen dieses Lieferanten freigegeben sind. Der Kundenservice kann bereits freigegebene Positionen vorab senden (Teilbestellung, Nummer mit Zähler `10006-COMDATEK-2`). |
| E18 | Zuteilung (2026-11-18) | Lieferant je Position: Vorschlag aus Mensura (Schnappschuss), sonst LieferLotse-Kandidat mit höchster Priorität; ohne Kandidat bleibt das Ziel offen (Aufgabe für den Kundenservice). Ziel `supplier`/`internal` (intern = Opus, später). Änderbar in der Akte bis zur Bestellung beim Lieferanten. |
| E19 | Rechte Zuteilung (2026-11-18) | Zuordnen, Umleiten und Senden: alle mit `ld_ordo.editor` (Chef, Kundenservice). EK je Position nur mit `ld_ordo.purchase` **und** `ld_mensura.purchase` (serverseitig). |
| E20 | Ziel und Umleitung (2026-11-30, Proba Q19) | Je Material mehrere Lieferanten mit einem Standard, gepflegt im **LieferLotse**; die interne Produktion ist der Lieferant **„INTERN“** (im LieferLotse als intern gekennzeichnet). Ordo bestimmt den Lieferanten je Position (E18), der Mitarbeiter leitet **in Ordo** auf einen anderen Lieferanten der Liste um. Proba und Opus übernehmen das Ziel lesend (`PositionTargetProvider`, INTEGRATION.md). Ziel `internal` = Lieferant „INTERN“. **Reihenfolge des Standards (Benutzer, 2026-11-30): Mensura zuerst** – 1. Lieferant aus dem Mensura-Schnappschuss (EK beruht darauf), 2. Standard-Lieferant des Materials im LieferLotse, 3. LieferLotse-Kandidat mit höchster Priorität; sonst Ziel offen. **Testregel davor (2026-12-03):** Kunden-Mail auf `@example.com`/`@example.test` → Testposition, immer „INTERN“ (`manual`, Grund „Testposition“). |
| E21 | Druckdaten-Archiv (2026-11-30, Proba Q21) | eigenes Modul **„Ordo Archiv“** (8a); Ablage einstellbar (Webserver, lokaler Server/Netzlaufwerk nach E4, andere); Mitarbeiter von Ordo, Proba, Opus und die Leitung haben immer Zugriff und können herunterladen; Proba und Opus liefern ein und lesen über Dienste. Link-Gültigkeit für Lieferanten/Kunden stellt Proba ein. Aufbewahrungs- und Löschregel frei einstellbar (je Art, auch unbegrenzt; 8a). |
| E22 | Archiv-Ablageort (2026-12-03) | Entwicklung und Start: privates Shopware-Dateisystem. Echtbetrieb: Netzlaufwerk nach E4 vorsehen („A, aber für den Echtbetrieb B vorsehen“). |
| E23 | Angebote in Ordo (2026-12-03, Mensura F3/F4) | Angebote gehören zu **Ordo**, nicht zu Mensura; Mensura liefert nur Preise. **Für alle Kunden (auch Gäste):** Angebot als PDF per Mail und Link zum gespeicherten Warenkorb; Login nur zusätzlich (Benutzer 2026-12-03, Variante b). Bestellen nur angemeldet. Rabattierte Wiederverkäufer-Preise im gespeicherten Warenkorb nur eingeloggt sichtbar; ohne Login, als Gewerbe-Kunde oder Gast gelten die nicht rabattierten Preise (Preise rechnet Mensura). Kopf und Fuß des Angebots-PDFs aus dem **Shopware-Dokumentenkern** (Grundlayout, Firmendaten), keine eigene Vorgabe; später im Partnerportal ggf. eigene Kundendaten (Adresse, Logo, Bankverbindung). Vorlage: Mensura-Branch `backend/angebot-pdf` (b95eb58, OfferBuilder, Nummernkreis, Tests); bleibt bestehen, bis Ordo die Angebote baut. Zeitlich nach 6b. |
| E24 | „Als Kunde anmelden“ (2026-12-03, Mensura F1) | Ordo bewertet die Shopware-6.7-Funktion „Als Kunde anmelden“ und baut sie in die Akte ein (z. B. Aktion „Als Kunde anmelden“ für Rückfragen und Bestellungen im Namen des Kunden), mit eigenem Recht und Protokolleintrag. |
| E25 | Statusmodell je Position (2026-12-03, alle Plugins) | **Zwei Ebenen:** der technische Positionsstatus (4.2) bleibt fest und steuert Tor, Point of no Return, Aufgaben und Bestellung. Dazu ein frei pflegbarer **„Stand“ je Position** aus einem **Statuskatalog in Ordo**: Name de/en, Kundentext, Sichtbarkeit (Kunde/intern), Bereich (Bestellung, Druckvorstufe, Produktion, Versand, Abschluss), Reihenfolge, Farbe, Icon; Auslöser = Ereignis eines Plugins mit Schlüssel (`proba.artwork.status_changed` → Proba-Status, `opus.step.*` → Statusschlüssel der Station, `ld_vectura.label.created`, Shopware-Zahlung) oder von Hand mit Recht und Grund; jede Änderung im Protokoll. Kunde sieht den letzten sichtbaren Stand (Kundenkonto, Partnerportal über Store-API), Mitarbeiter und Chefansicht alle; gut sichtbar statt dezent (neues Muster im Admin-Design). Plugins bleiben lose gekoppelt; fehlt eins, entfallen dessen Stände. Ersetzt die festen Stufen aus E9 in der Anzeige. |
| E26 | Lieferanten-Mails in der Akte (2026-12-03, LieferLotse ll-imap) | **LieferLotse** holt das Postfach ab (bis dahin .eml-Testdateien) und meldet jede Lieferanten-Mail mit `SupplierMailReceivedEvent` (messageId, inReplyTo, matchedBy, Anhänge, Textauszug; .eml über `SupplierMailProvider::stream`), auch Mails mit ausgewerteter AB/Versandmeldung. Ordo liest kein Postfach, hängt die Mail an `ld_ordo_message`; nicht zuordenbar → Aufgabe „Mail zuordnen“. Mails an Lieferanten schreibt der Mitarbeiter in der Akte, versendet über `SupplierMailService::send` des LieferLotse (Ansprechpartner, Vorlagen, Bestellnummer im Betreff). Mit Fahrplan-Schritt 7 und dem Postfach. Konzept LieferLotse: docs/KONZEPT-EINGANG.md (d1035b8). |
| E27 | Versandmeldungen der Lieferanten (2026-12-03, Vectura) | **Ordo bleibt einziger Hörer** auf die Versandmeldungen aus LieferLotse (seit 5a27bc5) und gibt die Sendung an Vectura weiter (`ShipmentService::registerExternal`, Quelle supplier); Vectura löst danach `ld_vectura.shipment.shipped` aus wie bei allen Sendungen und führt Tracking und Zustellung. Vectura hört nicht selbst auf LieferLotse. Ohne Vectura bleiben die Sendungsnummern nur in Ordo. |
| E28 | Umleiten in der Produktion (2026-12-04, Opus N5) | Leitet ein Mitarbeiter in Opus eine Position um, auch **zurück zur Datenprüfung** in Proba, bleibt der technische Positionsstatus **„In Produktion“**; Job bzw. Lieferantenbestellung bleiben bestehen, das Freigabe-Tor wird nicht erneut durchlaufen. Den Stand setzt bei der Datenprüfung Proba (`proba.artwork.status_changed`), sonst `opus.step.started` der Zielstation. Ordo protokolliert die Umleitung mit Grund aus `opus.step.rerouted` (Vertrag mit Opus offen) und zeigt das Kennzeichen „verlässt den geplanten Weg“. Sammelversand (Opus N6): interne Positionen gleicher Produktionszeit und Adresse gehen erst zusammen in den Versand, externe Lieferanten je Position; Gruppierung bei Vectura, Ordo baut dafür nichts Eigenes. |
| E29 | Zahlarten ohne Zahlungseingang am Tor (2026-12-04, Testbericht F10) | Einstellung in Ordo: Liste von Shopware-Zahlarten, bei denen das Freigabe-Tor **nicht** auf den Zahlungseingang wartet (Vorgabe: Rechnung, Lastschrift/SEPA; seit E30 auch Nachnahme, 2026-12-05). Für diese Zahlarten gilt die Zahlungs-Hälfte des Tors als erfüllt, solange die Zahlung nicht `failed`, `cancelled` oder erstattet ist; Vorkasse und alle anderen warten weiter auf `paid`/`authorized`. Wer Rechnung wählen darf, regelt der Rule Builder an der Zahlart (E1). Bestehende Positionen in „Warten auf Zahlung“ gehen mit `ordo:order:sync --artwork` bzw. beim nächsten Ereignis weiter. Teil von 6b; die Neuprüfung bei Zahlungseingang folgt dort. **Rechnung 30 Tage (2026-12-06):** Pecunias Zahlart „Rechnung 30 Tage“ (`ld_pecunia_invoice_30`) gehört als Rechnungs-Zahlart (E31) zur Vorgabe; Migration 1795001700 ergänzt sie nur, wenn sie existiert und die Einstellung noch genau Rechnung + Lastschrift + Nachnahme ist. Ist Pecunia beim Update noch nicht installiert, ergänzt der Betrieb sie selbst (Hilfetext der Einstellung). |
| E30 | Vorkasse: Zahlung vor Datenprüfung (2026-12-05, Fragenkatalog ordo-14 a mit Anmerkung) | Bei Zahlarten, die auf den Zahlungseingang warten (nicht in E29), beginnt die **Druckdaten-Prüfung erst nach Zahlungseingang oder nach Freigabe durch einen Mitarbeiter**; bis dahin liegt die Bestellung im Ordo-Arbeitsplatz, erst danach ist sie im Proba-Arbeitsplatz. Die Freigabe gilt für die **ganze Bestellung**: Knopf „Zahlung freigeben“ (eigenes Recht, Grund Pflicht, Protokoll, zurücknehmbar, solange keine Position hinter dem Tor ist); danach geht jede Position weiter, sobald ihre Druckdaten freigegeben sind. Daneben „Als bezahlt markieren“ bei Zahlungsbeleg des Kunden (setzt die Shopware-Zahlung auf bezahlt, mit Grund), Zahlungsinformation erneut senden (von Hand bzw. auf Kundenwunsch) und Zahlungserinnerungen von Hand oder automatisch (Details Fragenkatalog 17). Abstimmung mit Proba: wann Proba eine Bestellung im Arbeitsplatz zeigt. |
| E31 | Rechnungen je Zahlart (2026-12-05, Fragenkatalog ordo-15, umg-rechnung-wer a) | **Ordo erzeugt die Rechnungen**: Zuordnung Shopware-Zahlart → Zeitpunkt, löst die Shopware-Rechnung (E-Rechnung) aus und legt sie in die Akte. Zeitpunkte: Rechnungskauf (Zahlarten aus E29) nach kompletter Auslieferung („Versendet“, wie E8); Sofortzahlung (z. B. Mollie) sofort, Dokument zeigt „bezahlt“; Vorkasse: nach der Bestellung nur eine **Zahlungsaufforderung ohne Rechnungsnummer** (Bankdaten, Verwendungszweck, baut Umgebung bzw. Zuschlags-Plugin), die echte Rechnung bei Zahlungseingang bzw. „als bezahlt markiert“. Die Zahlart steht auf der Rechnung. Zuschläge (Mollie-Gebühr, Rechnung 30 Tage + 5 % Finanzierungszuschlag auf Ware + Verpackung, netto, wie im Altshop) kommen als feste Position aus dem Zuschlags-Plugin; Ordo rechnet sie nicht. Neue Rechnungs-Zahlarten in der E29-Einstellung ergänzen. **Zahlungsaufforderung bei Vorkasse (2026-12-06, Runde 22, F26, mit Pecunia abgestimmt):** Den Beleg baut Pecunia als Shopware-Belegtyp `ld_pecunia_payment_request` („Zahlbar bis“ = Bestelldatum + 7 Tage, GiroCode; keine Mail, Flow-Ereignis `pecunia.payment_request.created` nur für Dritte). Ordo erzeugt ihn über Shopwares DocumentGenerator (nur der technische Name als String, keine Pecunia-Klassen) in der Sprache der Bestellung: direkt nach Bestelleingang, wenn die Zahlung am Tor wartet (keine Zahlart aus E29, nicht bezahlt), und neu, wenn sich der Bestellbetrag ändert; von Hand „Zahlungsaufforderung erzeugen“. Ordo merkt den letzten Beleg an der Akte (`paymentRequest`) und protokolliert `payment_request_created`. Ohne Pecunia bzw. ohne Belegtyp still ausgelassen (Log). Der Beleg hängt an den Mails `ld_ordo_payment_info` und `ld_ordo_payment_reminder` über `documentTypeIds` der mitgelieferten Flows (Migration 1795001900, bei späterer Pecunia-Installation beim ersten Erzeugen; nur unveränderte Flows); Shopware hängt je Typ nur den jüngsten Beleg an. Vertrag 1.8 (5.5), Branch `kern/zahlungsaufforderung`; Knopf und Anzeige in der Akte: Arbeitsplatz. **Im Hintergrund (2026-12-08, Runde 26, F30 a):** Die Automatik läuft über die Shopware-Nachrichtenwarteschlange, die Bestellung ist sofort fertig; PDF und Mail „Ordo: Zahlungsinformation“ folgen Sekunden später, je Anlass genau einmal (Schlüssel aus Bestellung, Anlass und Betrag), protokolliert. Branch `kern/tempo`. |
| E32 | Zahlungserinnerungen bei Vorkasse (2026-12-05, Fragenkatalog ordo-17 a mit Anmerkung) | Für Bestellungen, deren Zahlung am Tor (E30) nicht geklärt ist: Einstellungen in Ordo **Automatik an/aus** (Vorgabe an) und **Tage bis zur 1. und 2. Erinnerung** (Vorgabe 3 und 7, gezählt ab Bestellung; kurz, damit sich der Liefertermin nicht zu stark verschiebt). Die letzte Erinnerung fragt zusätzlich „Möchten Sie Ihre Bestellung stornieren?“ (nur Hinweis bzw. Kontaktweg, **keine automatische Stornierung**). Danach bekommt ein Mitarbeiter die Aufgabe „Zahlung klären“. Versand über Flow-Ereignis (`ordo.payment.reminder_due`, Stufe 1/2) und Shopware-Mail-Vorlagen, damit Text und Versand im Flow Builder anpassbar sind; von Hand: „Erinnerung senden“ und „Zahlungsinformation erneut senden“. Jede Erinnerung ins Protokoll; keine weitere nach Zahlung, Freigabe von Hand oder Stornierung. Kern: Vertrag admin-api.md 1.2 (5.4), Branch `kern/zahlungserinnerung`; zusätzlich Einstellung „nur Bestellungen ab“ (Zeitpunkt des Updates), damit alte offene Bestellungen keine Mails auslösen. |
| E33 | Interne Positionen automatisch auf „Versendet“ (2026-12-05, Fragenkatalog Runde 18, 21 a) | Positionen, die intern gefertigt werden (Opus, Ziel „intern“, **ohne** Lieferantenbestellung), schaltet Ordo automatisch auf „Versendet“, sobald Vectura den Versand meldet (`ld_vectura.shipment.shipped`; aus Opus „Versand fertig“ mit `origin` `internal`, `externalId` `opus:<Gruppe>`, ebenso Paketschein oder manuell). Eigene Übergaben der Lieferanten-Versandmeldungen (`ordo:…`) setzt Ordo schon selbst. **Teilmengen:** Ordo zählt die gemeldeten Mengen je Position über alle Meldungen (dieselbe Meldung nur einmal) und schaltet erst um, wenn die ganze Positionsmenge versendet ist; ohne Menge gilt die offene Menge als versendet. Bis dahin nur ein Protokolleintrag „Teilmenge versendet … – Position bleibt, bis die ganze Menge versendet ist“. Umgeschaltet wird nur aus „Freigegeben“, „In Produktion“ und „Versandbereit“; andere Status (z. B. „Angehalten“) und schon fertige Positionen werden nur protokolliert. Jede Meldung ins Protokoll (Automatik, Sendungsnummern, Menge), der Statuswechsel mit Grund. Daran hängen „Abgeschlossen“ und die spätere Rechnung (E31). Dazu Opus 0.12 Sammelversand: Stände „Wartet auf andere Positionen“ (intern) und „Abholbereit“ (Kunde). Kern: Vertrag admin-api.md 1.3, Branch `kern/versendet-intern`, Migration 1795001500. **Lieferanten-Positionen in einer Vectura-Sendung (2026-12-08, V3):** Positionen mit Lieferantenbestellung, die in einer eigenen Vectura-Sendung stecken, gehen ebenso auf „Komplett versendet“ (aus „Beim Lieferanten bestellt“ oder „Versandbereit“); nicht bei eigenen Übergaben (`ordo:…`) und Ersatzsendungen; mit der Versandmeldung des Lieferanten (LieferLotse) wird nie doppelt umgeschaltet. |
| E34 | Teilversand und Sprache der Akte (2026-12-06, Fragenkatalog Runde 20, 22 a und 23 a) | **Teilversand:** neuer kundensichtbarer Stand **„Teilweise versendet“** (Versand). Ordo zählt die gemeldeten Mengen je Position über alle Sendungen (E33, jetzt für jede Position mit Akte, auch Lieferanten-Positionen); liegt die Summe unter der Menge, setzt die Vectura-Meldung „Teilweise versendet“, erst die volle Menge „Versendet“. Lieferanten-Versandmeldungen mit Teilmenge (gemeldet weniger als bestellt) bekommen den Stand ebenfalls, der Status bleibt dort wie bisher. Angezeigt wird höchstens die Positionsmenge (keine „2 von 1“); eine Mehrmenge steht als „Mehrmenge gemeldet (2 statt 1)“ im Protokoll. „Teilweise versendet“ gilt für Regel 7 als End-Stand des Versands: danach nur noch „Versendet“ oder „Abgeschlossen“. Ablauf in der Halle (Anmerkung des Benutzers): Nicht fertige Positionen werden in „Verpackung“ gesammelt („Wartet auf andere Positionen“), bis alles fertig ist; dann eine Sendung mit einem Paketlabel für die ganze Bestellung, Teillieferungen bleiben möglich – Abstimmung mit Opus und Vectura über die Hauptsitzung. **Sprache (23 a):** Grundsätzlich gilt Deutsch; der Kunde kann auf Englisch wechseln, dann für den ganzen Shop. Für Ordo: Kundensichtbares in der Sprache der Bestellung (auch der Name der Zahlart in der Akte, Rückfall auf die Sprache des Aufrufers), Ordo-eigene Vorgaben auf Deutsch. Kern: Vertrag admin-api.md 1.5, Branch `kern/teilversand`, Migration 1795001600. **Lieferanten-Teilmengen zusammenzählen (2026-12-06, Frage 24 a):** Ordo zählt die gemeldeten Mengen je Position über alle Versandmeldungen derselben Lieferantenbestellung (jede Meldung einmal); erreicht die Summe die Menge, wird die Position „Versendet“, darunter „Teilweise versendet“. Mehrmenge gedeckelt mit Hinweis, Meldung ohne Stückzahl = ganze offene Menge, schon versendete Positionen nur Protokoll. Vertrag 1.6, Branch `kern/lieferant-summe`. **„Komplett versendet“ (2026-12-06, Runde 22, F25 a):** Eine Meldung ohne Stückzahl gilt weiter als „komplett versendet“ (ganze offene Menge); weitere Pakete zu einer schon fertigen Position (Vectura: „Menge unbekannt“) kommen nur mit Sendungsnummer ins Protokoll („Weiteres Paket gemeldet …, Menge unverändert“), für Lieferanten und Vectura gleich. Neue Aktion **„Auf Teilweise versendet zurücksetzen“** je Position (Recht Bearbeiten `ld_ordo.editor`, Grund Pflicht, nur aus „Komplett versendet“): Status zurück auf „Beim Lieferanten bestellt“ (Lieferant) bzw. „Versandbereit“ (intern), Stand „Teilweise versendet“, „Abgeschlossen“ des Auftrags zurückgenommen (andere Positionen wieder „Komplett versendet“, `completedAt` geleert); die nächste Versandmeldung, mit oder ohne Menge, schaltet wieder auf „Komplett versendet“ (ohne Mehrmenge). „Versendet“ heißt jetzt „Komplett versendet“/„Fully shipped“ (Status `shipped`, Stand `shipping_shipped`, Snippets; Migration 1795001800 nur bei unveränderter Vorgabe, alte Protokolltexte bleiben). Vertrag 1.7, Branch `kern/komplett-versendet`; Knopf in der Akte: Arbeitsplatz. |
| E35 | Nummern (2026-12-06, Runde 24, F27 a, F28 a, umg-nummernkreis a) | **„Best.-Nr. - Pos.“:** Jede Position hat eine Nummer aus Bestellnummer und Position der Kundenbestellung, geschrieben „269453 - 1“. Pos. = `order_line_item.position` der obersten Bestellposition (Kindposition: oberster Elternteil), Live-Version; Shopware zählt ab 1 lückenlos über alle obersten Positionen, auch Zuschläge (Testshop: 41 Bestellungen geprüft), so stimmt die Nummer mit Bestellung und Rechnung überein. Ohne Pos. nur die Bestellnummer; stornierte Positionen behalten ihre Nummer. Ordo speichert sie nicht, sondern bildet sie beim Lesen (Dienst `PositionNumber`, Laufzeitfelder `positionNumber`/`positionIndex`). LieferLotse bildet `positionReference` (ab 0.21.0) nach derselben Regel. Protokolleinträge an Positionen beginnen ab jetzt mit der Nummer (alte bleiben). Kundenmails: Variable je Position (`position`, `stage`, `reminder.positions[]`); die Zahlungsmails bekommen die Liste „Ihre Positionen“ nur, wenn die Vorlage unverändert ist. Suche über `search`: „269453 - 1“, „269453-1“ und „269453“ finden Position bzw. Auftrag. **Auftragsnummer des Lieferanten je Position:** `supplierReference` (max. 128 Zeichen) aus LieferLotse-Antworten (`items[].supplierReference`, sonst `reference` der Meldung für Positionen ohne Nummer), von Hand setzbar (Recht Bearbeiten, Protokoll alt → neu); eine von Hand gesetzte Nummer überschreibt die Automatik nie. Suchbar („com-409914“). Die Nummer an der Lieferantenbestellung bleibt. **Bestellnummer mit Jahr (JJnnnn):** Einstellung „Bestellnummer mit Jahr“ (Vorgabe aus); stündlicher Task `ld_ordo.order_number_year` (am 1.1. höchstens die erste Stunde mit alten Nummern) hebt den Startwert des Nummernkreises „order“ (nur Muster `{n}`) zum Jahreswechsel (deutsche Zeit) auf JJ0001 – nur anheben, nie senken. Shopware vergibt max(letzte Nummer + 1, Start) (im Test mit `IncrementSqlStorage` geprüft). Ab JJ9900 einmal je Jahr die Aufgabe „Nummernkreis fast voll“ für die Geschäftsführung (ohne Auftrag). Den Startwert 260001 im Testshop setzt die Umgebung. Vertrag 1.9 (5.6), Branch `kern/nummern`, Migration 1795002000; Anzeige, Feld, Suche und Einstellung in der Oberfläche: Arbeitsplatz. |
| E36 | Feiertage in den Reklamationsfristen (2026-12-08, Runde 27, F32 a; Vertrag admin-api.md 5.7.3) | Die Meldefristen der Reklamationen (Transport 1, Druck/Ware/Konfiguration/Menge 2 Werktage, einstellbar) zählen **Werktage Mo–Fr ohne gesetzliche Feiertage**. Vorgabe: nur die **bundesweiten** (Neujahr, Karfreitag, Ostermontag, 1. Mai, Christi Himmelfahrt, Pfingstmontag, 3. Oktober, 1./2. Weihnachtstag). Einstellung „Feiertage für die Reklamationsfristen“ (`complaintHolidayRegion`, Vorgabe `DE`): mit einem Bundesland kommen dessen landesweite Feiertage dazu, örtliche nicht. Einstellung „Weitere freie Tage“ (`complaintExtraHolidays`, `TT.MM.` jährlich, `JJJJ-MM-TT` einmal), z. B. Betriebsferien. Beispiel: erhalten Mittwoch 1.4.2026, Druckfehler → Frist bis Dienstag 7.4. statt Karfreitag. Die Frist bleibt ein Hinweis („nach Frist“), angenommen wird trotzdem. Rechnet `HolidayRules`/`ComplaintRules::deadline` (Branch `kern/tempo`). |
