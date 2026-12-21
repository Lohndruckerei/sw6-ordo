// Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11): Layout, Leisten-Zähler, Uhr, Countdown, Suche.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    addWidget, applySettings, isoWeek, layoutOf, NOW, otherWork, removeWidget, remaining, reorder, resizeWidget, searchTarget, widgetId, withNav,
} from '../../src/Resources/app/administration/src/module/ld-ordo-insight/widget-model.js';

const now = { id: NOW, key: NOW, kind: 'tile', size: 'M', sizes: ['M', 'L'], required: true, settings: {},
    data: { value: 2, rows: [{ label: 'Lagerprüfung', value: 2, warn: 0, stationId: 's1', to: { name: 'x' } }],
        foreignStations: [{ id: 'p1', name: 'Datenprüfung' }, { id: 'p2', name: 'Leer' }] } };
const clock = { id: 'ordo.clock', key: 'ordo.clock', kind: 'clock', size: 'S', sizes: ['S', 'M'], settings: {} };

test('Layout zum Speichern', () => {
    assert.deepEqual(layoutOf([now, { ...clock, size: 'm', settings: { a: 1 } }]),
        [{ key: NOW, size: 'M', settings: {} }, { key: 'ordo.clock', size: 'M', settings: { a: 1 } }]);
});

test('Hinzufügen, Entfernen, Größe, Einstellungen', () => {
    let items = [now];
    items = addWidget(items, { key: 'ordo.clock', kind: 'clock', size: 'S', sizes: ['S', 'M'], settings: [] }, 'm');
    assert.equal(items.length, 2);
    assert.equal(items[1].size, 'M');
    assert.equal(addWidget(items, { key: 'ordo.clock', sizes: ['S'] }).length, 2, 'nicht doppelt');
    assert.equal(addWidget(items, { key: NOW, required: true }).length, 2, 'Pflicht nicht doppelt');
    items = addWidget(items, { key: 'ordo.station', kind: 'station', sizes: ['S'] }, null, { stationId: 'a' });
    items = addWidget(items, { key: 'ordo.station', kind: 'station', sizes: ['S'] }, null, { stationId: 'b' });
    assert.deepEqual(items.map((i) => i.id), [NOW, 'ordo.clock', 'ordo.station#a', 'ordo.station#b']);
    assert.equal(widgetId('ordo.station', { stationId: 'a' }), 'ordo.station#a');
    items = resizeWidget(items, 'ordo.clock', 'l');
    assert.equal(items[1].size, 'M', 'L nicht erlaubt');
    items = resizeWidget(items, 'ordo.clock', 's');
    assert.equal(items[1].size, 'S');
    items = applySettings(items, 'ordo.clock', { x: true });
    assert.deepEqual(items[1].settings, { x: true });
    assert.equal(removeWidget(items, NOW).length, 4, 'Jetzt zu tun bleibt');
    assert.equal(removeWidget(items, 'ordo.clock').length, 3);
});

test('Reihenfolge aus dem Raster, Pflicht vorn', () => {
    const b = { id: 'b', key: 'b' };
    const result = reorder([now, clock, b], [{ id: 'b' }, { id: NOW }]);
    assert.deepEqual(result.map((i) => i.id), [NOW, 'b', 'ordo.clock']);
});

test('Zähler der Leiste in „Jetzt zu tun“ und Stations-Widgets', () => {
    const nav = { workspaces: [{ stations: [
        { id: 'p1', count: 5, warn: true, to: { name: 'ld.proba.workspace' }, label: 'Datenprüfung' },
        { id: 'p2', count: 0, to: { name: 'y' } },
        { id: 's1', count: 2, to: { name: 'ld.ordo.station.queue', params: { stationId: 's1' }, query: { ws: 'w' } } },
    ] }] };
    const station = { id: 'ordo.station#p1', key: 'ordo.station', kind: 'station', stationId: 'p1', data: null, to: null };
    const [mixedNow, mixedStation] = withNav([now, station], nav);
    assert.equal(mixedNow.data.value, 7);
    assert.equal(mixedNow.data.state, 'warn');
    assert.deepEqual(mixedNow.data.rows.map((r) => r.label), ['Datenprüfung', 'Lagerprüfung']);
    assert.deepEqual(mixedNow.data.rows[1].to.query, { ws: 'w' });
    assert.equal(mixedStation.data.value, 5);
    assert.equal(mixedStation.to.name, 'ld.proba.workspace');
    assert.deepEqual(withNav([clock], null), [clock]);
});

test('Volltest 2 A-1/A-2: Infolisten zählen nicht in „Jetzt zu tun“ und sind grau', () => {
    const nav = { workspaces: [{ stations: [
        { id: 'p1', count: 10, warn: true, info: true, to: { name: 'ld.vectura.dispatch' }, label: 'Heute versendet' },
        { id: 's1', count: 2, to: { name: 'x' } },
    ] }] };
    const station = { id: 'ordo.station#p1', key: 'ordo.station', kind: 'station', stationId: 'p1', data: null, to: null };
    const [mixedNow, mixedStation] = withNav([now, station], nav);
    assert.equal(mixedNow.data.value, 2, 'nur die Arbeit an s1');
    assert.deepEqual(mixedNow.data.rows.map((r) => r.label), ['Lagerprüfung']);
    assert.equal(mixedStation.data.value, 10);
    assert.equal(mixedStation.data.state, 'muted');
});

test('Kalenderwoche und Restzeit', () => {
    assert.equal(isoWeek(new Date(2026, 11, 16)), 51);
    assert.equal(isoWeek(new Date(2027, 0, 1)), 53);
    assert.equal(isoWeek(new Date(2026, 0, 1)), 1);
    const at = new Date('2026-12-16T10:30:00+01:00');
    assert.equal(remaining('2026-12-16T17:00:00+01:00', at), '6 Std. 30 Min.');
    assert.equal(remaining('2026-12-18T17:00:00+01:00', at), '2 Tage 6 Std.');
    assert.equal(remaining('2026-12-16T10:00:00+01:00', at), 'jetzt');
    assert.equal(remaining(null, at), null);
    assert.equal(remaining('2026-12-16T11:00:00+01:00', at, false), '30 min');
});

test('Schnellsuche', () => {
    assert.deepEqual(searchTarget(' rt-12 '), { name: 'ld.ordo.returns', query: { term: 'RT-12' } });
    assert.deepEqual(searchTarget('AF-3'), { name: 'ld.ordo.inquiries', query: { term: 'AF-3' } });
    assert.deepEqual(searchTarget('260163-2'), { name: 'ld.ordo.list', query: { term: '260163-2' } });
    assert.equal(searchTarget('  '), null);
});

test('G-5: Meine Aufgaben zeigt die Arbeit fremder Stationen und „Mir zugewiesen“ aus „Jetzt zu tun“', () => {
    const items = [{ key: NOW, data: {
        foreignStations: [{ id: 'proba-1' }, { id: 'vectura-1' }],
        rows: [
            { label: 'Datenprüfung', value: 8, stationId: 'proba-1' },
            { label: 'Zu versenden', value: 0, stationId: 'vectura-1' },
            { label: 'Bestellen', value: 2, stationId: 'ordo-1' },
            { label: 'Mir zugewiesen', value: 1, stationId: null },
        ],
    } }];
    assert.deepEqual(otherWork(items).map((row) => row.label), ['Datenprüfung', 'Mir zugewiesen']);
    assert.deepEqual(otherWork([]), []);
});
