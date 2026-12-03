# Beispieldateien: Antworten der Lieferanten (LieferLotse 0.19.0)

Zum Testen von `SupplierReplyService` im Shop. `NUMMER` = Nummer der Lieferantenbestellung aus der Akte
(z. B. `10006-D-100`), `MENGE` = bestellte Menge der Position 1. Einspielen mit der Lieferantennummer `LIEFERANT`:

    docker/sw "bin/console lieferlotse:inbox:import LIEFERANT custom/plugins/LdOrdo/tests/fixtures/lieferlotse-antworten/1-bestaetigung.xml"

| Datei | Erwartung in Ordo |
|---|---|
| `1-bestaetigung.xml` | Lieferantenbestellung „Bestätigt“, Liefertermin 10.12.2026, Referenz AB-2026-4711; Protokoll „… hat … bestätigt“ |
| `2-versand-teil.xml` | nur Position 1 „Versendet“ (mit kleinerer MENGE: bleibt stehen, „Teilmenge“ im Protokoll) |
| `3-versand-rest.xml` | übrige Positionen „Versendet“, GLS mit zwei Sendungsnummern; die schon versendete Position 1 steht nur im Protokoll („war schon versendet“), kein Fehler |
| `1-bestaetigung.xml` mit `NUMMER` = nur Shop-Bestellnummer (z. B. `10006`) in einer Akte, deren Bestellung bei diesem Lieferanten eine Folgenummer hat (`10006-D-100-2`) | LieferLotse bildet `10006-D-100`, die es in Ordo nicht gibt → Ersatzweg: letzte Bestellung des Lieferanten, Protokoll „zugeordnet über letzte Bestellung des Lieferanten – bitte prüfen“ |
| `4-fehler.xml` | Aufgabe „Lieferantenbestellung fehlgeschlagen“ mit Fehlertext; erneutes `1-bestaetigung.xml` erledigt sie |
| `5-unbekannt.xml` | LieferLotse: `unmatched` (keine Bestellung); Ordo: nichts |

Sendungsnummern stehen nur in Ordo (Protokoll, Lieferantenbestellungen der Akte); die Shopware-Lieferung der Bestellung
(`order_delivery.trackingCodes`) bleibt unverändert.

Dieselbe Datei zweimal: LieferLotse vermerkt sie als `duplicate` und meldet sie nicht erneut. Ordo schützt zusätzlich
über die `messageId` (Tabelle `ld_ordo_supplier_reply`), falls dieselbe Meldung doch noch einmal ankommt; geprüft wird
das in `SQL: SELECT message_id, status FROM ld_ordo_supplier_reply`.

Hinweis: Eine Meldung mit der vollen Folgenummer (`10006-D-100-2`) ordnet LieferLotse 0.19.0 keiner Bestellung zu (die
Nummer endet nicht auf `-D-100`), sie kommt dann als `unmatched` gar nicht bei Ordo an.
