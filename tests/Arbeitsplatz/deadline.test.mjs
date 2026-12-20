import test from 'node:test';
import assert from 'node:assert/strict';
import { DEADLINE_STATUS, chunks, fetchDeadlines, shortDay, worstDeadline } from '../../src/Resources/app/administration/src/module/ld-ordo/deadline.js';

test('Ampel auf ldd-status abgebildet', () => {
    assert.deepEqual(DEADLINE_STATUS, { green: 'ok', yellow: 'warn', red: 'err' });
});

test('schlechteste Ampel: rot vor gelb vor grün, bei Gleichstand früherer Termin', () => {
    const green = { state: 'green', dueDate: '2027-01-10' };
    const yellowLate = { state: 'yellow', dueDate: '2027-01-20' };
    const yellowEarly = { state: 'yellow', dueDate: '2027-01-12' };
    assert.equal(worstDeadline([green, yellowLate, null, yellowEarly]), yellowEarly);
    assert.equal(worstDeadline([green, { state: 'red', dueDate: '2027-02-01' }]).state, 'red');
    assert.equal(worstDeadline([null, { state: 'unknown' }]), null);
    assert.equal(worstDeadline(undefined), null);
});

test('IDs in Päckchen, doppelte und leere entfernt', () => {
    assert.deepEqual(chunks(['a', 'b', 'a', '', null, 'c'], 2), [['a', 'b'], ['c']]);
    assert.deepEqual(chunks([]), []);
});

test('kurzes Datum', () => {
    assert.equal(shortDay('2027-01-05'), '05.01.');
    assert.equal(shortDay(null), '');
});

test('fetchDeadlines fasst Antworten zusammen und übersteht Fehler', async () => {
    const calls = [];
    const httpClient = {
        get: async (url, { params }) => {
            calls.push(params.positionIds);
            if (params.positionIds.split(',').includes('x1')) {
                throw new Error('500');
            }
            return { data: { deadlines: Object.fromEntries(params.positionIds.split(',').map((id) => [id, { state: 'green' }])) } };
        },
    };
    const ids = Array.from({ length: 201 }, (_, i) => `p${i}`);
    const result = await fetchDeadlines(httpClient, {}, [...ids, 'x1']);
    assert.equal(calls.length, 2);
    assert.equal(Object.keys(result).length, 200);
    assert.equal(result.p0.state, 'green');
});
