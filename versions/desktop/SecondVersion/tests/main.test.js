'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { EventEmitter } = require('node:events');
const { createRequire } = require('node:module');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { pathToFileURL } = require('node:url');
const { SERVERS, partitionFor } = require('../src/config-store');
const { RELEASE_PAGE } = require('../src/releases');

// Ana süreci gerçek ağ, kullanıcı profili, yazıcı veya pencere olmadan çalıştır.
async function launch(t, portable = false) {
  const root = path.resolve(__dirname, '..');
  const dir = fs.mkdtempSync(path.join(__dirname, '.desktop-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  const handlers = new Map();
  const profiles = new Map();
  const external = [];
  const views = [];
  let sender;
  let checks = 0;
  let printed = 0;
  let quit = false;
  const app = Object.assign(new EventEmitter(), {
    isPackaged: true, whenReady: async () => {}, requestSingleInstanceLock: () => true,
    getPath: () => dir, getVersion: () => '2.0.0', setName() {}, setAppUserModelId() {},
    quit() { quit = true; }
  });
  const electron = {
    app, Menu: { setApplicationMenu() {} }, nativeTheme: {}, powerMonitor: new EventEmitter(),
    shell: { openExternal: async url => external.push(url) },
    ipcMain: { handle: (name, action) => handlers.set(name, action) },
    dialog: {
      showSaveDialog: async () => ({ filePath: path.join(dir, 'output.pdf') }),
      showMessageBox: async () => ({ response: 1 }),
      showErrorBox() { assert.fail('Uygulama başlatılamadı'); }
    },
    session: {
      fromPartition(id) {
        if (!profiles.has(id)) profiles.set(id, Object.assign(new EventEmitter(), {
          id, clears: 0, setPermissionCheckHandler() {}, setPermissionRequestHandler() {},
          webRequest: { onBeforeRequest(filter, listener) { this.check = listener; } },
          async closeAllConnections() {}, async clearData() { this.clears++; },
          async clearAuthCache() {}, cookies: { async flushStore() {} }
        }));
        return profiles.get(id);
      }
    },
    BrowserWindow: class extends EventEmitter {
      constructor() {
        super();
        this.contentView = { addChildView() {}, removeChildView() {} };
        this.webContents = sender = Object.assign(new EventEmitter(), {
          setWindowOpenHandler() {}, send() {}, focus() {},
          mainFrame: { url: pathToFileURL(path.join(root, 'renderer/shell.html')).href }
        });
      }
      getContentSize() { return [1280, 840]; }
      isDestroyed() { return false; }
      isMaximized() { return false; }
      async loadFile() {}
    },
    WebContentsView: class {
      constructor({ webPreferences }) {
        this.preferences = webPreferences;
        views.push(this);
        this.webContents = Object.assign(new EventEmitter(), {
          navigationHistory: { canGoBack: () => false, canGoForward: () => false },
          setWindowOpenHandler() {}, getURL() { return this.url; },
          async loadURL(url) { this.url = url; this.emit('did-navigate', {}, url, 200); },
          isDestroyed() { return this.closed; },
          close() { this.closed = true; this.emit('destroyed'); },
          print(opts, callback) { printed++; callback(true); },
          async printToPDF() { return Buffer.from('PDF'); }
        });
      }
      setBounds() {}
      setVisible(value) { this.visible = value; }
    }
  };
  const requireMain = createRequire(path.join(root, 'main.js'));
  const context = vm.createContext({
    __dirname: root, URL, AbortController, setTimeout, clearTimeout, performance, setInterval() {},
    process: { platform: 'win32', env: portable ? { PORTABLE_EXECUTABLE_DIR: dir } : {} },
    require: name => name === 'electron' ? electron : requireMain(name),
    fetch: async () => new Response('OK')
  });
  // releases.js normalde ana sürecin fetch işlevini kullanır.
  const releases = { ...require('../src/releases'), checkLatest: async () => {
    checks++;
    return { status: 'available', latest: '2.1.0' };
  } };
  const load = context.require;
  context.require = name => name === './src/releases' ? releases : load(name);
  vm.runInContext(fs.readFileSync(path.join(root, 'main.js'), 'utf8'), context);
  await new Promise(resolve => setImmediate(resolve));
  assert.equal(quit, false);
  const event = { sender, senderFrame: sender.mainFrame };
  const invoke = (name, input, from = event) => handlers.get('shell:' + name)(from, input);
  await invoke('layout', 100);
  return { invoke, profiles, views, dir, external, checks: () => checks, printed: () => printed };
}

test('Tasarım geçişi iki oturumu temizler, görünümü değiştirir ve doğru giriş ekranını açar', async t => {
  const { invoke, profiles, views } = await launch(t);
  const first = views[0];
  assert.equal(first.preferences.sandbox, true);
  assert.equal(first.preferences.nodeIntegration, false);
  assert.equal(first.preferences.contextIsolation, true);
  assert.ok(first.visible);
  await invoke('set-overlay-open', true);
  assert.equal(first.visible, false);
  assert.ok((await invoke('settings', { server: 'https://example.org', autoLock: 0 })).error);
  assert.equal(first.webContents.closed, undefined);
  for (const index of [1, 0]) {
    const server = SERVERS[index];
    await invoke('set-overlay-open', true);
    assert.equal(await invoke('settings', { server, autoLock: 0 }), undefined);
    await invoke('set-overlay-open', false);
    assert.equal(views.at(-2).webContents.closed, true);
    assert.equal(views.at(-1).webContents.url, server + '/login');
    assert.equal(views.at(-1).preferences.session.id, partitionFor(server));
    assert.equal((await invoke('get-state')).server, server);
  }
  for (const profile of profiles.values()) {
    assert.equal(profile.clears, 2);
    assert.equal(profile.listenerCount('will-download'), 1);
    profile.webRequest.check({ url: SERVERS[0] }, ({ cancel }) => {
      assert.equal(cancel, profile.id !== partitionFor(SERVERS[0]));
    });
  }
});

test('Temizleme hatasında yeni sunucuya geçilmez', async t => {
  const { invoke, views } = await launch(t);
  views[0].preferences.session.clearData = async () => { throw Error('failed'); };
  await invoke('set-overlay-open', true);
  assert.ok((await invoke('settings', { server: SERVERS[2], autoLock: 0 })).error);
  assert.equal((await invoke('get-state')).server, SERVERS[0]);
  assert.equal(views.length, 1);
});

test('Gezinme, PDF ve yazdırma çalışır, PIN kilidi erişimi keser', async t => {
  const { invoke, views, dir, printed } = await launch(t);
  await invoke('navigate', '/reports');
  assert.equal(views[0].webContents.url, SERVERS[0] + '/reports');
  await invoke('output', 'pdf');
  assert.equal(fs.readFileSync(path.join(dir, 'output.pdf'), 'utf8'), 'PDF');
  await invoke('output', 'print');
  assert.equal(printed(), 1);
  await invoke('lock');
  await invoke('unlock', { pin: '1234', confirmation: '1234' });
  assert.equal((await invoke('get-state')).lockMode, 'locked');
  assert.equal(views[0].visible, false);
  await invoke('navigate', '/schools');
  await invoke('output', 'print');
  assert.equal(printed(), 1);
  assert.equal(views[0].webContents.url, SERVERS[0] + '/reports');
  await invoke('unlock', { pin: '1234' });
  await invoke('set-overlay-open', false);
  assert.ok(views[0].visible);
});

test('NSIS açılışta denetler, sadece yerel arayüz sabit sürüm adresini açabilir', async t => {
  const { invoke, external, checks, views } = await launch(t);
  assert.equal(checks(), 1);
  assert.equal((await invoke('get-state')).update.status, 'available');
  await invoke('releases', null, { sender: views[0].webContents });
  assert.equal(external.length, 0);
  await invoke('releases', 'https://example.org');
  assert.deepEqual(external, [RELEASE_PAGE]);
});

test('Taşınabilir sürümde yalnızca elle denetlenir', async t => {
  const { invoke, checks } = await launch(t, true);
  assert.equal(checks(), 0);
  await invoke('set-overlay-open', true);
  await invoke('check-updates');
  assert.equal(checks(), 1);
  assert.equal((await invoke('get-state')).update.status, 'available');
});
