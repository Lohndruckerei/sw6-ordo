// Stationen Stufe 3 „Rechte“ (Vertrag 1.23, admin-api.md 5.14): Schlüssel der Stationen, Auflösung, Zusatzstufen, Anzeige.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    buildExpansion, offeredSetupView, groupKeys, keyLabel, levelsOf, needsApply, stationKeys,
} from '../../src/Resources/app/administration/src/module/ld-ordo-station/rights-model.js';

const HANDOVER = { key: 'handover', label: { 'de-DE': 'Übergeben an die Produktion' }, privileges: ['ld_proba.release'] };
const stations = [
    { id: 'p1', name: 'Prüfen', privileges: { view: ['ld_proba.viewer'], edit: ['ld_proba.editor'], levels: [HANDOVER] } },
    { id: 'p2', name: 'Ausgang', privileges: { view: ['ld_proba.viewer'], edit: ['ld_proba.editor'], levels: [HANDOVER] } },
    { id: 'o1', name: 'Lagerprüfung', privileges: { view: ['ld_ordo.viewer'], edit: ['ld_ordo_position:update'], levels: [] } },
    { id: 'x', name: 'Alt', privileges: undefined },
];

test('Schlüssel aller Stationen mit Grundrecht, ohne Entity-Rechte', () => {
    assert.deepEqual(stationKeys(stations), ['ld_ordo.viewer', 'ld_proba.editor', 'ld_proba.release', 'ld_proba.viewer', 'order.viewer']);
    assert.deepEqual(stationKeys([]), ['ld_ordo.viewer', 'order.viewer']);
});

test('Auflösung wie Shopwares Rolleneditor, ohne den Schlüssel selbst', () => {
    const service = {
        getPrivilegesForAdminPrivilegeKeys: (keys) => [keys[0], `${keys[0].split('.')[0]}_x:read`],
        getRequiredPrivileges: () => ['language:read'],
    };
    const { expansion, required } = buildExpansion(service, ['ld_proba.viewer', 'ld_ordo.viewer']);
    assert.deepEqual(expansion, { 'ld_proba.viewer': ['ld_proba_x:read'], 'ld_ordo.viewer': ['ld_ordo_x:read'] });
    assert.deepEqual(required, ['language:read']);
});

test('Zusatzstufen eines Arbeitsplatzes einmal je Schlüssel, mit den Stationen', () => {
    assert.deepEqual(levelsOf(stations, ['p1', 'p2', 'o1']).map((level) => [level.key, level.stations]), [['handover', ['Prüfen', 'Ausgang']]]);
    assert.deepEqual(levelsOf(stations, ['o1']), []);
});

test('lesbare Namen aus den Rechte-Snippets', () => {
    const snippets = {
        'sw-privileges.additional_permissions.ld_proba.release': 'An die Produktion freigeben',
        'sw-privileges.permissions.ld_proba.label': 'Proba',
        'sw-privileges.roles.viewer': 'Ansehen',
    };
    const has = (key) => key in snippets;
    const text = (key) => snippets[key];
    assert.equal(keyLabel('ld_proba.release', has, text), 'An die Produktion freigeben');
    assert.equal(keyLabel('ld_proba.viewer', has, text), 'Proba: Ansehen');
    assert.equal(keyLabel('ld_fremd.viewer', has, text), 'ld_fremd.viewer');
    assert.equal(keyLabel('ld_ordo_position:update', has, text), 'ld_ordo_position:update');
});

test('Gruppen je Plugin, Entity-Rechte unter „other“', () => {
    const groups = groupKeys(['ld_ordo.viewer', 'ld_proba.editor', 'ld_ordo_position:update', 'ld_proba.viewer'], (key) => key.toUpperCase());
    assert.deepEqual(groups.map((group) => [group.plugin, group.items.map((item) => item.key)]),
        [['ordo', ['ld_ordo.viewer']], ['proba', ['ld_proba.editor', 'ld_proba.viewer']], ['other', ['ld_ordo_position:update']]]);
});

test('Übernahme nötig nur bei verwalteter Rolle ohne Gleichstand', () => {
    assert.equal(needsApply([{ managed: false, inSync: false }, { managed: true, inSync: true }]), false);
    assert.equal(needsApply([{ managed: true, inSync: false }]), true);
});

test('F3-Nachtrag: angebotene setup_view-Schlüssel kommen in die Auflösung (5.29.3)', () => {
    const service = {
        getPrivilegesForAdminPrivilegeKeys: (keys) => [`${keys[0].split('.')[0]}_settings:read`],
        getPrivilegesMappings: () => [
            { key: 'ld_proba', roles: { viewer: {}, setup_view: {} } },
            { key: 'ld_neu', roles: { setup_view: {} } },
            { key: 'product', roles: { viewer: {} } },
        ],
    };
    assert.deepEqual(offeredSetupView(service), ['ld_neu.setup_view', 'ld_proba.setup_view']);
    assert.deepEqual(offeredSetupView({}), []);
    const { expansion } = buildExpansion(service, ['ld_ordo.viewer']);
    assert.deepEqual(Object.keys(expansion), ['ld_ordo.viewer', 'ld_neu.setup_view', 'ld_proba.setup_view']);
    assert.deepEqual(expansion['ld_neu.setup_view'], ['ld_neu_settings:read']);
});

