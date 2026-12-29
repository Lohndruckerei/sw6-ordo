// Wunsch „Boxen verschieben“ (Admin-Design 4.24 `ldd-widget-grid` mit `arrangement`) und Fehler „Suchen rutscht unter das Suchfeld“.
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const src = (path) => readFileSync(new URL(`../../src/Resources/app/administration/src/${path}`, import.meta.url), 'utf8');

test('Startseite bindet Anordnung und Ziehsignale des Rasters', () => {
    const home = src('module/ld-ordo-insight/page/lo-widget-home/index.js');
    for (const binding of [':arrangement="arrangement"', '@update:arrangement="onArrangement"', '@update:items="onReorder"',
        '@drag-start="onDragStart"', '@drag-end="onDragEnd"']) {
        assert.ok(home.includes(binding), binding);
    }
    // nicht neu laden, solange gezogen wird; Anordnung wird mit Layout und Vorlage gespeichert
    assert.match(home, /!this\.draggingSince && Date\.now\(\) - this\.loadedAt > RELOAD_MS/);
    assert.match(home, /saveWidgetLayout\(workspaceId, layoutOf\(items\), arrangement\)/);
    assert.match(home, /saveWidgetTemplate\(this\.workspaceId, layoutOf\(this\.items\), this\.arrangement\)/);
});

test('Suchfeld lädt seine Styles selbst (G1: eigene Datei, Feld und Knopf an der Unterkante)', () => {
    assert.match(src('module/ld-ordo/component/lo-search/index.js'), /import '\.\/lo-search\.scss';/);
    const scss = src('module/ld-ordo/component/lo-search/lo-search.scss');
    assert.match(scss, /^\.lo-search \{/m);
    assert.match(scss, /align-items: flex-end;/); // G1 nach Browser-Prüfung 27.12.: an der Unterkante (Meteor hält oben Platz frei)
    assert.doesNotMatch(src('module/ld-ordo/component/lo-search-hits/lo-search-hits.scss'), /^\.lo-search \{/m);
});

test('Meldung bei gescheitertem Speichern in beiden Sprachen', () => {
    for (const lang of ['de-DE', 'en-GB']) {
        const snippets = JSON.parse(src(`snippet/${lang}.json`));
        assert.ok(snippets['ld-ordo-insight'].widgets.orderSaveFailed, lang);
    }
});

test('Suche in der Akten-Kopfleiste: Feld und Knopf an der Unterkante wie lo-search (Build 6, 29.12.)', () => {
    const scss = src('module/ld-ordo/page/lo-workspace/lo-workspace.scss');
    const block = scss.slice(scss.indexOf('.ldd-workspace-frame__search .lo-workspace__search {'));
    assert.match(block.slice(0, 600), /align-items: flex-end;/);
    assert.match(block, /\.mt-field-label:empty/);
});
