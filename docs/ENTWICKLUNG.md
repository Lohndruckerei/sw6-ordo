# Entwicklung Ordo

Ordo ist **ein Plugin und ein Repository** mit drei Arbeitsbereichen, die getrennt entwickelt werden können
(eigene Claude-Sitzungen „Ordo Kern“, „Ordo Arbeitsplatz“ und „Ordo Frontend“, Entscheidung des Benutzers 2026-12-01;
vorher Backend/Frontend). Die Hauptsitzung „Ordo-Entwicklung“ koordiniert auf `main`, führt zusammen und testet im
Shop (der Container lädt nur den Hauptordner). Verbunden sind die Bereiche nur über die **Verträge** in `docs/contract/`.

| Bereich | Ordner | Inhalt |
|---|---|---|
| **Kern** | `src/Core/`, `src/Service/`, `src/Migration/`, `src/Extension/`, `src/Controller/`, `src/Subscriber/`, `src/Command/`, `src/Resources/config/`, `tests/Backend/`; in der Administration alles unter `src/Resources/app/administration/src/` **außer** den Arbeitsplatz-Ordnern unten (u. a. `module/ld-ordo/index.js`, `acl/`, `constants.js`, `component/`, `page/lo-order-list`, `page/lo-order-detail`, `ordo.scss`, Admin-Snippets) | Datenmodell, Status, Services, Schnittstellen zu anderen Plugins, Admin-API, Store-API, Akte und Admin-Seiten |
| **Arbeitsplatz** | `src/Resources/app/administration/src/module/ld-ordo/page/lo-workspace/`, neue Komponenten `component/lo-workspace-*`, `tests/Arbeitsplatz/`; Snippet-Schlüssel `ld-ordo.workspace.*` | Vollbild-Arbeitsplatz (Rahmen aus ld-admin-design): Warteschlangen je Rolle, Aufgabenliste, Termine und Ampel, Versand-Sicht |
| **Frontend** | `src/Resources/app/storefront/`, `src/Resources/views/storefront/`, `src/Resources/snippet/storefront.*`, `src/Storefront/` (Storefront-Controller und Kontoerweiterungen; Einträge in `services.xml`/`routes.xml` mit der Hauptsitzung abstimmen), `tests/Frontend/` | nur was Kunden im Shop sehen: Kundenkonto (Auftragsstand je Position, KONZEPT E9; Reklamationen 5.7.13: Knopf „Reklamieren“, Formular mit Foto-Upload, „Meine Reklamationen“, Detail), Knopf „Angebot als PDF“ im Warenkorb und Konfigurator (5.9.2); später Zahlungsnachforderung |
| **Verträge** | `docs/contract/` | `store-api.yaml` (Kern → Frontend), `admin-api.md` (Kern → Arbeitsplatz), Schemas, Beispielfälle |
| gemeinsam | `docs/`, `README.md`, `CLAUDE.md`, `composer.json`, `.github/` | Doku, Version, Prüfungen (Version und CLAUDE.md nur in der Hauptsitzung ändern) |

Jeder Bereich ändert nur seine eigenen Ordner. Braucht Arbeitsplatz oder Frontend etwas Neues vom Kern (Route,
Feld, Ereignis, Änderung an einer Kern-Komponente wie `lo-order-file` oder `lo-transition-modal`), wird es zuerst im
Vertrag ergänzt. Der Arbeitsplatz **nutzt** Kern-Komponenten und `constants.js` nur; eigene Konstanten und Stile legt
er in seinen Ordner (`page/lo-workspace/`). Die Admin-Snippet-Dateien teilen sich Kern und Arbeitsplatz: der
Arbeitsplatz ändert darin nur `ld-ordo.workspace.*`.

## Sitzungen und Worktrees (Schema LD-DEV)
Einheitliches Schema aller Projekte (`../CLAUDE.md`, Abschnitt „Ordner, Worktrees und Sitzungen“). Worktrees bestehen dauerhaft; die Sitzung eines Bereichs
wird erst gestartet, wenn dort gearbeitet wird. Bereiche testen im Worktree mit gezielten Tests; Shop-Tests nur
im Hauptordner, den die Hauptsitzung vergibt (`git checkout --detach <commit>`, danach zurück auf `main`).

