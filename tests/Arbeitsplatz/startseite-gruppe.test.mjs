// Browser-Prüfung 27.12.: „Meine Aufgaben“ (Pflicht, beweglich) gehört in eine Gruppe; sonst schaltet jedes Ziehen auf „frei“.
import test from 'node:test';
import assert from 'node:assert/strict';
import { withGroups } from '../../src/Resources/app/administration/src/module/ld-ordo-insight/widget-model.js';

const groups = [{ id: 'ws1', title: 'Logistik' }, { id: 'general', title: 'Allgemein' }];

test('Feste Pflicht ohne Gruppe, bewegliche Pflicht im ersten Arbeitsplatz, Rest nach Arbeitsplatz oder Allgemein', () => {
    const items = withGroups([
        { id: 'now', required: true },
        { id: 'my', required: true, movable: true },
        { id: 'list', workspaceId: 'ws1' },
        { id: 'clock' },
    ], groups);
    assert.deepEqual(items.map((item) => [item.id, item.group]), [['now', null], ['my', 'ws1'], ['list', 'ws1'], ['clock', 'general']]);
});
