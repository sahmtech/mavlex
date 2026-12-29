'use strict';

const { test, before, after } = require('node:test');
const assert = require('node:assert');
const { io: connect } = require('socket.io-client');
const { WebSocket } = require('ws'); // installed with socket.io
const { createServer } = require('../server');
const { sign } = require('../auth');

const secret = 'test-secret-test-secret-test-secret!';
let app;
let url;
const clients = [];

const token = (data, key = secret) => {
  const body = Buffer.from(JSON.stringify({ exp: Date.now() / 1000 + 60, ...data })).toString('base64url');
  return `${body}.${sign(key, `token.${body}`)}`;
};

/** Resolves with the connected client, or with the reason of the refusal */
const open = (auth) => new Promise((resolve) => {
  const client = connect(url, { auth, reconnection: false, transports: ['websocket'] });
  clients.push(client);
  client.received = [];
  client.onAny((event, data) => client.received.push([event, data]));
  client.on('ready', () => resolve(client));
  client.on('connect_error', (e) => resolve(e.message));
});

const emit = (events, { key = secret, at = Math.floor(Date.now() / 1000), raw } = {}) => {
  const body = raw ?? JSON.stringify({ events });
  return fetch(`${url}/emit`, {
    method: 'POST',
    body,
    headers: { 'X-Socket-Timestamp': at, 'X-Socket-Signature': sign(key, `emit.${at}.${body}`) },
  });
};

const wait = (ms) => new Promise((r) => { setTimeout(r, ms); });
const orders = (client) => client.received.filter(([event]) => event.startsWith('order.'));

before(async () => {
  app = createServer({ secret, closeGraceMs: 300 });
  await new Promise((r) => { app.server.listen(0, '127.0.0.1', r); });
  url = `http://127.0.0.1:${app.server.address().port}`;
});

after(() => {
  clients.forEach((c) => c.close());
  app.io.close();
});

test('a connection without a valid token is refused', async () => {
  assert.equal(await open({}), 'unauthorized');
  assert.equal(await open({ token: token({ user_id: 1, locations: [1] }, 'another-secret') }), 'unauthorized');
  assert.equal(await open({ token: token({ user_id: 1, locations: [1], exp: 1 }) }), 'unauthorized');
  // Data changed after it was signed
  const [, signature] = token({ user_id: 1, locations: [1] }).split('.');
  const body = Buffer.from(JSON.stringify({ user_id: 1, locations: [2], exp: 9999999999 })).toString('base64url');
  assert.equal(await open({ token: `${body}.${signature}` }), 'unauthorized');
});

test('a device cannot listen to a branch that is not in its token', async () => {
  assert.equal(await open({ token: token({ user_id: 1, locations: [1] }), location_id: 2 }), 'location_denied');
});

test('an event reaches the devices of its branch only', async () => {
  const one = await open({ token: token({ user_id: 1, locations: [1, 2] }), location_id: 1 });
  const two = await open({ token: token({ user_id: 2, locations: [2] }) });
  const response = await emit([{ room: 'location:1', event: 'order.created', data: { order_id: 5 } }]);
  assert.deepEqual(await response.json(), { sent: 1 });
  await wait(150);
  assert.deepEqual(orders(one), [['order.created', { order_id: 5 }]]);
  assert.deepEqual(orders(two), []);

  // A device cannot send events, nor join another branch
  two.emit('join', 'location:1');
  two.emit('order.created', { order_id: 9 });
  await wait(100);
  assert.equal(orders(one).length, 1);
});

test('events are accepted from Laravel only', async () => {
  const events = [{ room: 'location:1', event: 'order.created', data: {} }];
  assert.equal((await emit(events, { key: 'wrong' })).status, 401);
  assert.equal((await emit(events, { at: 1000 })).status, 401);
  assert.equal((await fetch(`${url}/emit`, { method: 'POST', body: '{}' })).status, 401);
  assert.equal((await emit([{ room: '', event: 'x' }])).status, 422);
  assert.equal((await emit(null, { raw: 'not json' })).status, 422);
});

test('a device is disconnected when its token expires', async () => {
  const client = await open({ token: token({ user_id: 1, locations: [1], exp: Date.now() / 1000 + 0.4 }) });
  assert.equal(client.connected, true);
  await wait(800);
  assert.equal(client.connected, false);
  assert.ok(client.received.some(([event]) => event === 'token.expired'));
});

test('on expiry the app closes the connection, and one that does not is closed by the server', async () => {
  const { port } = app.server.address();
  const expire = (closes) => new Promise((resolve, reject) => {
    const ws = new WebSocket(`ws://127.0.0.1:${port}/socket.io/?EIO=4&transport=websocket`);
    const auth = JSON.stringify({ token: token({ user_id: 1, locations: [1], exp: Date.now() / 1000 + 0.2 }) });
    let left;
    ws.addEventListener('message', ({ data }) => {
      if (data[0] === '0') ws.send(`40${auth}`);
      if (data === '41') {
        left = Date.now();
        if (closes) ws.close();
      }
    });
    ws.addEventListener('close', () => resolve(Date.now() - left));
    ws.addEventListener('error', reject);
  });
  const [silent, polite] = await Promise.all([expire(false), expire(true)]);
  assert.ok(silent >= 250, `closed after ${silent} ms`);
  assert.ok(polite < 250, `closed after ${polite} ms`);
});

test('support events reach the business of the ticket and the support team only', async () => {
  const client = await open({ token: token({ user_id: 11, business_id: 7, locations: [1] }), location_id: 1 });
  const other = await open({ token: token({ user_id: 12, business_id: 8, locations: [2] }) });
  const agent = await open({ token: token({ user_id: 13, business_id: 1, locations: [3], support: true }) });
  const pretender = await open({ token: token({ user_id: 14, business_id: 9, locations: [4], support: 'true' }) });
  await emit([
    { room: 'business:7', event: 'support.ticket', data: { ticket_id: 1 } },
    { room: 'support', event: 'support.ticket', data: { ticket_id: 1 } },
  ]);
  await wait(150);
  const count = (c) => c.received.filter(([event]) => event === 'support.ticket').length;
  assert.deepEqual([client, other, agent, pretender].map(count), [1, 0, 1, 0]);
});