| Ebene | Ordner | Branch | Sitzung |
|---|---|---|---|
| Hauptordner | `sw6-ordo/` (vom Container geladen) | `main` | **Ordo-Entwicklung** (Hauptsitzung): Doku, Version, Vertrag, Merges, Shop-Tests; vergibt den Hauptordner |
| Kern | `.claude/worktrees/kern` | `kern/<thema>` | Ordo Kern: Datenmodell, Services, APIs, Admin-Seiten (Tabelle oben) |
| Arbeitsplatz | `.claude/worktrees/arbeitsplatz` | `arbeitsplatz/<thema>` | Ordo Arbeitsplatz: Vollbild-Arbeitsplatz `lo-workspace` |
| Frontend | `.claude/worktrees/frontend` | `frontend/<thema>` | Ordo Frontend: Kundenkonto und Storefront |

## Gleichzeitig arbeiten (Ressourcen schonen, `../CLAUDE.md`)
- Höchstens **eine** Bereichssitzung arbeitet gleichzeitig; die Hauptsitzung stößt sie nacheinander an.
- Alles im Container (Builds, `cache:clear`, Shop-Tests, Testskripte) läuft über die Hauptsitzung, gebündelt am Ende
  eines Schritts und nur über `docker/sw`. Bereichssitzungen arbeiten in ihrem Worktree in Git und mit gezielten
  Einzeltests (eine Datei bzw. ein Filter) und melden sich zum Shop-Test.
- Je Sitzung höchstens ein länger laufender Prozess, keine dauerhaften Watcher; Browser-Tabs nach dem Test schließen.
- **Die Qualität bleibt gleich:** Nur die Reihenfolge ändert sich, nichts wird ausgelassen. Vor jedem Zusammenführen
  und jedem Push laufen wie bisher vollständig `check-all`, alle Tests des Bereichs und der Shop-Test.

## Branches
- `main` ist immer lauffähig und im Shop getestet.
- `contract/<thema>`: Vertragsänderung, geht zuerst nach `main`.
- Arbeits-Branches `kern/<thema>` (vorher `backend/<thema>`), `arbeitsplatz/<thema>` bzw. `frontend/<thema>`,
  regelmäßig `main` holen. Worktrees der Bereichssitzungen unter `.claude/worktrees/` (`kern`, `arbeitsplatz`, `frontend`).
- Schnittstellen zu anderen Plugins zuerst in docs/INTEGRATION.md beschreiben (und im anderen Plugin
  abstimmen), dann umsetzen. Nur erweitern, nie brechen.
- Zusammenführen nur bei grüner Prüfung (.github/workflows/ci.yml); kein Force-Push.

## Prüfen
- Lokal im Container: `docker exec -w /var/www/html/custom/plugins/LdOrdo shopware bash .github/scripts/check-all.sh`
  (nur lesend, braucht keine Sperre)
- Prüft PHP-Syntax, Vollständigkeit der Snippets (de-DE/en-GB) und die Argumente in `services.xml` gegen die
  Konstruktoren (`check-services.php`, Anzahl und Diensttyp; ohne Shopware-Baum „übersprungen“). Dazu die JS-Regeln des
  Arbeitsplatzes (`tests/Arbeitsplatz/*.test.mjs`, `node --test` mit `TZ=Europe/Berlin`, z. B. Dringlichkeit und
  Sammelaktion aus `page/lo-workspace/queue.js`) und die Frontend-Regeln (`tests/Frontend/*.test.mjs`, z. B. Body,
  PDF-Link und Meldungen des Knopfs „Angebot als PDF“ aus `plugin/ld-ordo-offer.helpers.js`). Tests kommen nach `tests/`.
