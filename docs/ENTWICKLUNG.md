# Entwicklung Ordo

Ordo ist **ein Plugin und ein Repository** mit zwei Arbeitsbereichen, die getrennt entwickelt werden können
(eigene Claude-Sitzungen „Ordo Backend“ und „Ordo Frontend“, wie bei Mensura). Verbunden sind sie nur über den
**Vertrag** in `docs/contract/`.

| Bereich | Ordner | Inhalt |
|---|---|---|
| **Backend** | `src/Core/`, `src/Service/`, `src/Migration/`, `src/Extension/`, `src/Controller/`, `src/Subscriber/`, `src/Command/`, `src/Resources/config/`, `src/Resources/app/administration/`, `tests/Backend/` | Datenmodell, Status, Services, Admin-API, Store-API, Administration |
| **Frontend** | `src/Resources/app/storefront/`, `src/Resources/views/storefront/`, `src/Resources/snippet/storefront.*`, `tests/Frontend/` | Kundenkonto: Auftragsstand je Position mit Handlungsknopf (KONZEPT E9), später Zahlungsnachforderung |
| **Vertrag** | `docs/contract/` | Store-API-Beschreibung, Schemas, Beispielfälle |
| gemeinsam | `docs/`, `README.md`, `CLAUDE.md`, `composer.json`, `.github/` | Doku, Version, Prüfungen (Version und CLAUDE.md nur in der Hauptsitzung ändern) |

Jeder Bereich ändert nur seine eigenen Ordner. Braucht das Frontend etwas Neues, wird es zuerst im Vertrag ergänzt.

## Branches
- `main` ist immer lauffähig und im Shop getestet.
- `contract/<thema>`: Vertragsänderung, geht zuerst nach `main`.
- Arbeits-Branches `backend/<thema>` bzw. `frontend/<thema>`, regelmäßig `main` holen.
- Schnittstellen zu anderen Plugins zuerst in docs/INTEGRATION.md beschreiben (und im anderen Plugin
  abstimmen), dann umsetzen. Nur erweitern, nie brechen.
- Zusammenführen nur bei grüner Prüfung (.github/workflows/ci.yml); kein Force-Push.

## Prüfen
- Lokal im Container: `docker exec -w /var/www/html/custom/plugins/LdOrdo shopware bash .github/scripts/check-all.sh`
  (nur lesend, braucht keine Sperre)
- Prüft PHP-Syntax und Vollständigkeit der Snippets (de-DE/en-GB). Tests kommen nach `tests/`.

## Installieren und bauen
Befehle, die Cache oder Build anfassen, **nur über `docker/sw`** (gemeinsame Sperre für alle Plugin-Sitzungen, siehe
`../CLAUDE.md` „Ein Container für alle: Sperre“); zusammengehörige Schritte in einem Aufruf:
```bash
SW=~/projekte/sw6-entwicklung-lohndruckerei/docker/sw
$SW "bin/console plugin:refresh && bin/console plugin:install --activate LdOrdo && bin/console cache:clear"
$SW -u root chmod -R a+rwX custom/plugins/LdOrdo/src/Resources/public
$SW "SHOPWARE_ADMIN_BUILD_ONLY_EXTENSIONS=1 bin/build-administration.sh && bin/console assets:install && bin/console cache:clear"
$SW -u root chown -R 1000:1000 custom/plugins/LdOrdo/src/Resources/public
```
Der Admin-Build baut alle Plugins mit; Plugins, deren `public` dem WSL-Benutzer gehört, bricht er mit EACCES ab
(ihr Stand bleibt unverändert) – für Ordo zählt nur „Building plugin LdOrdo“ ohne Fehler. Nach dem Build **nur
Ordos eigene Build-Dateien committen** (`git add src/Resources/public/administration` in sw6-ordo), fremde Plugin-Ordner
nie anfassen; ist ein anderer Ordner gerade für einen Test belegt, vorher bei dessen Hauptsitzung fragen
(`../CLAUDE.md` „Ein Build baut alle Plugins“). Nach einem Build im Browser **echt neu laden**, ein Routenwechsel lädt
das neue Bundle nicht. Die gebauten Dateien unter
`src/Resources/public` werden mit eingecheckt. Nach einem Branch-Wechsel im Hauptordner (den der Container lädt)
sofort `$SW bin/console cache:clear`.

## Admin-Design
```bash
cd ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design && ./sync.sh ordo
```
