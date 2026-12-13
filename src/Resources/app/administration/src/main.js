// Admin-Design: generiert aus ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design (dort ändern, nicht hier)
import './ld-admin-design';
import './module/ld-ordo';
// Stationen und Arbeitsplätze (Stufe 1, eigenes Modul, später herauslösbar)
import './module/ld-ordo-station';

// Snippets (snippet/de-DE.json, en-GB.json) liefert Shopware über GET /api/_admin/snippets (SnippetFinder durchsucht
// Resources/app/administration/src); nicht importieren, sonst stecken sie zusätzlich im Einstieg jeder Admin-Seite.