- Backend-Tests: `php tests/Backend/run.php` im Container aus dem Plugin-Verzeichnis (nur lesend); gezielt mit Dateifilter `php tests/Backend/run.php WorkCalendar`, im Worktree mit
  `docker exec -w /var/www/html/custom/plugins/LdOrdo/.claude/worktrees/<bereich> -e SHOPWARE_ROOT=/var/www/html shopware php tests/Backend/run.php …`
  (ebenso `check-all.sh`). Er lädt den
  Shopware-Autoloader, wenn das Plugin unter `custom/plugins/LdOrdo` liegt; Tests, die Symfony/Shopware brauchen, melden
  sich ohne ihn als „übersprungen“.
- Arbeitstage-Kalender (Vertrag 1.29, 5.19) im Shop prüfen: nach `plugin:update LdOrdo` (Migration 1795003800) Einrichtung
  `#/ordo-einrichtung/kalender` (Recht `ld_ordo.setup`): Jahresansicht mit Feiertagen des Bundeslands, Klick auf einen Tag → Eintrag
  (arbeitsfrei, produktions-, versand-, liefer-, annahmefrei, Versanddienstleister nur bei versand-/lieferfrei), Liste, Grundeinstellungen
  eingeklappt. `GET /api/_action/ld-ordo/calendar/days?from=&to=` antwortet jedem angemeldeten Admin-Benutzer, `calendar/setup` nur mit
  `ld_ordo.setup` (sonst 403). Lesedienst im Container: `$container->get('ordo.work_calendar')->nextDay('2026-12-24')`.
