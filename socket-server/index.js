'use strict';

require('dotenv').config({ path: `${__dirname}/.env` });

const { createServer } = require('./server');

const port = Number(process.env.PORT || 3001);
const host = process.env.HOST || '127.0.0.1';
const origins = (process.env.CORS_ORIGINS || '').split(',').map((s) => s.trim()).filter(Boolean);

const { server, io } = createServer({ secret: process.env.SOCKET_SECRET, origins });
server.listen(port, host, () => console.log(`Socket server on http://${host}:${port}`));

const stop = () => io.close(() => process.exit(0));
process.on('SIGINT', stop);
process.on('SIGTERM', stop);
