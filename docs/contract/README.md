# Vertrag Kern ↔ Frontend (Ordo)

Der Vertrag Kern ↔ Arbeitsplatz (Admin-API) steht in [`admin-api.md`](admin-api.md). „Backend“ heißt seit
2026-12-01 „Kern“ (docs/ENTWICKLUNG.md).

Hier beschreibt der Kern (früher Backend) die Store-API, die das Frontend (Storefront) nutzt: Routen, Anfragen und Antworten
als JSON-Schema (`schema/`) und Beispielfälle (`fixtures/`). Vertragsänderungen zuerst auf einem Branch
`contract/<thema>` nach `main`, dann umsetzen. Nur erweitern, nie brechen.

Stand: 2026-12-23 · Store-API **0.3**: `reason: pickup` bei `shipped`/`delivered`, wenn die Ware abgeholt wurde
(die Position stand vorher auf „Abholbereit“); das Frontend zeigt dann „Abgeholt“ statt „Komplett versendet“ (Volltest 3 W-6).
Nur ergänzend: wer `reason` dort nicht kennt, zeigt weiter „Komplett versendet“. **0.2 (Entwurf)**: zusätzlich `customerStage` je Position, der letzte kundensichtbare
Stand aus dem Statuskatalog (KONZEPT E25, Abschnitt „Stand je Position“). **0.1**: Auftragsstand je Position im
Kundenkonto (KONZEPT E9), nur lesend.
Die Aktionen selbst (Upload, Freigabe, Bezahlen) gehören Proba bzw. dem Zahlungsanbieter; Ordo liefert nur die Adresse.

| Datei | Inhalt |
|---|---|
| `store-api.yaml` | OpenAPI-Beschreibung der Route |
| `schema/order-progress.schema.json` | Auftragsstand einer Bestellung: Kundenstufe, Aktion und Sendungen je Position |
| `fixtures/progress/` | Beispielfälle als **Sollergebnis**. Das Backend muss sie liefern, das Frontend nutzt sie als Testdaten, solange das Backend fehlt |

## Zugang
- **Store-API** `GET /store-api/ld-ordo/account/order/{orderId}/progress` für Partnerportal und Apps
  (angemeldeter Kunde, nur eigene Bestellungen in der Live-Version; fremde oder unbekannte Bestellung → 404).
- **Storefront:** Shopware 6.7 gibt den Kontext-Token nicht an HTML/JS heraus. Das Backend hängt deshalb denselben
  Inhalt als Struct `ldOrdoProgress` (serialisiert wie das Schema) an die Bestellungen der Seite; das Frontend
  rendert daraus serverseitig in Twig, ohne eigenen Aufruf:
  - Liste „Meine Bestellungen“ (`AccountOrderPageLoadedEvent`): `page.orders.elements[].extensions.ldOrdoProgress`
  - Ajax-Detailansicht (`AccountOrderDetailPageLoadedEvent`): `page.order.extensions.ldOrdoProgress`
  Fehlt die Erweiterung, zeigt das Frontend nichts zusätzlich an.

## Kundenstufen
Der Kunde sieht wenige, klare Stufen; interne Status (KONZEPT 4.2) werden so zusammengefasst:

| Stufe (`stage`) | Kunde sieht (de) | interne Status | `action.type` | `blocking` |
|---|---|---|---|---|
| `processing` | In Bearbeitung | `new`, `on_hold` | `none` | false |
| `question` | Rückfrage | `awaiting_info` | `none` (Antwort per Mail) | true |
| `artwork_missing` | Daten fehlen / Neue Daten nötig | `awaiting_artwork` (`reason: missing`), `artwork_rejected` (`reason: rejected`) | `upload` | true |
| `in_review` | In Prüfung | `artwork_check` | `none` | false |
| `approval_needed` | Freigabe nötig | `awaiting_approval` | `approve` | true |
| `payment_open` | Zahlung offen | `awaiting_payment` | `pay` | true |
| `in_production` | In Produktion | `released`, `supplier_ordered`, `in_production`, `ready_to_ship` | `none` | false |
| `shipped` | Komplett versendet (bis Ordo 1.7 „Versendet“); mit `reason: pickup` (0.3) „Abgeholt“ | `shipped` | `none` | false |
| `delivered` | Zugestellt; mit `reason: pickup` (0.3) „Abgeholt“ | `delivered` | `none` | false |
| `cancelled` | Storniert | `cancelled` | `none` | false |

- `on_hold` erscheint bewusst neutral als „In Bearbeitung“; der Sperrgrund ist intern.
- „Kunde muss handeln“ (`actionRequired` zählt sie) = `question`, `artwork_missing`, `approval_needed`, `payment_open`.
- Unbekannte neue Stufen zeigt das Frontend wie `processing` (so bleibt der Vertrag erweiterbar).
- `awaiting_info` setzt auch die Automatik bei einer Proba-Rückfrage; der Kunde sieht dann ebenfalls „Rückfrage“.
- Texte der Stufen liegen in den Storefront-Snippets des Frontends; die API liefert nur den Schlüssel.
- `changedAt` = letzter Eintrag der State-Machine-Historie der Position (jeder Ordo-Wechsel, auch Automatik, läuft
  über die `StateMachineRegistry`); ohne Wechsel (Status `new`) `createdAt` der Position.

