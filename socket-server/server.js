'use strict';

const http = require('http');
const { Server } = require('socket.io');
const { readToken, isFromLaravel } = require('./auth');

const MAX_BODY = 256 * 1024;
const CLOSE_GRACE_MS = 5000;

function readBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = [];
    let size = 0;
    req.on('data', (chunk) => {
      size += chunk.length;
      if (size > MAX_BODY) {
        reject(new Error('too large'));
        req.destroy();
        return;
      }
      chunks.push(chunk);
    });
    req.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
    req.on('error', reject);
  });
}

function createServer({ secret, origins = [], closeGraceMs = CLOSE_GRACE_MS }) {
  if (!secret || secret.length < 32) throw new Error('SOCKET_SECRET must have at least 32 characters');

  const reply = (res, status, data) => {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(data));
  };

  const server = http.createServer(async (req, res) => {
    const path = req.url.split('?')[0];
    if (req.method === 'GET' && path === '/health') return reply(res, 200, { ok: true });
    if (req.method !== 'POST' || path !== '/emit') return reply(res, 404, { error: 'not_found' });

    let body;
    try {
      body = await readBody(req);
    } catch {
      return undefined;
    }
    if (!isFromLaravel(secret, req.headers['x-socket-timestamp'], req.headers['x-socket-signature'], body)) {
      return reply(res, 401, { error: 'invalid_signature' });
    }
    try {
      const { events } = JSON.parse(body);
      for (const { room, event, data } of events) {
        // An empty room would reach every connected device
        if (typeof room !== 'string' || !room || typeof event !== 'string' || !event) throw new Error('invalid event');
      }
      for (const { room, event, data } of events) io.to(room).emit(event, data);
      return reply(res, 200, { sent: events.length });
    } catch {
      return reply(res, 422, { error: 'invalid_events' });
    }
  });

  // Browsers are limited to the configured sites; mobile and desktop apps send no Origin
  const io = new Server(server, { cors: { origin: origins }, maxHttpBufferSize: 16 * 1024 });

  io.use((socket, next) => {
    const user = readToken(secret, socket.handshake.auth.token);
    if (!user) return next(new Error('unauthorized'));

    const wanted = socket.handshake.auth.location_id;
    const locations = wanted == null ? user.locations : user.locations.filter((id) => id === Number(wanted));
    if (wanted != null && !locations.length) return next(new Error('location_denied'));

    socket.data.user = user;
    socket.data.rooms = [
      `user:${user.user_id}`,
      ...(user.business_id ? [`business:${user.business_id}`] : []),
      ...(user.support === true ? ['support'] : []),
      ...locations.map((id) => `location:${id}`),
    ];
    return next();
  });

  io.on('connection', (socket) => {
    const { user, rooms } = socket.data;
    socket.join(rooms);
    socket.emit('ready', { rooms });

    // The app asks Laravel for a new token and connects again, so a blocked user does not stay connected
    const timer = setTimeout(() => {
      socket.emit('token.expired');
      // The app closes the connection itself. Closing it here at the same moment makes the Dart client close
      // a closed WebSocket, an error that it does not catch (WebSocketConnectionClosed)
      const { conn } = socket;
      socket.disconnect();
      const force = setTimeout(() => conn.close(), closeGraceMs);
      conn.once('close', () => clearTimeout(force));
    }, Math.max(0, user.exp * 1000 - Date.now()));
    socket.on('disconnect', () => clearTimeout(timer));
  });

  return { server, io };
}

module.exports = { createServer };
