import assert from 'node:assert/strict';
import test from 'node:test';

import { createBatchChannelAuthorizer } from '../resources/js/broadcast-auth-batch.js';

function harness(respond) {
    const calls = [];
    let pendingFlush = null;
    const authorize = createBatchChannelAuthorizer({
        endpoint: 'https://app.test/broadcasting/auth/batch',
        headers: { 'X-CSRF-TOKEN': 'tok' },
        schedule: (fn) => { pendingFlush = fn; },
        fetchImpl: async (url, init) => {
            calls.push({ url, init, body: JSON.parse(init.body) });
            return respond(JSON.parse(init.body));
        },
    });
    return { authorize, calls, flush: () => pendingFlush && pendingFlush() };
}

function authorizeAsync(authorize, socketId, channelName) {
    return new Promise((resolve) => {
        authorize({ socketId, channelName }, (error, data) => resolve({ error, data }));
    });
}

const okResponse = (channels) => ({ ok: true, status: 200, json: async () => ({ channels }) });

test('banyak channel di tick yang sama dikirim dalam SATU request', async () => {
    const h = harness((body) => okResponse(Object.fromEntries(
        body.channel_names.map((name) => [name, { status: 200, auth: 'key:' + name }]),
    )));

    const results = [
        authorizeAsync(h.authorize, '1.1', 'private-invoices.1'),
        authorizeAsync(h.authorize, '1.1', 'private-invoices.2'),
        authorizeAsync(h.authorize, '1.1', 'private-App.Models.User.9'),
    ];
    h.flush();
    const settled = await Promise.all(results);

    assert.equal(h.calls.length, 1);
    assert.equal(h.calls[0].url, 'https://app.test/broadcasting/auth/batch');
    assert.equal(h.calls[0].init.headers['X-CSRF-TOKEN'], 'tok');
    assert.deepEqual(h.calls[0].body, {
        socket_id: '1.1',
        channel_names: ['private-invoices.1', 'private-invoices.2', 'private-App.Models.User.9'],
    });
    assert.deepEqual(settled.map((r) => r.data), [
        { auth: 'key:private-invoices.1' },
        { auth: 'key:private-invoices.2' },
        { auth: 'key:private-App.Models.User.9' },
    ]);
    settled.forEach((r) => assert.equal(r.error, null));
});

test('channel yang ditolak dapat error 403, channel lain tetap lolos', async () => {
    const h = harness(() => okResponse({
        'private-invoices.1': { status: 200, auth: 'k:1' },
        'private-invoices.2': { status: 403 },
    }));

    const ok = authorizeAsync(h.authorize, '1.1', 'private-invoices.1');
    const denied = authorizeAsync(h.authorize, '1.1', 'private-invoices.2');
    h.flush();

    assert.deepEqual((await ok).data, { auth: 'k:1' });
    const rejected = await denied;
    assert.equal(rejected.data, null);
    assert.equal(rejected.error.status, 403);
});

test('channel_data presence ikut diteruskan', async () => {
    const h = harness(() => okResponse({
        'presence-room.1': { status: 200, auth: 'k:p', channel_data: '{"user_id":1}' },
    }));

    const result = authorizeAsync(h.authorize, '1.1', 'presence-room.1');
    h.flush();

    assert.deepEqual((await result).data, { auth: 'k:p', channel_data: '{"user_id":1}' });
});

test('HTTP gagal menggagalkan semua channel di batch itu', async () => {
    const h = harness(() => ({ ok: false, status: 419, json: async () => ({}) }));

    const a = authorizeAsync(h.authorize, '1.1', 'private-invoices.1');
    const b = authorizeAsync(h.authorize, '1.1', 'private-invoices.2');
    h.flush();

    assert.equal((await a).error.status, 419);
    assert.equal((await b).error.status, 419);
});

test('socket_id berbeda dikirim di request terpisah', async () => {
    const h = harness((body) => okResponse(Object.fromEntries(
        body.channel_names.map((name) => [name, { status: 200, auth: body.socket_id }]),
    )));

    const a = authorizeAsync(h.authorize, '1.1', 'private-invoices.1');
    const b = authorizeAsync(h.authorize, '2.2', 'private-invoices.1');
    h.flush();

    assert.equal((await a).data.auth, '1.1');
    assert.equal((await b).data.auth, '2.2');
    assert.equal(h.calls.length, 2);
});
