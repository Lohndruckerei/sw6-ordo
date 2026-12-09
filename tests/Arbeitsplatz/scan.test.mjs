// Scanner im Vollbild-Arbeitsplatz und im Leitstand (Ü3): Scan ohne Klick ins Feld, Säubern des Begriffs.
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    createScanReader, isEditable, isId, normalizeTerm,
} from '../../src/Resources/app/administration/src/module/ld-ordo/page/lo-workspace/scan.js';

/** Leser mit eigener Uhr; `type(text, gap)` tippt Zeichen im Abstand `gap` ms und danach Enter. */
function reader(options = {}) {
    const scans = [];
    let clock = 1000;
    const scan = createScanReader({ onScan: (term) => scans.push(term), now: () => clock, ...options });
    const key = (k, extra = {}) => scan.handle({ key: k, target: { tagName: 'BODY' }, ...extra });
    const type = (text, gap = 10, extra = {}) => {
        for (const char of text) {
            clock += gap;
            key(char, extra);
        }
        clock += gap;
        return key('Enter', extra);
    };
    return { scans, key, type, wait: (ms) => { clock += ms; } };
}

test('Säubern: Ränder, Steuerzeichen, Leerzeichen, „ß“ als Bindestrich', () => {
    assert.equal(normalizeTerm('  269453 - 1 '), '269453 - 1');
    assert.equal(normalizeTerm('269453\t-\r\n1'), '269453 - 1');
    assert.equal(normalizeTerm('269453ß1'), '269453-1');
    assert.equal(normalizeTerm('COMß409914'), 'COM-409914');
    assert.equal(normalizeTerm(null), '');
    assert.equal(normalizeTerm(269453), '269453');
});

test('ID: genau 32 Hex-Zeichen', () => {
    assert.equal(isId('0193a1b2c3d4e5f60718293a4b5c6d7e'), true);
    assert.equal(isId(' 0193A1B2C3D4E5F60718293A4B5C6D7E '), true);
    assert.equal(isId('269453'), false);
    assert.equal(isId('0193a1b2c3d4e5f60718293a4b5c6d7'), false, '31 Zeichen');
    assert.equal(isId('0193a1b2c3d4e5f60718293a4b5c6d7g'), false);
});

test('Eingabefelder: Text ja, Knöpfe und Häkchen nein', () => {
    assert.equal(isEditable({ tagName: 'INPUT', type: 'text' }), true);
    assert.equal(isEditable({ tagName: 'INPUT' }), true);
    assert.equal(isEditable({ tagName: 'INPUT', type: 'search' }), true);
    assert.equal(isEditable({ tagName: 'TEXTAREA' }), true);
    assert.equal(isEditable({ tagName: 'SELECT' }), true);
    assert.equal(isEditable({ tagName: 'DIV', isContentEditable: true }), true);
    assert.equal(isEditable({ tagName: 'INPUT', type: 'checkbox' }), false);
    assert.equal(isEditable({ tagName: 'BUTTON' }), false);
    assert.equal(isEditable({ tagName: 'BODY' }), false);
    assert.equal(isEditable(null), false);
});

test('Schnelle Folge mit Enter ist ein Scan, Enter gehört dazu', () => {
    const r = reader();
    assert.equal(r.type('269453-1'), true);
    assert.deepEqual(r.scans, ['269453-1']);
});

test('Scan mit Umschalt (Großbuchstaben) und „ß“ vom US-Leser', () => {
    const r = reader();
    r.key('Shift');
    r.type('COMß409914');
    assert.deepEqual(r.scans, ['COM-409914']);
});

test('Langsames Tippen ist kein Scan, Enter bleibt beim Knopf', () => {
    const r = reader();
    assert.equal(r.type('269453', 200), false);
    assert.deepEqual(r.scans, []);
});

test('Zu kurz (z. B. Tastenkürzel) ist kein Scan', () => {
    const r = reader();
    assert.equal(r.type('ab'), false);
    assert.deepEqual(r.scans, []);
});

test('Pause vor dem Scan: alte Zeichen fallen weg', () => {
    const r = reader();
    r.key('x');
    r.wait(2000);
    r.type('269453');
    assert.deepEqual(r.scans, ['269453']);
});

test('Pause vor Enter: kein Scan', () => {
    const r = reader();
    for (const char of '269453') {
        r.key(char);
    }
    r.wait(1000);
    assert.equal(r.key('Enter'), false);
    assert.deepEqual(r.scans, []);
});

test('Im Eingabefeld, mit Strg/Alt oder nach Tab: kein Scan', () => {
    const field = reader();
    field.type('269453-1', 10, { target: { tagName: 'INPUT', type: 'text' } });
    assert.deepEqual(field.scans, []);

    const ctrl = reader();
    ctrl.type('269453-1', 10, { ctrlKey: true });
    assert.deepEqual(ctrl.scans, []);

    const tab = reader();
    for (const char of '2694') {
        tab.key(char);
    }
    tab.key('Tab');
    assert.equal(tab.key('Enter'), false);
    assert.deepEqual(tab.scans, []);
});

test('Zwei Scans nacheinander', () => {
    const r = reader();
    r.type('269453-1');
    r.wait(500);
    r.type('269454-2');
    assert.deepEqual(r.scans, ['269453-1', '269454-2']);
});