## Stand je Position (0.2, KONZEPT E25)
Neben der festen Kundenstufe (`stage`) trägt jede Position `customerStage`: den letzten **kundensichtbaren** Stand aus
dem Ordo-Statuskatalog (Admin-API 5.2), oder `null`, solange keiner gesetzt ist.

| Feld | Inhalt |
|---|---|
| `technicalName` | Schlüssel des Stands, z. B. `prepress_check`; frei gepflegt, keine feste Liste |
| `area` | `order` Bestellung · `prepress` Druckvorstufe · `production` Produktion · `shipping` Versand · `done` Abschluss – für die Stand-Leiste |
| `name` | Name in der Sprache des Kontexts (Store-API: Sprache des Sales-Channel-Kontexts, Storefront: der Seite) |
| `text` | Kundentext in dieser Sprache oder `null` |
| `since` | seit wann der Stand gilt (ATOM, UTC) |

- Interne Stände (z. B. „Verpackung“, „Manuelle Prüfung“) erscheinen nie; es bleibt der letzte sichtbare stehen. Ab Admin-Vertrag 1.19 zeigt „Manuelle Prüfung“ dem Kunden stattdessen „Prüfung“ (`prepress_check`), und nach der Freigabe folgt „Druckdaten freigegeben“ (`prepress_approved`) statt weiter „Druckfreigabe“.
- `stage`, `action` und `blocking` bleiben maßgeblich für Knöpfe und Zähler; `customerStage` ist nur Anzeige.
- Bestellungen ohne Akte (`tracked: false`) haben keine Positionen, also auch keinen Stand.
- Die Seitenerweiterung `ldOrdoProgress` enthält dasselbe Feld.

## Aktion und Adresse
- Je Position genau eine Aktion. `action.url` ist eine absolute Storefront-Adresse oder `null`.
- Unbekannte `action.type` (später z. B. `answer` bei `question`) zeigt das Frontend wie `none`, ohne Knopf.
- `null` heißt: Die Aktion gibt es technisch noch nicht (Proba-Kundenkonto bzw. Zahlungslink fehlt, Fahrplan
  Schritt 6/7). Das Frontend zeigt dann statt des Knopfs den Hinweis, dass der Link per Mail kommt.
- `upload`: Adresse liefert Proba (Seite „Neue Daten hochladen“ mit signiertem Token, Proba-Vertrag 0.3
  `artwork-link`). Der Pfad in den Beispielfällen ist nur ein Platzhalter; den echten bestimmt Proba. Heute bietet
  Proba nur signierte Mail-Links, keine Kundenkonto-Adresse je Position (`ArtworkStatusProvider`) – bis dahin bleibt
  `url` `null` (Abstimmung mit Proba über die Hauptsitzung).
- `approve`: kommt mit Proba Stufe 5/6 (Korrekturabzug). `pay`: Zahlungslink des Anbieters (KONZEPT E1).
- Ordo koppelt lose: Ist Proba nicht installiert, bleibt `url` bei `upload`/`approve` `null`.

## Nie enthalten
Interne Stände des Statuskatalogs, Lieferant, Ziel intern/extern, Zuteilungsquelle, Sperrgrund, EK/Marge, Mitarbeiter, Protokoll.

## Sendungen
`tracking` je Position, ab `shipped`. Bis Fahrplan-Schritt 9: Quelle `order_delivery.trackingCodes`, `url` aus der
Tracking-URL der Versandart, `carrier` = Name der Versandart, an allen versendeten Positionen der Lieferung
(`ld_ordo_supplier_order` speichert noch keine Sendungsnummern). Ab Vectura bzw. Versandmitteilungen je Position.

## Beispielfälle

| Datei | Fall |
|---|---|
| `fixtures/progress/daten-fehlen-und-in-pruefung.json` | Platte ohne Daten (Upload-Knopf), Flyer in Prüfung |
| `fixtures/progress/daten-fehlerhaft.json` | Banner, Daten abgelehnt (`reason: rejected`), Upload-Knopf |
| `fixtures/progress/freigabe-und-zahlung-offen.json` | Korrekturabzug und Zahlung offen, beide noch ohne Adresse (`url: null`); dritte Position in Bearbeitung, noch ohne Stand (`customerStage: null`) |
| `fixtures/progress/in-produktion-und-versendet.json` | eine Position in Produktion (Stand „Laminieren“ ohne Kundentext), eine versendet mit DHL-Tracking, eine storniert (letzter sichtbarer Stand bleibt) |
| `fixtures/progress/ohne-auftragsakte.json` | alte Bestellung ohne Ordo-Akte (`tracked: false`) |

Die Fragen an das Backend (Seitenerweiterung, `changedAt`, Tracking) sind geklärt und oben eingearbeitet
(Ordo Backend, 2026-11-30).
