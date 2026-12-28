'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { ConfigStore, SERVERS, partitionFor, normalizeServer } = require('../src/config-store');
const { checkLatest, compareRelease, installation, RELEASE_PAGE } = require('../src/releases');

function profile(t) {
  const dir = fs.mkdtempSync(path.join(__dirname, '.profile-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  return dir;
}

test('Yalnız sekiz üretim adresi kabul edilir ve her biri ayrı bir oturum kullanır', () => {
  assert.deepEqual(SERVERS, ['https://stajtakipsistemi.com',
    ...[2,3,4,5,6,7,8].map(n => `https://tasarim${n}.stajtakipsistemi.com`)]);
  assert.equal(new Set(SERVERS.map(partitionFor)).size, 8);
  for (const url of SERVERS) assert.equal(normalizeServer(url + '/'), url);
  for (const url of [null, 1, 'http://localhost', 'https://test.stajtakipsistemi.com',
    'https://tasarim9.stajtakipsistemi.com', 'http://stajtakipsistemi.com',
    SERVERS[0] + ':443', SERVERS[0] + '/login', SERVERS[0] + '.example.org',
    SERVERS[1] + '?a=1', SERVERS[2] + '#x', 'https://user@stajtakipsistemi.com']) {
    assert.throws(() => normalizeServer(url));
    assert.throws(() => partitionFor(url));
  }
});

test('Tema ve PIN saklanır, önceki sürümün özel adresi kullanılmaz', t => {
  const dir = profile(t);
  const config = new ConfigStore(dir);
  config.setPin('0416');
  config.setTheme('dark');
  config.saveSettings(SERVERS[7], 10);
  assert.throws(() => config.setTheme('invalid'));
  assert.throws(() => config.saveSettings(SERVERS[0], 1));
  const saved = new ConfigStore(dir);
  assert.equal(saved.server, SERVERS[7]);
  assert.equal(saved.theme, 'dark');
  assert.equal(saved.autoLock, 10);
  const old = JSON.parse(fs.readFileSync(config.file));
  old.server = 'https://example.org';
  delete old.theme;
  fs.writeFileSync(config.file, JSON.stringify(old));
  const migrated = new ConfigStore(dir);
  assert.equal(migrated.theme, 'light');
  assert.equal(migrated.server, SERVERS[0]);
  assert.ok(migrated.verifyPin('0416').ok);
});

test('PIN deneme sınırı yeniden açılışta korunur', t => {
  const dir = profile(t);
  const config = new ConfigStore(dir);
  config.setPin('0123');
  for (let i = 0; i < 5; i++) assert.equal(config.verifyPin('0000').ok, false);
  assert.ok(new ConfigStore(dir).verifyPin('0123').retryAt > Date.now());
});

test('Kurulu ve taşınabilir paketler işletim sistemine göre ayrılır', () => {
  assert.equal(installation('win32', true, {}), 'nsis');
  for (const key of ['PORTABLE_EXECUTABLE_FILE', 'PORTABLE_EXECUTABLE_DIR']) {
    assert.equal(installation('win32', true, { [key]: 'example' }), 'portable');
  }
  assert.equal(installation('win32', false, {}), 'development');
  assert.equal(installation('linux', true, {}), 'linux');
  assert.equal(installation('linux', true, {APPIMAGE:'/tmp/STS.AppImage'}), 'appimage');
  assert.equal(installation('darwin', true, {}), 'mac');
  assert.equal(installation('darwin', false, {}), 'development');
});

const release = { tag_name: 'v2.10.0', draft: false, prerelease: false };
test('Sürüm karşılaştırması sayısaldır, taslak ve ön sürüm bildirilmez', () => {
  for (const prefix of ['', 'v', 'desktop-v', 'sts-desktop-v']) {
    const next = compareRelease('2.9.9', { ...release, tag_name: prefix + '2.10.0' });
    assert.deepEqual(next, { status: 'available', latest: '2.10.0' });
  }
  for (const version of ['2.10.0', '2.10.1', '3.0.0']) {
    assert.equal(compareRelease(version, release).status, 'current');
  }
  for (const invalid of [{ draft: true }, { prerelease: true }, { tag_name: 'v3.0.0-rc' },
    { tag_name: 'v3.0.0/invalid' }, { tag_name: 'other-v9.0.0' }, { tag_name: null }]) {
    assert.equal(compareRelease('2.0.0', { ...release, ...invalid }).status, 'unavailable');
  }
});

test('Sabit GitHub adresi kullanılır, yanıttan indirme bağlantısı alınmaz', async () => {
  let target, options;
  const result = await checkLatest('2.0.0', async (url, opts) => {
    target = url;
    options = opts;
    return Response.json({ ...release, html_url: 'https://example.org/' });
  });
  assert.equal(target, 'https://api.github.com/repos/curoc1/Staj-Takip-Sistemi/releases/latest');
  assert.equal(options.redirect, 'error');
  assert.equal(options.credentials, 'omit');
  assert.ok(options.signal instanceof AbortSignal);
  assert.equal(RELEASE_PAGE, 'https://github.com/curoc1/Staj-Takip-Sistemi/releases/latest');
  assert.deepEqual(result, { status: 'available', latest: '2.10.0' });
});

test('GitHub erişim, yanıt ve ağ hataları kullanıcı durumuna dönüştürülür', async () => {
  for (const [status, expected] of [[404, 'unavailable'], [403, 'limited'], [429, 'limited'], [503, 'error']]) {
    assert.equal((await checkLatest('2.0.0', async () => new Response('', { status }))).status, expected);
  }
  assert.equal((await checkLatest('2.0.0', async () => new Response('<html>'))).status, 'error');
  assert.equal((await checkLatest('2.0.0', async () => { throw Error('timeout'); })).status, 'error');
});