- Zahlungserinnerungen (E32) im Shop prüfen: Lauf von Hand mit
  `$SW bin/console scheduled-task:run-single ld_ordo.payment_reminder` (fällig nach den Tagen ab Bestellung und nur für
  Bestellungen ab der Einstellung „Automatische Erinnerungen nur für Bestellungen ab“; für ältere Testbestellungen das
  Datum dort zurückstellen), Mails im MailCatcher (http://ld-dev.lan:1080), Protokoll der Akte und Aufgabe
  „Zahlung klären“ nach Stufe 2.
- Angebote (Vertrag 1.15, 5.9, KONZEPT E23) im Shop prüfen: nach `plugin:update LdOrdo` (Migration 1795002500)
  `docker exec -i shopware php < tests/Backend/Shop/offer.php` – Gast-Warenkorb mit Mensura-Position, Angebot mit Mail
  (MailCatcher, PDF im Anhang, Link), PDF, Lesen und Wiederherstellen über den Code (Rückfrage bei vollem Warenkorb,
  `replace`), Angebot aus einer Konfiguration, Fehlerfälle, Bestellung aus dem Angebot (Status `ordered`, Protokoll
  „Aus Angebot …“; übersprungen, wenn der Warenkorb nicht bestellbar ist, z. B. Proba „Druckdaten fehlen“). Räumt auf.
  Im Browser: Link aus der Mail öffnen → Warenkorb mit Hinweis; PDF-Kopf und -Fuß kommen aus den Dokumenteinstellungen
  der Rechnung.
- Knopf „Angebot als PDF“ (Frontend, 5.9.2) im Browser: Offcanvas-Warenkorb (unter „Warenkorb anzeigen“), Warenkorbseite
  (unter „Zur Kasse“) und Mensura-Konfigurator (nach dem Druckdaten-Upload; gesperrt, bis der Preis berechnet ist; der
  Warenkorb bleibt unverändert). Gast: Klick öffnet das Mail-Feld, ungültige Mail → Hinweis am Feld, gültige → „Ihr
  Angebot AN-… ist unterwegs an …“ mit „PDF herunterladen“; Mail im MailCatcher mit PDF und Link. Angemeldet: ein Klick,
  Mail an die Kunden-Mail. Leerer Warenkorb: kein Knopf; `offerActive` aus: kein Knopf. Fehler des Kerns (z. B. 11.
  Angebot in einer Stunde, 429) stehen als rote Meldung unter dem Knopf. Konsole ohne Fehler.
- Zahlungsaufforderung im Hintergrund (F30 a): Nach einer Vorkasse-Bestellung steht die Nachricht in der Warteschlange; sie
  läuft mit dem Admin-Worker (Administration offen) oder von Hand mit `$SW bin/console messenger:consume async --limit=5
  --time-limit=60`. Danach Beleg „ZA-…“ an der Bestellung, Protokoll `payment_request_created` und `payment_info_sent` (je
  einmal, mit `key`) und eine Mail „Zahlungsinformation“ im MailCatcher.
- Suche und Einsprung (O3, Ü1, DESIGN.md 7.15) im Shop prüfen: In `#/ld/ordo/list` „269453 - 1“ suchen → Akte öffnet
  sofort mit hervorgehobener Position; „26“ (mehrere Treffer) → Liste. `#/ld/ordo/list?order=<orderId>&lineItem=<lineItemId>`
  (IDs aus `order` bzw. `order_line_item`) → Akte; unbekannte ID → leerer Zustand „Zur Liste“; als Benutzer nur mit
  Arbeitsplatz-Rechten → Vollbild-Akte `#/ordo/<bereich>/akte/<id>`. Rechts in der Kopfkarte der Akte stehen nur die Links
  der installierten anderen Arbeitsplätze (Proba, Opus, Versand), nie „In Ordo öffnen“.
- Suche mit Scanner (Ü3) im Shop prüfen: Im Vollbild-Arbeitsplatz `#/ordo/<bereich>` steht „Suche oder Scan“ rechts in der
  Kopfleiste, in jedem Bereich und bei offener Akte. Ein Scan ist Tippen in schneller Folge mit Enter; ohne Scanner im
  Browser per Konsole nachstellen oder den Begriff ins Feld kopieren. Ohne Klick ins Feld (z. B. nach Klick auf die
  Tabelle) „269453-1“ scannen → Akte mit Position öffnet; bei offener Akte den nächsten Laufzettel scannen → diese Akte
  wechselt; „26“ bzw. mehrere Treffer → Warteschlange mit Treffern; „269453ß1“ (US-Leser) wird zu „269453-1“. Eine ID
  (32 Hex: Position, Ordo-Auftrag, Bestellung, Bestellposition) öffnet die Akte; eine unbekannte ID zeigt bei
  installiertem Opus „Laufzettel aus Opus?“ mit „In Opus öffnen“ (`#/opus?term=<id>`). Langsames Tippen außerhalb des
  Feldes und Eingaben in Dialogen lösen nichts aus. In `#/ld/ordo/list` sucht ein Scan ohne Klick wie die Suchleiste.
- Reklamationen im Admin (Vertrag 5.7) im Shop prüfen: In der Auftragsakte Karte „Reklamationen“ → „Reklamation erfassen“
  (Recht `ld_ordo.complaint`, Positionen mit Menge, „erhalten am“ zeigt die Frist, Fotos optional) → Seite
  `#/ld/ordo/complaint/<id>`: Aktionen nur nach `allowedActions` (Entscheiden und Wieder öffnen nur mit
  `ld_ordo.complaint_decide`), Kommentar intern/an Kunden, Dateien hinzufügen und öffnen, Historie. Liste
  `#/ld/ordo/complaints` (Knopf „Reklamationen“ in der Auftragsliste) mit Filtern und „Nach Frist“. Der Link „In Pecunia
  freigeben“ erscheint nur, wenn Pecunia ab 0.8.0 die Route `ld.pecunia.settlement` registriert und `refundState`
  `pending`/`failed` ist. Im Vollbild-Arbeitsplatz öffnet die Reklamation als Fenster in der Akte.
- Reklamationen, Nachbesserung aus dem gemeinsamen Test: „erhalten am“ und „Ersatz-Termin“ eintippen als „08.12.2026“
  und „8.12.26“ → jeweils der 08.12. (Anzeige TT.MM.JJJJ, auch mit Admin-Sprache Englisch), Frist erscheint;
  „31.02.2026“ und „2026-12-08“ lassen das Feld leer; Kalenderauswahl ebenso; Konsole jeweils ohne Fehler. Jeder Aktionsdialog zeigt unten „Zum Speichern fehlt noch: …“, solange der Knopf gesperrt ist; das
  Grund-Feld hat bei Pflicht einen Stern und einen Hinweis. „Entscheiden“ → Neuproduktion: „Ersatz-Termin“ ist mit heute
  plus der ursprünglichen Laufzeit (mindestens 3 Werktage) vorbelegt; bei einem Originaltermin in der Vergangenheit
  (z. B. 10004) ist das Feld Pflicht. Suchleiste über `#/ld/ordo/complaints` zeigt „Reklamation“ statt
  `ld_ordo_complaint`. Admin-Texte duzen (DESIGN.md 7.9); Texte an Kunden bleiben beim Sie.
- Rechte Stufe 3 (Vertrag 1.23, 5.14) im Shop prüfen: nach `plugin:update LdOrdo` (Migration 1795002900) und
  `bin/console scheduled-task:register` (neue Aufgabe `ld_ordo.role_expiry` für ablaufende Vertretungen; ohne sie bricht das Skript ab)
  `docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/rights.php`. Das ist ein Kernel-Skript ohne
  Anmeldung und ohne Passwörter.
  - Es legt sechs Test-Rollen „T3 …“ mit je einem Test-Benutzer an und prüft: sieht nur Zugewiesenes, kann nicht einrichten.
  - Dazu prüft es: fremde Rolle unberührt, von Hand ergänztes Recht bleibt, Vertretung läuft ab, „von Hand pflegen“ schützt die Rolle.
  - Danach räumt es auf. Mit `KEEP=1` bleibt alles stehen.
- Stufe 4 (Vertrag 1.24, 5.15) im Shop prüfen: nach `plugin:update LdOrdo` (Migration 1795003000) und
  `bin/console scheduled-task:register` (Aufgabe `ld_ordo.payment_proof_check`)
  `docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/shipping.php`. Kernel-Skript ohne Anmeldung:
  Testkunde bestellt 4 Artikel mit Vorkasse, Freigabe auf Nachweis, Teillieferung 3 von 4, Rechnung erst nach der letzten Sendung,
  Bestätigen, Übergabe. Ordnet Vorkasse nur für den Lauf dem Verkaufskanal zu und räumt alles ab (`KEEP=1` lässt es stehen).
- Stufe 5 (Vertrag 1.25, 5.16) im Shop prüfen: keine Migration (Kostensatz liegt in der Stations-`config`). Startseite je Rolle
  (`#/ordo/start` mit Test-Zugang über `docker/browser -u <name>`), Chef-Statistik `#/ordo/statistik`, Akte als Arbeitsplatz-Benutzer
  (ab Vorlage 4.2 ohne Shopware-Menü), Kontakt-Knöpfe (Adresse `mailto:`/`tel:` im Seitentext bzw. Link prüfen, nicht klicken).
- Stufe 6 (Vertrag 1.26, 5.17) im Shop prüfen: nach `plugin:update LdOrdo` (Migrationen 1795003200 Textbausteine/Angebote,
  1795003300 Anfragen, 1795003400 Nachberechnung, 1795003500 Retouren; legen Nummernkreise `AN-`/`AF-`/`RT-`, Ordner „Ordo Retouren“
  und vier aktive Mail-Flows an) und Admin-Build. Seiten `#/ordo/angebote`, `#/ordo/anfragen`, `#/ordo/retouren`, `#/ordo/textbausteine`
  (Recht `ld_ordo.setup`); in der Akte Karte „Retouren“ und „Nachberechnen“ (Recht `ld_ordo.charge`, nie automatisch) in „Zahlung und
  Versand“. Store-API: `POST /store-api/ld-ordo/inquiry` (Gast) und `/account/inquiry…`; Eingangsmail im MailCatcher. Ohne Pecunia bzw.
  Vectura laufen Nachberechnung, Schein und Erstattung als Aufgaben von Hand – so auch testen.
  Kernel-Skript ohne Anmeldung: `docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/service.php`
  (Anfrage im Konto und als Gast, Antwort, Nachberechnung, Retoure bis „erledigt“, drei Retouren-Mails im MailCatcher; `KEEP=1`
  lässt die Daten stehen, `MAILS=0` überspringt das Warten auf die Mails).
- Flow-Migrationen (22.12., Nachtest G-31): Eine Migration, die `flow_sequence` ändert, meldet zwar `flow.indexer` an, Shopware führt
  ihn aber nur über die Nachrichtenwarteschlange aus; ohne Worker bleibt `flow.payload` alt. Deshalb berechnet
  `FlowPayloadRefreshSubscriber` nach Installation, Update und Aktivierung von LdOrdo die Payloads aller Flows auf `ordo.*` sofort neu.
  Wer nur `database:migrate LdOrdo` aufruft (ohne `plugin:update`), führt danach `bin/console dal:refresh:index --only flow.indexer`
  aus. Prüfung: `docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/flowpayload.php`.
- Bereichssitzungen ohne eigenen Container prüfen ihren Worktree in einer Wegwerf-Kopie im Container (nur lesend für den Shop):
  Worktree per `tar` nach `/tmp/<bereich>/custom/plugins/LdOrdo` im Container kopieren, `/tmp/<bereich>/vendor` als Link auf
  `/var/www/html/vendor`, dort `php tests/Backend/run.php` und `bash .github/scripts/check-all.sh`.

## Installieren und bauen
Befehle, die Cache oder Build anfassen, **nur über `docker/sw`** (gemeinsame Sperre für alle Plugin-Sitzungen, siehe
`../CLAUDE.md` „Ein Container für alle: Sperre“); zusammengehörige Schritte in einem Aufruf:
```bash
SW=~/projekte/sw6-entwicklung-lohndruckerei/docker/sw
$SW "bin/console plugin:refresh && bin/console plugin:install --activate LdOrdo && bin/console cache:clear"
$SW "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh && bin/console assets:install && bin/console cache:clear"
```
Rechte seit 2026-12-03 (`../CLAUDE.md` „Bauen im Container“): `claude_ai` und www-data teilen GID 1000, `docker/sw`
läuft mit umask 002, `src/Resources` ist gruppenschreibbar – **kein chmod/chown** mehr auf Build-Ordner; bei EACCES
einmal `docker/rechte.sh`. Der Admin-Build baut alle Plugins mit und schreibt damit auch in fremde Ordner (und andere
Sitzungen in Ordos Ordner): für Ordo zählt „Building plugin LdOrdo“ ohne Fehler; fremde geänderte Build-Dateien in
sw6-ordo nicht committen, sondern auf dem eigenen Stand neu bauen bzw. zurücksetzen. Nach dem Build **nur
Ordos eigene Build-Dateien committen** (`git add src/Resources/public/administration` in sw6-ordo), fremde Plugin-Ordner
nie anfassen; ist ein anderer Ordner gerade für einen Test belegt, vorher bei dessen Hauptsitzung fragen
(`../CLAUDE.md` „Ein Build baut alle Plugins“). Nach einem Build im Browser **echt neu laden**, ein Routenwechsel lädt
das neue Bundle nicht. Die gebauten Dateien unter
`src/Resources/public` werden mit eingecheckt. Nach einem Branch-Wechsel im Hauptordner (den der Container lädt)
sofort `$SW bin/console cache:clear`.

Neue Migrationen im Testshop mit `plugin:update LdOrdo` einspielen, nicht nur mit `database:migrate`: Migrationen, die
Flows ändern (z. B. 1795001900, Beleganhang der Zahlungsmails), merken den `flow.indexer` nur vor, und den startet erst
`plugin:update`. Nach einem reinen `database:migrate` gilt sonst die alte Ablaufkopie des Flows weiter, z. B. Mail ohne
Anhang. Nachholen mit `$SW "bin/console dal:refresh:index --only=flow.indexer && bin/console cache:clear"`.

## Admin-Design
```bash
cd ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design && ./sync.sh ordo
```
