'use strict';

const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const DEFAULT_SERVER = 'https://stajtakipsistemi.com';
const SERVERS = Object.freeze([DEFAULT_SERVER, ...Array.from({ length: 7 }, (_, index) =>
  `https://tasarim${index + 2}.stajtakipsistemi.com`)]);
const AUTO_LOCK_MINUTES = Object.freeze([0, 5, 10, 15, 30]);
const PIN_PATTERN = /^[0-9]{4,8}$/;
const MAX_ATTEMPTS = 5;
const DELAY_MS = 30_000;

function normalizeServer(input) {
  const value = typeof input === 'string' ? input.trim().toLowerCase().replace(/\/$/, '') : '';
  if (!SERVERS.includes(value)) throw new Error('Listeden bir STS tasarımı seçin.');
  return value;
}

function partitionFor(server) {
  return `persist:sts-design-${SERVERS.indexOf(normalizeServer(server)) + 1}`;
}

function validPin(value) {
  return typeof value === 'string' && PIN_PATTERN.test(value);
}

class ConfigStore {
  constructor(directory) {
    this.file = path.join(directory, 'desktop-admin.json');
    this.data = { server: DEFAULT_SERVER, theme: 'light', autoLock: 0, pin: null, attempts: 0, retryAt: 0 };

    let contents;
    try {
      contents = fs.readFileSync(this.file, 'utf8');
    } catch (error) {
      if (error.code === 'ENOENT') return;
      throw error;
    }

    const stored = JSON.parse(contents);
    const pin = stored.pin;
    if (pin !== null && (!pin || typeof pin.salt !== 'string' || typeof pin.hash !== 'string'
      || !/^[a-f0-9]{32}$/.test(pin.salt) || !/^[a-f0-9]{128}$/.test(pin.hash))) {
      throw new Error('PIN kaydı okunamadı.');
    }
    if (!AUTO_LOCK_MINUTES.includes(stored.autoLock)
      || !Number.isInteger(stored.attempts) || stored.attempts < 0 || stored.attempts >= MAX_ATTEMPTS
      || !Number.isSafeInteger(stored.retryAt) || stored.retryAt < 0) {
      throw new Error('Uygulama ayarları okunamadı.');
    }
    // Eski sürümde kaydedilmiş özel adresler yeni oturumda kullanılamaz.
    let server = DEFAULT_SERVER;
    try { server = normalizeServer(stored.server); } catch { /* Varsayılan üretim adresi. */ }
    this.data = {
      server,
      theme: stored.theme === 'dark' ? 'dark' : 'light',
      autoLock: stored.autoLock,
      pin,
      attempts: stored.attempts,
      retryAt: stored.retryAt
    };
  }

  get server() { return this.data.server; }
  get theme() { return this.data.theme; }
  get autoLock() { return this.data.autoLock; }
  get hasPin() { return this.data.pin !== null; }
  get retryAt() { return this.data.retryAt; }

  write(changes) {
    const updated = { ...this.data, ...changes };
    const temporary = `${this.file}.${process.pid}.tmp`;
    fs.mkdirSync(path.dirname(this.file), { recursive: true, mode: 0o700 });
    try {
      fs.writeFileSync(temporary, JSON.stringify(updated, null, 2) + '\n', { mode: 0o600 });
      fs.renameSync(temporary, this.file);
    } finally {
      fs.rmSync(temporary, { force: true });
    }
    this.data = updated;
  }

  setTheme(theme) {
    if (!['light', 'dark'].includes(theme)) throw new Error('Geçersiz tema.');
    this.write({ theme });
  }

  saveSettings(server, autoLock) {
    if (!AUTO_LOCK_MINUTES.includes(autoLock)) throw new Error('Geçersiz otomatik kilit süresi.');
    this.write({ server: normalizeServer(server), autoLock: this.hasPin ? autoLock : 0 });
  }

  setPin(value) {
    if (!validPin(value)) throw new Error('PIN 4–8 rakamdan oluşmalıdır.');
    const salt = crypto.randomBytes(16);
    const hash = crypto.scryptSync(value, salt, 64).toString('hex');
    this.write({ pin: { salt: salt.toString('hex'), hash }, attempts: 0, retryAt: 0 });
  }

  clearPin() {
    this.write({ pin: null, autoLock: 0, attempts: 0, retryAt: 0 });
  }

  verifyPin(value) {
    const now = Date.now();
    if (now < this.retryAt) return { ok: false, retryAt: this.retryAt };
    if (!this.hasPin || !validPin(value)) return { ok: false, retryAt: 0 };

    const { salt, hash } = this.data.pin;
    const candidate = crypto.scryptSync(value, Buffer.from(salt, 'hex'), 64);
    if (crypto.timingSafeEqual(candidate, Buffer.from(hash, 'hex'))) {
      if (this.data.attempts || this.retryAt) this.write({ attempts: 0, retryAt: 0 });
      return { ok: true };
    }

    const attempts = this.data.attempts + 1;
    const retryAt = attempts === MAX_ATTEMPTS ? now + DELAY_MS : 0;
    this.write({ attempts: retryAt ? 0 : attempts, retryAt });
    return { ok: false, retryAt };
  }
}

module.exports = { ConfigStore, SERVERS, partitionFor, DEFAULT_SERVER, normalizeServer, validPin, AUTO_LOCK_MINUTES };
