'use strict';

const crypto = require('crypto');

const MAX_AGE_SECONDS = 300;

const sign = (secret, text) => crypto.createHmac('sha256', secret).update(text).digest('hex');

function same(a, b) {
  const x = Buffer.from(String(a));
  const y = Buffer.from(String(b));
  return x.length === y.length && crypto.timingSafeEqual(x, y);
}

/** Token made by App\Services\SocketService::token(): base64url(json).signature. Returns its data, or null. */
function readToken(secret, token) {
  const [body, signature, extra] = String(token || '').split('.');
  if (!body || !signature || extra !== undefined || !same(signature, sign(secret, `token.${body}`))) return null;
  try {
    const data = JSON.parse(Buffer.from(body, 'base64url').toString('utf8'));
    return data.exp > Date.now() / 1000 ? data : null;
  } catch {
    return null;
  }
}

/** Only Laravel knows the secret; the time limits the reuse of a captured request */
function isFromLaravel(secret, timestamp, signature, body) {
  const age = Math.abs(Date.now() / 1000 - Number(timestamp));
  return age <= MAX_AGE_SECONDS && same(signature || '', sign(secret, `emit.${timestamp}.${body}`));
}

module.exports = { sign, readToken, isFromLaravel };
