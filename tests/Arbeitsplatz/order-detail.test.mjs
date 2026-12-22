// Akte `ld.ordo.detail` aus jedem Arbeitsplatz (Befund Buchhaltung 22.12., DESIGN.md 7.46, E-1): Hinweis statt Umleitung, Akte im Rahmen.
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { detailTarget } from '../../src/Resources/app/administration/src/module/ld-ordo/page/lo-order-detail/detail-target.js';

const ID = '0192aaaaaaaaaaaaaaaaaaaaaaaaaaaa';

test('ohne Ordo-Leserecht eine Hinweiszeile, nie eine Umleitung', () => {
    assert.deepEqual(detailTarget({ canRead: false, workspaceOnly: true, id: ID }), { kind: 'note' });
    assert.deepEqual(detailTarget({ canRead: false, workspaceOnly: false, id: ID }), { kind: 'note' });
});

test('Arbeitsplatz-Benutzer ohne eigenen Bereich (Buchhaltung): Akte im Rahmen, Abfrage bleibt', () => {
    assert.deepEqual(
        detailTarget({ canRead: true, workspaceOnly: true, area: null, id: ID, query: { position: 'p1' } }),
        { kind: 'frame', to: { name: 'ld.ordo.workspaceOrder', params: { area: 'service', id: ID }, query: { position: 'p1' } } },
    );
});

test('Arbeitsplatz-Benutzer mit Bereich und Akten-Fenster bleiben im Rahmen', () => {
    assert.equal(detailTarget({ canRead: true, workspaceOnly: true, area: 'shipping', id: ID }).to.params.area, 'shipping');
    assert.equal(detailTarget({ canRead: true, workspaceOnly: false, fileWindow: true, id: ID }).kind, 'frame');
});

test('volle Administration (Admin, Chef): Seite mit Shopware-Menü', () => {
    assert.deepEqual(detailTarget({ canRead: true, workspaceOnly: false, id: ID }), { kind: 'page' });
});
