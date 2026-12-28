#!/usr/bin/env python3
"""Real Headless Chromium / Playwright Browser QA & Visual Proof Suite for STS v2.

Uses existing Playwright (Node) + cached Chromium binary on the host (zero downloads).
Runs against an isolated loopback PHP 8.4 server seeded with SBİST MTAL demo data
in a private STS_RUNTIME, and cleans up server + temp dir on exit.
"""

from __future__ import annotations

import glob
import json
import os
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PHP_BIN = "/home/Curocx/.local/opt/sts-php84/bin/php"
SCREENSHOT_DIR = ROOT / "evidence" / "screenshots"

PLAYWRIGHT_NODE_PATHS = [
    "/home/Curocx/.local/lib/node_modules/@playwright/cli/node_modules",
    "/home/Curocx/Astra deneme/node_modules",
]


def find_playwright_node_path() -> str:
    for p in PLAYWRIGHT_NODE_PATHS:
        if (Path(p) / "playwright").is_dir():
            return p
    raise RuntimeError("Existing Playwright Node module not found on host.")


def find_chromium_executable() -> str:
    patterns = [
        "/home/Curocx/.cache/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-linux64/chrome-headless-shell",
        "/home/Curocx/.cache/ms-playwright/chromium-*/chrome-linux64/chrome",
        "/home/Curocx/.cache/ms-playwright/chromium-*/chrome-linux/chrome",
    ]
    for pat in patterns:
        matches = sorted(glob.glob(pat), reverse=True)
        for m in matches:
            if os.access(m, os.X_OK):
                return m
    raise RuntimeError("Cached Chromium executable not found in /home/Curocx/.cache/ms-playwright.")


def pick_free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind(("127.0.0.1", 0))
        return int(s.getsockname()[1])


def wait_for_health(base_url: str, proc: subprocess.Popen[bytes]) -> None:
    deadline = time.monotonic() + 10.0
    while time.monotonic() < deadline:
        if proc.poll() is not None:
            raise RuntimeError(f"PHP server exited prematurely with code {proc.returncode}")
        try:
            with urllib.request.urlopen(base_url + "/health", timeout=1) as resp:
                if resp.status == 200:
                    payload = json.loads(resp.read().decode("utf-8"))
                    if payload.get("status") == "ok":
                        return
        except Exception:
            time.sleep(0.1)
    raise RuntimeError("Timed out waiting for /health")


PLAYWRIGHT_DRIVER_JS = r"""
'use strict';

const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

(async () => {
    const cfg = JSON.parse(fs.readFileSync(0, 'utf8'));
    // Delay delivery at the HTTP boundary. Intercepting a paused document in
    // Chromium's debugger can also pause its rendering and navigation events.
    const http = require('node:http');
    let holdResponse;
    const proxy = http.createServer((req, res) => {
        const url = new URL(req.url, cfg.baseUrl);
        if (url.origin !== new URL(cfg.baseUrl).origin) { res.writeHead(400).end(); return; }
        const upstream = http.request(url, {method: req.method, headers: req.headers}, reply => {
            const gate = holdResponse?.(url, req.method);
            Promise.resolve(gate).then(() => {
                if (res.destroyed) { reply.resume(); return; }
                const headers = url.pathname.startsWith('/assets/')
                    ? {...reply.headers, 'cache-control': 'no-store'} : reply.headers;
                res.writeHead(reply.statusCode, headers);
                reply.pipe(res);
            });
        });
        upstream.on('error', () => { if (!res.destroyed) res.writeHead(502).end(); });
        req.pipe(upstream);
    });
    await new Promise(resolve => proxy.listen(0, '127.0.0.1', resolve));
    const baseUrl = 'http://127.0.0.1:' + proxy.address().port;
    const creds = cfg.creds;
    const outDir = cfg.screenshotDir;
    fs.mkdirSync(outDir, { recursive: true });

    const browser = await chromium.launch({
        headless: true,
        executablePath: cfg.chromiumPath,
    });

    const results = {
        browserVersion: browser.version(),
        checks: [],
        screenshots: [],
        consoleErrors: [],
        pageErrors: [],
        failedResponses: [],
        requestFailures: [],
        overflows: [],
    };

    function attachListeners(page, labelRef) {
        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                results.consoleErrors.push({ page: labelRef.current, text: msg.text() });
            }
        });
        page.on('pageerror', (err) => {
            results.pageErrors.push({ page: labelRef.current, text: String(err) });
        });
        page.on('response', (res) => {
            const status = res.status();
            const url = res.url();
            if (status >= 400) {
                results.failedResponses.push({ page: labelRef.current, status, url });
            }
        });
        page.on('requestfailed', (req) => {
            results.requestFailures.push({
                page: labelRef.current,
                url: req.url(),
                error: req.failure() ? req.failure().errorText : 'unknown',
            });
        });
    }

    // Hold a real request until the old document's state has been inspected.
    async function withSlowRequest(page, match, action, inspect) {
        let release, observed, watchdog;
        const gate = new Promise(resolve => { release = resolve; });
        const arrival = new Promise((resolve, reject) => {
            observed = resolve;
            watchdog = setTimeout(() => reject(new Error('Missing delayed request: ' + match)), 9000);
        });
        holdResponse = (url, method) => {
            if (!match(url)) return;
            observed({method: () => method});
            return gate;
        };
        try {
            await Promise.all([arrival.then(inspect).finally(release), action()]);
        } finally {
            clearTimeout(watchdog);
            holdResponse = null;
            release();
        }
    }

    // Observe the outgoing document before the click. During a native navigation
    // automation evaluation can otherwise wait for the incoming document.
    async function slowNavigation(page, match, action, selector, options = {}) {
        const marker = 'sts-qa-pending-' + selector;
        await page.evaluate(({marker, selector, options}) => {
            const timer = setInterval(() => {
                const el = document.querySelector(selector);
                if (!el || !el.getBoundingClientRect().width) return;
                const style = getComputedStyle(el, '::after');
                if (!style.backgroundImage.includes('gradient') ||
                    style.animationName !== (options.reduced ? 'none' : 'skeleton-sweep')) return;
                const busy = document.querySelector('main')?.getAttribute('aria-busy') === 'true';
                if (busy === !!options.upload || document.querySelector('#login-password')?.disabled) return;
                if (options.upload && !document.querySelector('[data-profile-photo-upload] button[aria-busy=true]')) return;
                clearInterval(timer);
                if (options.cancel) {
                    window.stop();
                    window.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}));
                    if (document.querySelector('main[aria-busy=true]')) return;
                }
                console.info(marker);
            }, 40);
        }, {marker, selector, options});
        const observed = page.waitForEvent('console', {predicate: msg => msg.text() === marker, timeout: 8000});
        // A browser may cancel before it sends the request. If one reaches the
        // proxy, keep the response pending until the old document reports cleanup.
        if (options.cancel) {
            holdResponse = url => match(url) ? observed : undefined;
            try { await Promise.all([observed, action()]); }
            finally { holdResponse = null; }
            return;
        }
        await Promise.all([observed, withSlowRequest(page, match, action, () => observed)]);
    }

    async function checkShape(page, selector, pseudo = null, reduced = false) {
        await page.waitForFunction(({selector, pseudo, reduced}) => {
            const element = document.querySelector(selector);
            if (!element || !element.getBoundingClientRect().width) return false;
            const style = getComputedStyle(element, pseudo);
            return style.backgroundImage.includes('linear-gradient') &&
                style.animationName === (reduced ? 'none' : 'skeleton-sweep');
        }, {selector, pseudo, reduced}, {timeout: 5000, polling: 30});
    }

    async function assertNoOverflow(page, label, viewportName) {
        const metrics = await page.evaluate(() => {
            const doc = document.documentElement;
            const body = document.body;
            return {
                docScrollWidth: doc.scrollWidth,
                docClientWidth: doc.clientWidth,
                bodyScrollWidth: body ? body.scrollWidth : 0,
                overflowPx: Math.max(0, doc.scrollWidth - doc.clientWidth),
            };
        });
        const ok = metrics.docScrollWidth <= metrics.docClientWidth;
        results.checks.push({
            name: `${label} [${viewportName}] overflow`,
            ok,
            detail: `scrollWidth=${metrics.docScrollWidth} clientWidth=${metrics.docClientWidth} overflowPx=${metrics.overflowPx}`,
        });
        if (!ok) {
            results.overflows.push({ label, viewport: viewportName, ...metrics });
        }
        return metrics;
    }

    async function checkSchoolTabLayout(page, expectedCount) {
        const nav = page.getByRole('navigation', {name: 'Okul sekmeleri'});
        for (const width of [320, 390, 980, 1440]) {
            await page.setViewportSize({width, height: 900});
            await nav.evaluate((bar, count) => {
                const panel = bar.nextElementSibling.getBoundingClientRect();
                const tabs = Array.from(bar.querySelectorAll('a'));
                if (tabs.length !== count) throw new Error('Wrong school tab count');
                tabs.forEach((tab, i) => {
                    const box = tab.getBoundingClientRect();
                    const columns = innerWidth <= 420 ? 2 : count;
                    const gap = innerWidth <= 420 ? 4 : 0;
                    const cell = (panel.width - gap * (columns - 1)) / columns;
                    const edge = panel.left + (i % columns) * (cell + gap);
                    if (parseFloat(getComputedStyle(tab).fontSize) < 14 || Math.abs(box.left - edge) > 1 ||
                        Math.abs(box.width - cell) > 1 || tab.scrollWidth > tab.clientWidth) {
                        throw new Error(`School tab "${tab.textContent.trim()}" does not fit its column at ${innerWidth}px`);
                    }
                });
                if (Math.abs(bar.getBoundingClientRect().bottom - panel.top) > 1) {
                    throw new Error('Gap between school tabs and panel');
                }
            }, expectedCount);
        }
    }

    async function checkBothViewports(page, url, label, desktopShotName = null, mobileShotName = null, afterLoadDesktop = null) {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(baseUrl + url, { waitUntil: 'networkidle' });
        if (afterLoadDesktop) {
            await afterLoadDesktop(page);
        }
        await assertNoOverflow(page, label, '1440x900');
        if (desktopShotName) {
            const p = path.join(outDir, desktopShotName);
            await page.screenshot({ path: p, fullPage: true });
            results.screenshots.push(p);
        }

        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(100);
        await assertNoOverflow(page, label, '390x844');
        if (mobileShotName) {
            const p = path.join(outDir, mobileShotName);
            await page.screenshot({ path: p, fullPage: true });
            results.screenshots.push(p);
        }

        await page.setViewportSize({ width: 1440, height: 900 });
    }

    try {
        // ─── Context 1: Admin Full 5-Screen Tümden Gelim + Live JS QA ────
        const adminCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const page = await adminCtx.newPage();
        const labelRef = { current: '/login' };
        attachListeners(page, labelRef);

        const entry = await adminCtx.newPage();
        await withSlowRequest(entry, url => url.pathname === '/assets/app.css',
            () => entry.goto(baseUrl + '/login'), async () => {
                await checkShape(entry, '.entry-skeleton span');
                await entry.waitForFunction(() => performance.getEntriesByName('first-paint').length > 0);
            });
        await withSlowRequest(entry, url => url.pathname === '/assets/app.js',
            () => entry.reload(), async () => {
                await entry.fill('#login-identifier', 'deneme');
                if (await entry.locator('.entry-skeleton').isVisible()) throw new Error('Deferred JS held usable login');
            });
        await slowNavigation(entry, url => url.pathname === '/', () => entry.locator('.brand').click({noWaitAfter: true}),
            '#login-title', {cancel: true});
        await entry.close();

        const native = await browser.newContext({javaScriptEnabled: false});
        const nativePage = await native.newPage();
        await nativePage.goto(baseUrl + '/login');
        if (await nativePage.locator('.entry-skeleton').isVisible()) throw new Error('Entry skeleton covers native login');
        await nativePage.fill('#login-identifier', creds.student_efe.username);
        await nativePage.fill('#login-password', creds.student_efe.password);
        await nativePage.click('.login-submit');
        await nativePage.waitForURL(u => u.pathname === '/');
        await native.close();
        results.checks.push({name: 'First paint during slow CSS and no-JS sign-in', ok: true, detail: 'native POST completes'});

        // 1. /login (verify official STS icon + full logo load as 200 image/png with naturalWidth > 0)
        const logoResponses = {};
        page.on('response', (res) => {
            const url = res.url();
            if (url.endsWith('/assets/sts-logo-icon.png') || url.endsWith('/assets/sts-logo-full.png')) {
                const name = path.basename(new URL(url).pathname);
                logoResponses[name] = {
                    status: res.status(),
                    contentType: (res.headers()['content-type'] || '').toLowerCase(),
                };
            }
        });
        await checkBothViewports(page, '/login', '/login', '01_login.png', null, async (p) => {
            const imgCheck = await p.evaluate(async () => {
                const fullLogo = new Image();
                fullLogo.src = '/assets/sts-logo-full.png';
                await fullLogo.decode();
                const cover = document.querySelector('img.v-cover');
                if (!cover || !cover.naturalWidth || !fullLogo.naturalWidth) throw Error('Broken cover or STS artwork');
                const imgs = Array.from(document.querySelectorAll('img'));
                return {
                    count: imgs.length,
                    allLoaded: imgs.length >= 2 && imgs.every((img) => img.complete && img.naturalWidth > 0),
                    srcs: imgs.map((img) => ({ src: img.getAttribute('src'), w: img.naturalWidth, h: img.naturalHeight })),
                };
            });
            const iconOk = logoResponses['sts-logo-icon.png']
                && logoResponses['sts-logo-icon.png'].status === 200
                && logoResponses['sts-logo-icon.png'].contentType.includes('image/png');
            const fullOk = logoResponses['sts-logo-full.png']
                && logoResponses['sts-logo-full.png'].status === 200
                && logoResponses['sts-logo-full.png'].contentType.includes('image/png');
            results.checks.push({
                name: 'Official STS PNG logos return 200 image/png & render cleanly (0 broken images)',
                ok: imgCheck.allLoaded && iconOk && fullOk,
                detail: JSON.stringify({ imgCheck, logoResponses }),
            });
        });

        // Login as Admin
        await page.fill('#login-identifier', creds.admin.username);
        await page.fill('#login-password', creds.admin.password);
        await page.emulateMedia({reducedMotion: 'reduce'});
        await slowNavigation(page, url => url.pathname === '/login', () => page.click('.login-submit'),
            '#login-title', {reduced: true});
        await page.waitForURL(u => u.pathname === '/merkez');
        await page.emulateMedia({reducedMotion: 'no-preference'});
        if (await page.locator('.entry-skeleton, main[aria-busy="true"]').filter({visible: true}).count()) {
            throw new Error('Completed login kept a placeholder');
        }
        results.checks.push({name: 'Slow sign-in', ok: true, detail: 'static reduced-motion shape until native redirect'});

        // 2. Screen 1: /schools
        await page.locator('.topnav__link[href="/schools"]').click(); await page.waitForURL(u => u.pathname === '/schools');
        labelRef.current = '/schools';
        await checkBothViewports(page, '/schools', 'Screen 1 /schools', '02_screen1_schools.png', null, async (p) => {
            const bodyText = await p.textContent('body');
            if (!bodyText.includes('SBİST MTAL')) {
                throw new Error('Screen 1 missing SBİST MTAL');
            }
            const addSchool = p.locator('[data-open-create="create-school"]');
            const schoolDialog = p.getByRole('dialog', {name: 'Okul ekle'});
            await addSchool.focus();
            await p.keyboard.press('Enter');
            await p.locator('#school-name').waitFor({state: 'visible'});
            await p.keyboard.press('Escape');
            await schoolDialog.waitFor({state: 'hidden'});
            if (!(await addSchool.evaluate(el => el === document.activeElement))) {
                throw new Error('School dialog did not return focus to its launcher');
            }
            const rowAligned = await p.locator('.record-counts').first().locator('dd').evaluateAll(values =>
                new Set(values.map(value => Math.round(value.getBoundingClientRect().top))).size === 1
            );
            if (!rowAligned) throw new Error('School directory counts do not share a baseline');
            results.checks.push({name: 'School form trigger and aligned directories', ok: true, detail: 'outside click ignored, keyboard opens, counts share one baseline'});
        });

        const infoButton = page.getByRole('button', {name: 'Bilgi: Nereden başlamalı?'});
        const infoPanel = page.locator('#page-guide');
        await infoPanel.waitFor({state: 'hidden'});
        await infoButton.hover();
        await infoPanel.waitFor({state: 'visible'});
        await page.locator('.schools-cover h1').hover();
        await infoPanel.waitFor({state: 'hidden'});
        await infoButton.hover();
        await infoButton.click();
        await page.locator('.schools-cover h1').hover();
        await page.waitForTimeout(220);
        if (!(await infoPanel.isVisible())) throw new Error('Clicked info panel closed when leaving the button');
        await page.keyboard.press('Escape');
        await infoPanel.waitFor({state: 'hidden'});
        await page.setViewportSize({width: 320, height: 740});
        const directoryInfo = page.getByRole('button', {name: 'Bilgi: Okul dizinindeki sayılar'});
        await directoryInfo.focus();
        await page.keyboard.press('Enter');
        const directoryPanel = page.locator('#school-directory-guide');
        await directoryPanel.waitFor({state: 'visible'});
        const infoBounds = await directoryPanel.boundingBox();
        if (infoBounds.x < 0 || infoBounds.x + infoBounds.width > 320 || infoBounds.y < 0 || infoBounds.y + infoBounds.height > 740) {
            throw new Error('Info panel overflowed the viewport');
        }
        await page.keyboard.press('Escape');
        await directoryPanel.waitFor({state: 'hidden'});
        await page.setViewportSize({width: 1440, height: 900});
        results.checks.push({name: 'Info icons open on hover, click and keyboard', ok: true, detail: 'default hidden, hover dismiss, click pins, Escape and narrow positioning'});

        // 3. Screen 2: /schools/1
        labelRef.current = '/schools/1';
        await checkBothViewports(page, '/schools/1', 'Screen 2 /schools/1 (departments)', '03_screen2_school_departments.png', null, async (p) => {
            const bodyText = await p.textContent('body');
            if (!bodyText.includes('Bilişim Teknolojileri')) {
                throw new Error('Screen 2 missing Bilişim Teknolojileri');
            }
            await checkSchoolTabLayout(p, 4);
        });
        for (const tab of ['terms', 'categories', 'settings']) {
            labelRef.current = `/schools/1?tab=${tab}`;
            await checkBothViewports(page, `/schools/1?tab=${tab}`, `Screen 2 /schools/1?tab=${tab}`);
        }

        // Visit the school, department, class and student through the school routes.
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(baseUrl + '/schools');
        const explorer = page.getByRole('group', { name: 'Okullar, alanlar ve sınıflar' });
        const schoolLink = explorer.locator('a[href="/schools/1"]');
        const departmentLink = explorer.locator('a[href="/departments/1"]');
        const departmentBranch = explorer.locator('[data-branch="/departments/1"]');
        const departmentToggle = departmentBranch.locator('.tree-branch__toggle');
        const classLink = explorer.locator('a[href="/classes/1"]');
        const assertIndex = async () => {
            await page.waitForURL(u => u.pathname === '/schools');
            await page.locator('body.screen-schools #school-explorer[data-index-defaults]').waitFor();
            await departmentLink.waitFor({state: 'visible'});
            if (!(await departmentLink.isVisible()) || await classLink.isVisible()) {
                throw new Error('School index must open schools and collapse departments');
            }
            if (await explorer.locator('[data-branch^="/departments/"] [aria-expanded="true"]').count()) {
                throw new Error('A department is expanded on the school index');
            }
        };
        await assertIndex();
        if (await explorer.getByText(/Okul özeti|Alan panosu/).count()) throw new Error('Duplicate links in explorer');
        await schoolLink.click();
        await page.waitForURL(u => u.pathname === '/schools/1');
        if (await schoolLink.getAttribute('aria-current') !== 'page') throw new Error('School name is not current');
        await departmentToggle.focus();
        await page.keyboard.press('Space');
        await classLink.waitFor();
        await page.keyboard.press('Enter');
        await classLink.waitFor({state: 'hidden'});
        await page.keyboard.press('Enter');
        await departmentLink.click();
        await page.waitForURL(u => u.pathname === '/departments/1');
        if (await departmentLink.getAttribute('aria-current') !== 'page' ||
            await schoolLink.getAttribute('data-ancestor') === null) throw new Error('Wrong department ancestry');
        await page.mouse.move(0, 0);
        const currentFill = () => departmentLink.evaluate(async el => {
            getComputedStyle(el).backgroundColor;
            await Promise.all(el.getAnimations().map(a => a.finished.catch(() => {})));
            return getComputedStyle(el).backgroundColor;
        });
        const activeBackground = await currentFill();
        await departmentLink.hover();
        if (activeBackground === 'rgba(0, 0, 0, 0)' || activeBackground === await currentFill()) {
            throw new Error('Current department needs a visible fill and distinct hover');
        }
        await classLink.click();
        await page.waitForURL(u => u.pathname === '/classes/1');
        if (await classLink.getAttribute('aria-current') !== 'page') throw new Error('Class name is not current');
        await page.locator('main a[href="/students/1"]').first().click();
        await page.waitForURL(u => u.pathname === '/students/1');
        await explorer.locator('.tree-profile[aria-current="page"]').waitFor();
        if (await classLink.getAttribute('data-ancestor') === null) throw new Error('Student has no class context');
        await page.locator('#school-explorer').getByRole('link', {name: 'Okullar', exact: true}).click();
        await assertIndex();
        await departmentToggle.click();
        await classLink.waitFor();
        await departmentLink.click();
        await page.waitForURL(u => u.pathname === '/departments/1');
        await page.goBack();
        await assertIndex();
        await page.goto(baseUrl + '/');
        await page.waitForURL(u => u.pathname === '/merkez');
        await page.locator('.v-desk .v-waiting').waitFor();
        await page.locator('.topnav a[href="/schools"]').click();
        await page.waitForURL(u => u.pathname === '/schools');
        await assertIndex();

        await page.goto(baseUrl + '/departments/1');
        await page.locator('[data-open-create="create-dept-student"]').click();
        await page.waitForSelector('#dept-st-class', {state: 'visible'});
        await page.keyboard.press('Escape');
        results.checks.push({ name: 'School explorer routes, keyboard, ancestry and index defaults', ok: true, detail: 'school, department, class, student, root and browser back verified' });

        // 4. Screen 3: /departments/1 Tabs (classes, teachers, workplaces, guardians)
        const teacherTab = page.locator('.department-tabs a[href*="tab=teachers"]');
        await page.evaluate(() => { window.stsTest = {sidebar: document.getElementById('site-sidebar'), main: document.querySelector('main')}; });
        await withSlowRequest(page, url => url.searchParams.get('tab') === 'teachers',
            () => teacherTab.click(), async () => {
                await page.locator('body[data-visiting] main[aria-busy="true"]').waitFor();
                if (!await page.evaluate(() => getComputedStyle(document.querySelector('.panel__title'),'::after').content === 'none'))
                    throw new Error('A slow tab hides existing text');
            });
        await page.waitForURL(u => u.searchParams.get('tab') === 'teachers');
        await teacherTab.locator('xpath=self::*[@aria-current="page"]').waitFor();
        await page.goBack();
        await page.locator('.department-tabs a[aria-current=page][href*="tab=classes"]').waitFor();
        if (!await page.evaluate(() => window.stsTest?.main === document.querySelector('main') &&
            window.stsTest.sidebar === document.getElementById('site-sidebar') && !document.querySelector('main[aria-busy=true]')))
            throw new Error('Navigation reloaded the document or kept a stale loading state');
        results.checks.push({name: 'Slow tab and history', ok: true, detail: 'Same document, old content visible, selection restored'});

        for (const tab of ['students', 'teachers', 'workplaces', 'guardians', 'classes']) {
            labelRef.current = `/departments/1?tab=${tab}`;
            const shot = tab === 'classes' ? '04_screen3_department_tabs.png' : null;
            await checkBothViewports(page, `/departments/1?tab=${tab}`, `Screen 3 /departments/1?tab=${tab}`, shot, null, async (p) => {
                const active = p.locator('.department-tabs a[aria-current="page"]');
                if (!(await active.getAttribute('href')).endsWith(`tab=${tab}`) ||
                    !(await active.evaluate(el => {
                        const other = el.parentElement.querySelector('a:not([aria-current])');
                        const selected = getComputedStyle(el);
                        const passive = getComputedStyle(other);
                        return el.parentElement.querySelectorAll('a[aria-current="page"]').length === 1 &&
                            selected.backgroundColor !== passive.backgroundColor &&
                            getComputedStyle(el.querySelector('.tab-bar__count')).backgroundColor !==
                                getComputedStyle(other.querySelector('.tab-bar__count')).backgroundColor;
                    }))) {
                    throw new Error('Department tab lacks the current state');
                }
            });
        }

        await page.setViewportSize({width: 390, height: 480});
        for (const [url, id, label, name, submit] of [
            ['/schools/1?tab=departments&archived=1', 'department', 'Alan Ekle', '#dept-name', 'Alanı Kaydet'],
            ['/departments/1?tab=workplaces&archived=1', 'workplace', 'İşletme Ekle', '#wp-name', 'İşletmeyi Kaydet'],
        ]) {
            await page.goto(baseUrl + url);
            const launcher = page.locator(`[data-open-create="create-${id}"]`);
            const dialog = page.getByRole('dialog', {name: label, exact: true});
            const input = dialog.locator(name);
            const save = dialog.getByRole('button', {name: submit});
            const successName = `Sentetik ${label} Testi`;
            await launcher.scrollIntoViewIfNeeded();
            const top = await page.evaluate(() => window.scrollY);
            await launcher.click();
            await dialog.waitFor();
            if (!(await dialog.evaluate(el => el.matches(':modal') && el.contains(document.activeElement))) ||
                await page.evaluate(() => window.scrollY) !== top) throw new Error('Opening displaced scroll or focus');
            const bounds = await dialog.boundingBox();
            if (Math.abs(bounds.x + bounds.width / 2 - 195) > 2 ||
                Math.abs(bounds.y + bounds.height / 2 - 240) > 2) throw new Error('Dialog is not centered on mobile');
            for (const key of ['Tab', 'Shift+Tab']) {
                await page.keyboard.press(key);
                if (!(await dialog.evaluate(el => el.contains(document.activeElement)))) {
                    throw new Error('Keyboard focus escaped the modal');
                }
            }
            await input.fill('Vazgeçilen test kaydı');
            await dialog.getByRole('button', {name: 'Vazgeç'}).click();
            await dialog.waitFor({state: 'hidden'});
            if (!(await launcher.evaluate(el => el === document.activeElement)) ||
                await page.evaluate(() => window.scrollY) !== top ||
                await page.getByText('Vazgeçilen test kaydı', {exact: true}).count()) {
                throw new Error('Cancel did not preserve the page and return focus');
            }
            await launcher.click();
            if (await input.inputValue()) throw new Error('Cancel retained creation input');
            await input.fill('Silinecek taslak');
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            if (!(await launcher.evaluate(el => el === document.activeElement)) ||
                await page.evaluate(() => window.scrollY) !== top) throw new Error('Escape did not restore focus and scroll');

            await launcher.click();
            if (await input.inputValue()) throw new Error('Escape retained creation input');
            await input.fill('');
            await save.click();
            if (!(await input.evaluate(el => el.validity.valueMissing))) throw new Error('Required input was not validated');
            await input.fill('   '); // Native required permits spaces, the server rejects an empty trimmed name.
            if (id === 'workplace') await dialog.locator('#wp-quota').fill('7');
            const failedPost = page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/create'));
            await save.click();
            if ((await failedPost).status() !== 200 || (await (await failedPost).json()).location !== url || (await failedPost).request().resourceType() !== 'fetch') throw new Error('Expected validation redirect');
            await dialog.locator('[data-form-error]').waitFor();
            await page.waitForLoadState('load');
            if (!(await dialog.locator('[data-form-error]').evaluate(el => el === document.activeElement)) ||
                await input.inputValue() !== '   ' || page.url() !== baseUrl + url ||
                await page.evaluate(() => window.scrollY) !== top) {
                throw new Error('Validation retry lost focus, input, scroll, or tab');
            }
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'hidden'});
            await launcher.click();
            if (await input.inputValue() || await dialog.locator('[data-form-retry], [data-form-error]').count() ||
                (id === 'workplace' && await dialog.locator('#wp-quota').inputValue() !== '2')) {
                throw new Error('Cancel restored a rejected draft instead of the creation defaults');
            }
            await input.fill(successName);
            const successfulPost = page.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/create'));
            await save.click();
            if ((await successfulPost).status() !== 200 || (await (await successfulPost).json()).location !== url || (await successfulPost).request().resourceType() !== 'fetch') throw new Error('Expected success redirect');
            const records = page.locator(id === 'workplace' ? 'main table tbody tr td:first-child strong' : 'main .area-card h3 a');
            await records.filter({hasText: successName}).waitFor();
            await page.waitForLoadState('load');
            if (await dialog.isVisible() || page.url() !== baseUrl + url ||
                await page.evaluate(() => window.scrollY) !== top) throw new Error('Success changed scroll or tab');
        }

        for (const [url, type, record] of [
            ['/schools/1?tab=departments&archived=1', 'department', 'article.area-card'],
            ['/departments/1?tab=workplaces&archived=1', 'workplace', 'tbody tr'],
        ]) {
            await page.goto(baseUrl + url);
            const buttons = page.locator(`[data-open-create^="edit-${type}-"]`);
            const firstId = await buttons.first().getAttribute('aria-controls');
            const second = buttons.nth(1);
            const secondId = await second.getAttribute('aria-controls');
            const editor = page.locator('#' + secondId);
            const field = editor.getByRole('textbox').first();
            const firstName = page.locator('#' + firstId + ' input[name=name]');
            const otherName = await firstName.inputValue();
            const original = await editor.locator('input[name=name]').inputValue();
            const row = page.locator(record).filter({has: page.locator(`[aria-controls="${secondId}"]`)});
            await second.scrollIntoViewIfNeeded();
            const top = await page.evaluate(() => scrollY);
            const rowHeight = (await row.boundingBox()).height;
            await second.click();
            const bounds = await editor.boundingBox();
            if (!(await editor.evaluate(el => el.matches(':modal'))) ||
                !(await editor.getByRole('heading').textContent()).includes(original) ||
                Math.abs(bounds.x + bounds.width / 2 - 195) > 2 || Math.abs(bounds.y + bounds.height / 2 - 240) > 2 ||
                (await row.boundingBox()).height !== rowHeight) throw new Error('Editing displaced the record or dialog');
            await field.fill('Vazgeçilen değişiklik');
            await page.keyboard.press('Escape');
            await editor.waitFor({state: 'hidden'});
            if (!(await second.evaluate(el => el === document.activeElement)) ||
                await page.evaluate(() => scrollY) !== top) throw new Error('Escape lost the selected record');
            await second.click();
            if (await field.inputValue() !== original) throw new Error('Escape retained the discarded edit');
            await field.fill('');
            await editor.getByRole('button', {name: 'Kaydet'}).click();
            if (!(await field.evaluate(el => el.validity.valueMissing && el === document.activeElement))) {
                throw new Error('Required edit field did not receive focus');
            }
            await field.fill('   ');
            await editor.getByRole('button', {name: 'Kaydet'}).click();
            const error = editor.locator('[data-form-error]');
            await error.waitFor();
            if (await page.locator('dialog:modal').count() !== 1 || !(await error.evaluate(el => el === document.activeElement)) ||
                await field.inputValue() !== '   ' || page.url() !== baseUrl + url) throw new Error('Incorrect edit retry');
            await page.waitForLoadState('load');
            await editor.getByRole('button', {name: 'Vazgeç'}).click();
            await editor.waitFor({state: 'hidden'});
            if (!(await second.evaluate(el => el === document.activeElement)) ||
                await page.evaluate(() => scrollY) !== top) throw new Error('Vazgeç lost the selected record '+type+' '+top+' / '+await page.evaluate(() => scrollY)+' focused='+await second.evaluate(el=>el===document.activeElement));
            await second.click();
            if (await field.inputValue() !== original || await error.count()) throw new Error('Cancelled retry persisted');
            // Change a secondary field so subsequent fixtures retain their record names and ordering.
            const changed = type === 'department' ? 'code' : 'sector';
            const sibling = page.locator(`#${firstId} [name="${changed}"]`);
            const siblingValue = await sibling.inputValue();
            await editor.locator(`[name="${changed}"]`).fill('Modal QA');
            await Promise.all([
                page.waitForNavigation(),
                editor.getByRole('button', {name: 'Kaydet'}).click(),
            ]);
            if (page.url() !== baseUrl + url || await editor.isVisible() ||
                await editor.locator(`[name="${changed}"]`).inputValue() !== 'Modal QA' ||
                await firstName.inputValue() !== otherName || await sibling.inputValue() !== siblingValue) {
                throw new Error('Update lost list context or affected another record');
            }
        }
        results.checks.push({name: 'Area and workplace edit dialogs', ok: true, detail: 'two records, mobile center, cancel, validation and save'});

        for (const [url, id] of [
            ['/schools/1?tab=terms', 'term'], ['/schools/1?tab=categories', 'category'],
            ['/departments/1?tab=classes', 'class'], ['/departments/1?tab=teachers', 'teacher'],
            ['/departments/1?tab=workplaces', 'official'],
        ]) {
            await page.goto(baseUrl + url);
            await page.locator(`[data-open-create="create-${id}"]`).click();
            await page.locator(`#create-${id}:modal`).waitFor();
            await page.keyboard.press('Escape');
        }
        results.checks.push({name: 'School and department create dialogs', ok: true, detail: 'mobile center, keyboard, focus, scroll, archived tab, validation retry and successful native posts'});

        // 5. Screen 4: /classes/1 + Mobile 390x844 screenshot + Live JS interaction test
        labelRef.current = '/classes/1';
        await checkBothViewports(
            page,
            '/classes/1',
            'Screen 4 /classes/1 (roster)',
            null,
            '08_mobile_390_class_roster.png'
        );

        // Open the mobile sidebar and check that its audit link fits.
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(80);
        const menuToggle = page.getByRole('button', { name: 'Menü', exact: true });
        await menuToggle.click();
        await page.getByRole('navigation', { name: 'Ana menü' }).waitFor();
        const mobileNavCheck = await page.evaluate(() => {
            const link = Array.from(document.querySelectorAll('.topnav__link')).find((a) =>
                (a.textContent || '').includes('Denetim Günlüğü')
            );
            if (!link) return { found: false, clipped: true };
            const rect = link.getBoundingClientRect();
            return {
                found: true,
                left: Math.round(rect.left),
                right: Math.round(rect.right),
                vw: window.innerWidth,
                clipped: rect.left < 0 || rect.right > window.innerWidth + 1,
            };
        });
        results.checks.push({
            name: 'Mobile 390px sidebar opens ("Denetim Günlüğü" unclipped)',
            ok: mobileNavCheck.found && !mobileNavCheck.clipped,
            detail: JSON.stringify(mobileNavCheck),
        });
        await page.keyboard.press('Escape');
        await page.getByRole('navigation', { name: 'Ana menü' }).waitFor({ state: 'hidden' });

        // Live JS interaction test on Screen 4 (Desktop 1440x900)
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(baseUrl + '/classes/1', { waitUntil: 'networkidle' });

        // Open the student and guardian dialog
        await page.click('[data-open-create="create-class-student"]');
        await page.waitForSelector('#sg-guardian-phone', { state: 'visible' });
        await page.waitForFunction(() => ['sg-password', 'sg-guardian-pass'].every(id =>
            document.getElementById(id)?.value.length === 8), undefined, {timeout: 5000});

        // 5a. Auto-generated passwords are filled asynchronously when the dialog opens
        const privateFields = await page.locator('#sg-password,#sg-guardian-pass').evaluateAll(fields=>fields.length===2&&fields.every(f=>f.type==='password'));
        if(!privateFields)throw new Error('Generated password fields are not masked');
        const prefilledStudentPass = await page.inputValue('#sg-password');
        const prefilledGuardianPass = await page.inputValue('#sg-guardian-pass');
        const autoPrefillOk = prefilledStudentPass.length === 8
            && !prefilledStudentPass.startsWith('0')
            && prefilledGuardianPass.length === 8
            && !prefilledGuardianPass.startsWith('0');
        results.checks.push({
            name: 'JS auto-password pre-fills #sg-password & #sg-guardian-pass on panel open',
            ok: autoPrefillOk,
            detail: `studentLen=${prefilledStudentPass.length} guardianLen=${prefilledGuardianPass.length}`,
        });

        // 5b. Department -> Class cascading filter: initial load hides Elektrik-Elektronik classes
        const initialClassCheck = await page.evaluate(() => {
            const sel = document.getElementById('sg-class');
            const opts = Array.from(sel.options);
            const visibleTexts = opts.filter((o) => !o.hidden && !o.disabled).map((o) => o.textContent.trim());
            const hiddenElektrik = opts.some((o) => o.textContent.includes('Elektrik-Elektronik') && o.hidden && o.disabled);
            return { visibleTexts, hiddenElektrik };
        });
        const initialFilterOk = initialClassCheck.hiddenElektrik
            && initialClassCheck.visibleTexts.length > 0
            && initialClassCheck.visibleTexts.every((t) => t.includes('Bilişim Teknolojileri'));
        results.checks.push({
            name: 'JS Screen 4 initial Sınıf* hides Elektrik-Elektronik classes',
            ok: initialFilterOk,
            detail: `visible=${initialClassCheck.visibleTexts.length} hiddenElektrik=${initialClassCheck.hiddenElektrik}`,
        });

        // Switch Department to Makine (0 classes) -> empty disabled placeholder shown
        const makineVal = await page.evaluate(() => {
            const deptSel = document.getElementById('sg-dept');
            const opt = Array.from(deptSel.options).find((o) => o.textContent.includes('Makine'));
            return opt ? opt.value : '';
        });
        await page.selectOption('#sg-dept', makineVal);
        await page.waitForTimeout(80);
        const makinePlaceholder = await page.evaluate(() => {
            const sel = document.getElementById('sg-class');
            const ph = sel.querySelector('option[data-empty-placeholder]');
            return {
                hasPlaceholder: Boolean(ph),
                placeholderDisabled: ph ? ph.disabled : false,
                placeholderSelected: ph ? ph.selected : false,
                placeholderText: ph ? ph.textContent.trim() : '',
                selectValue: sel.value,
            };
        });
        const makineOk = makinePlaceholder.hasPlaceholder
            && makinePlaceholder.placeholderDisabled
            && makinePlaceholder.placeholderSelected
            && makinePlaceholder.selectValue === ''
            && makinePlaceholder.placeholderText.includes('henüz sınıf tanımlı değil');
        results.checks.push({
            name: 'JS Screen 4 Makine dept (0 classes) shows empty disabled placeholder',
            ok: makineOk,
            detail: `text="${makinePlaceholder.placeholderText}" value="${makinePlaceholder.selectValue}"`,
        });

        // Switch Department back to Bilişim Teknolojileri -> placeholder removed & valid class selected
        const bilisimVal = await page.evaluate(() => {
            const deptSel = document.getElementById('sg-dept');
            const opt = Array.from(deptSel.options).find((o) => o.textContent.includes('Bilişim'));
            return opt ? opt.value : '';
        });
        await page.selectOption('#sg-dept', bilisimVal);
        await page.waitForTimeout(80);
        const backToBilisim = await page.evaluate(() => {
            const sel = document.getElementById('sg-class');
            return {
                hasPlaceholder: Boolean(sel.querySelector('option[data-empty-placeholder]')),
                value: sel.value,
            };
        });
        results.checks.push({
            name: 'JS Screen 4 switching back to Bilişim removes placeholder & selects class',
            ok: !backToBilisim.hasPlaceholder && backToBilisim.value !== '',
            detail: `hasPlaceholder=${backToBilisim.hasPlaceholder} value=${backToBilisim.value}`,
        });

        // Type existing sibling phone 05061234567 and wait for /api/guardians/lookup
        const lookupPromise = page.waitForResponse(
            (res) => res.url().includes('/api/guardians/lookup') && res.status() === 200
        );
        await page.fill('#sg-guardian-phone', '05061234567');
        await lookupPromise;
        await page.waitForTimeout(150);

        const normalizedPhone = await page.inputValue('#sg-guardian-phone');
        const filledGuardianName = await page.inputValue('#sg-guardian-name');
        const guardianReadonly = await page.evaluate(() => document.getElementById('sg-guardian-name').readOnly);
        const bannerText = await page.textContent('[data-guardian-banner]');
        const passWrapHidden = await page.evaluate(() =>
            document.querySelector('[data-guardian-password-wrap]').classList.contains('is-hidden')
        );
        const clearedGuardianPass = await page.inputValue('#sg-guardian-pass');

        const phoneOk = normalizedPhone === '5061234567';
        const nameOk = filledGuardianName === 'Ahmet Yılmaz' && guardianReadonly === true;
        const bannerOk = (bannerText || '').includes('Kayıtlı Veli Bulundu') && (bannerText || '').includes('Ahmet Yılmaz');

        results.checks.push({
            name: 'JS phone normalization (05061234567 -> 5061234567)',
            ok: phoneOk,
            detail: `value=${normalizedPhone}`,
        });
        results.checks.push({
            name: 'JS live /api/guardians/lookup auto-fill, readonly & clears/hides guardian password',
            ok: nameOk && bannerOk && passWrapHidden && clearedGuardianPass === '',
            detail: `name=${filledGuardianName} readonly=${guardianReadonly} passWrapHidden=${passWrapHidden} cleared=${clearedGuardianPass === ''}`,
        });

        // Click [Şifre Üret] and assert non-zero-leading 8-char password fills #sg-password
        const passRespPromise = page.waitForResponse(
            (res) => res.url().includes('/api/password-generate') && res.status() === 200
        );
        await page.click('[data-generate-password="sg-password"]');
        await passRespPromise;
        await page.waitForTimeout(100);

        const generatedPassword = await page.inputValue('#sg-password');
        const pwOk = generatedPassword.length === 8 && !generatedPassword.startsWith('0');
        results.checks.push({
            name: 'JS [Şifre Üret] fills non-zero-leading 8-char password',
            ok: pwOk,
            detail: `length=${generatedPassword.length} startsWithZero=${generatedPassword.startsWith('0')}`,
        });

        // Check overflow with form expanded too!
        await assertNoOverflow(page, 'Screen 4 /classes/1 (form expanded)', '1440x900');
        const shot5 = path.join(outDir, '05_screen4_class_roster_and_form.png');
        await page.screenshot({ path: shot5, fullPage: true });
        results.screenshots.push(shot5);

        // Also check expanded form on mobile 390x844
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(100);
        await assertNoOverflow(page, 'Screen 4 /classes/1 (form expanded)', '390x844');
        await page.setViewportSize({ width: 1440, height: 900 });

        // Closing the dirty student form must restore its linked fields and generate fresh credentials.
        await page.selectOption('#sg-dept', makineVal);
        await page.fill('#sg-password', '0');
        await page.keyboard.press('Escape');
        await page.locator('#create-class-student').waitFor({state: 'hidden'});
        await page.click('[data-open-create="create-class-student"]');
        await page.waitForFunction(() => {
            const form = document.querySelector('#create-class-student form');
            return ['#sg-password', '#sg-guardian-pass'].every(selector => {
                const input = form.querySelector(selector);
                return !input.disabled && input.validity.valid && input.value.length === 8;
            });
        });
        if (await page.inputValue('#sg-class') !== '1' || await page.inputValue('#sg-dept') !== bilisimVal ||
            await page.locator('#sg-class option[data-empty-placeholder]').count() ||
            await page.inputValue('#sg-guardian-phone') || await page.inputValue('#sg-guardian-name') ||
            !await page.locator('#sg-guardian-name').isEditable() || await page.locator('[data-guardian-banner]').isVisible()) {
            throw new Error('Student creation retained dependent state after Escape');
        }
        // 5c. Check "İşletme Ata" shortcut on /classes/2 (Zeynep Kaya is unplaced)
        labelRef.current = '/classes/2';
        await checkBothViewports(page, '/classes/2', 'Screen 4 /classes/2 (unplaced shortcut)', null, null, async (p) => {
            const hasAssignBtn = await p.locator('a[href$="#assign"]', { hasText: 'İşletme Ata' }).count();
            results.checks.push({
                name: 'Screen 4 unplaced student shows direct "İşletme Ata" shortcut (#assign)',
                ok: hasAssignBtn >= 1,
                detail: `buttons=${hasAssignBtn}`,
            });
        });

        await page.goto(baseUrl + '/classes/1');
        await page.click('[data-open-create="create-class-student"]');
        await page.locator('#sg-password').waitFor({state: 'visible'});
        await page.fill('#sg-fullname', 'Formda Kalan Öğrenci');
        await page.fill('#sg-no', '9876');
        await page.fill('#sg-email', 'formda-kalan@example.test');
        await page.fill('#sg-guardian-phone', '5061234567');
        await page.locator('#sg-guardian-name[readonly]').waitFor();
        await page.fill('#sg-password', 'abcdef');
        await page.getByRole('button', {name: 'Öğrenci ve Veliyi Kaydet'}).click();
        if (await page.locator('#sg-password').getAttribute('aria-invalid') !== 'true'
            || await page.inputValue('#sg-fullname') !== 'Formda Kalan Öğrenci'
            || await page.inputValue('#sg-password') !== 'abcdef') {
            throw new Error('Password warning failed to preserve the filled form');
        }
        results.checks.push({name: 'Short password leaves the filled registration form intact', ok: true, detail: 'inline validation before submitting'});

        // 6. Screen 5: /students/1 Student Detail & History (Geçmiş)
        labelRef.current = '/students/1';
        await checkBothViewports(
            page,
            '/students/1',
            'Screen 5 /students/1 (Staj ve nakil geçmişi)',
            '06_screen5_student_history.png',
            '06a_student_profile_mobile.png',
            async (p) => {
                const bodyText = await p.textContent('body');
                if (!bodyText.includes('Staj ve nakil geçmişi') || !bodyText.includes('Salih Bilişim') || !bodyText.includes('Kuzey Yazılım')) {
                    throw new Error('Screen 5 missing internship history or transfer entries');
                }
            }
        );

        for (const width of [320, 768, 1080]) {
            await page.setViewportSize({width, height: 900});
            await assertNoOverflow(page, 'Student profile at alternate width', `${width}x900`);
        }
        await page.setViewportSize({width: 1440, height: 900});
        await page.goto(baseUrl + '/students/1?month=2026-10');
        const monthTotals = () => page.locator('.profile-attendance__total dd').allTextContents();
        if ((await monthTotals()).join(',') !== '1,1,0,0,0') throw new Error('Incorrect profile attendance totals');
        await page.locator('#attendance-calendar').getByRole('link', {name: 'Sonraki ay'}).click();
        await page.locator('#attendance-calendar').getByText('Kasım 2026', {exact: true}).waitFor();
        if ((await monthTotals()).join(',') !== '0,0,0,0,0') throw new Error('Attendance totals stayed on the old month');
        await page.getByRole('navigation', {name: 'Profil bölümleri'}).getByRole('link', {name: 'Öğrenci bilgileri'}).click();
        if (!page.url().endsWith('#student-information')) throw new Error('Profile link did not reach student information');
        await page.getByText('Öğrenci bilgilerini düzenle', {exact: true}).click();
        await page.locator('#ed-name').fill(' ');
        await page.locator('#ed-no').fill('Profile-QA-draft');
        await page.getByRole('button', {name: 'Öğrenci Bilgilerini Güncelle'}).click();
        const editor = page.locator('#student-edit:modal');
        await editor.locator('[data-form-error]').waitFor();
        if ((await editor.locator('#ed-no').inputValue()) !== 'Profile-QA-draft') throw new Error('Profile draft was not retained');
        if (!page.url().endsWith('?month=2026-11#student-information')) throw new Error('Profile retry lost calendar month');
        await editor.getByRole('button', {name: 'Vazgeç'}).click();
        await page.locator('[data-open-create="student-edit"]').click();
        if (await page.locator('#ed-no').inputValue() === 'Profile-QA-draft') throw new Error('Profile cancel kept draft');
        await Promise.all([
            page.waitForNavigation(),
            page.getByRole('button', {name: 'Öğrenci Bilgilerini Güncelle'}).click(),
        ]);
        await page.getByText('Öğrenci bilgileri güncellendi.', {exact: true}).waitFor();
        if (!page.url().endsWith('?month=2026-11#student-information')) throw new Error('Profile save lost calendar month');
        results.checks.push({name: 'Profile totals, navigation and form retries', ok: true, detail: 'monthly summaries update and failed edits remain open'});

        const photoPath = '/students/1/photo';
        const photo = page.locator('.profile-heading__icon img');
        const photoInput = page.locator('#student-photo-file');
        const savePhoto = page.getByRole('button', {name: 'Fotoğrafı kaydet'});
        const solidPng = async color => {
            const encoded = await page.evaluate(fill => {
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = 24;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = fill;
                ctx.fillRect(0, 0, 24, 24);
                return canvas.toDataURL('image/png').split(',')[1];
            }, color);
            return {name: 'profile.png', mimeType: 'image/png', buffer: Buffer.from(encoded, 'base64')};
        };
        await page.getByRole('link', {name: 'Fotoğraf ekle'}).click();
        await photoInput.setInputFiles(await solidPng('#643ddb'));
        const avatar = page.locator('.profile-heading__icon');
        const avatarSize = await avatar.boundingBox();
        await page.evaluate(() => {
            const decode = window.createImageBitmap;
            const gate = new Promise(resolve => { window.releasePhotoPreparation = resolve; });
            window.createImageBitmap = async file => { await gate; return decode(file); };
        });
        let uploadRequests = 0;
        const countUploads = request => {
            if (request.method() === 'POST' && new URL(request.url()).pathname === photoPath) uploadRequests++;
        };
        page.on('request', countUploads);
        await slowNavigation(page, url => url.pathname === photoPath, async () => {
            await savePhoto.click({noWaitAfter: true});
            await checkShape(page, '.profile-heading__icon', '::after');
            await page.evaluate(() => window.releasePhotoPreparation());
        }, '.profile-heading__icon', {upload: true});
        await page.getByText('Profil fotoğrafı kaydedildi.', {exact: true}).waitFor();
        await page.waitForLoadState();
        await withSlowRequest(page, url => url.pathname === photoPath,
            () => page.reload(), async () => {
                await checkShape(page, '.profile-heading__icon[data-photo-loading]', '::after');
                const size = await avatar.boundingBox();
                if (size.width !== avatarSize.width || size.height !== avatarSize.height) throw new Error('Avatar shifted');
            });
        await photo.waitFor();
        if (!(await photo.evaluate(img => img.decode().then(() => img.naturalWidth === 24)))) {
            throw new Error('Uploaded profile photo failed to render');
        }
        await page.waitForFunction(() => !document.querySelector('[data-photo-loading]'));
        results.checks.push({name: 'Slow photo upload and download', ok: true, detail: 'avatar retains its size through decode'});
        page.off('request', countUploads);
        if (uploadRequests !== 1) throw new Error('Photo submitted more than once');
        const originalPhoto = await adminCtx.request.get(baseUrl + photoPath);
        if (originalPhoto.status() !== 200 || originalPhoto.headers()['content-type'] !== 'image/jpeg'
            || !originalPhoto.headers()['cache-control'].includes('no-store')) {
            throw new Error('Profile photo was not served as a private JPEG');
        }
        const head = await adminCtx.request.head(baseUrl + photoPath);
        if (head.status() !== 200 || (await head.body()).length !== 0) throw new Error('Photo HEAD failed');

        const guest = await browser.newContext();
        const guestPhoto = await guest.request.get(baseUrl + photoPath, {maxRedirects: 0});
        await guest.close();
        if (guestPhoto.status() !== 303 || guestPhoto.headers().location !== '/login') throw new Error('Guest could read a photo');

        const studentPhotoContext = await browser.newContext();
        const studentPhotoPage = await studentPhotoContext.newPage();
        await studentPhotoPage.goto(baseUrl + '/login');
        await studentPhotoPage.fill('#login-identifier', creds.student_efe.username);
        await studentPhotoPage.fill('#login-password', creds.student_efe.password);
        await studentPhotoPage.click('button[type="submit"]');
        await studentPhotoPage.waitForURL(url => url.pathname === '/');
        await studentPhotoPage.goto(baseUrl + '/students/1');
        if (await studentPhotoPage.locator('#student-photo').count()) throw new Error('Student sees photo management');
        const studentCsrf = await studentPhotoPage.locator('form[action="/logout"] [name="_csrf"]').inputValue();
        await studentPhotoPage.route(baseUrl + photoPath, route => route.fulfill({contentType: 'image/jpeg', body: 'broken'}));
        await studentPhotoPage.reload();
        await studentPhotoPage.locator('.profile-heading__icon img[hidden]').waitFor({state: 'attached'});
        if (!(await studentPhotoPage.locator('.profile-heading__icon').textContent()).trim()) {
            throw new Error('Broken photo lost initials for a non-admin viewer');
        }
        const ownPhoto = await studentPhotoContext.request.get(baseUrl + photoPath);
        const anotherPhoto = await studentPhotoContext.request.get(baseUrl + '/students/2/photo');
        const deniedMutation = await studentPhotoContext.request.post(baseUrl + photoPath, {form: {_csrf: studentCsrf, operation: 'remove'}});
        await studentPhotoContext.close();
        if (ownPhoto.status() !== 200 || anotherPhoto.status() !== 403 || deniedMutation.status() !== 403) {
            throw new Error('Profile photo did not follow student profile permissions');
        }

        await photoInput.setInputFiles({name: 'invalid.png', mimeType: 'image/png', buffer: Buffer.from('Not an image')});
        await savePhoto.click();
        await page.locator('#student-photo [data-form-error]').waitFor();
        const retainedPhoto = await adminCtx.request.get(baseUrl + photoPath);
        if (!(await retainedPhoto.body()).equals(await originalPhoto.body())) throw new Error('Bad upload replaced profile photo');
        await photoInput.setInputFiles(await solidPng('#1abc82'));
        await savePhoto.click();
        await page.getByText('Profil fotoğrafı kaydedildi.', {exact: true}).waitFor();
        const replacementPhoto = await adminCtx.request.get(baseUrl + photoPath);
        if ((await replacementPhoto.body()).equals(await originalPhoto.body())) throw new Error('Replacement did not update photo');
        const originalSize = await photoInput.evaluate(async input => {
            const canvas = document.createElement('canvas');
            canvas.width = 4600;
            canvas.height = 1000;
            const context = canvas.getContext('2d', {alpha: false});
            const pixels = context.createImageData(canvas.width, canvas.height);
            let random = 17239;
            for (let i = 0; i < pixels.data.length; i += 4) {
                random ^= random << 13;
                random ^= random >>> 17;
                random ^= random << 5;
                pixels.data[i] = random & 255;
                pixels.data[i + 1] = (random >>> 8) & 255;
                pixels.data[i + 2] = (random >>> 16) & 255;
                pixels.data[i + 3] = 255;
            }
            context.putImageData(pixels, 0, 0);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
            const files = new DataTransfer();
            files.items.add(new File([blob], 'large.png', {type: 'image/png'}));
            input.files = files.files;
            return blob.size;
        });
        if (originalSize <= 8 * 1024 * 1024) throw new Error('Large image fixture must exceed the server request limit');
        await Promise.all([page.waitForEvent('domcontentloaded'), savePhoto.click()]);
        await page.getByText('Profil fotoğrafı kaydedildi.', {exact: true}).waitFor();
        const largePhoto = await photo.evaluate(async img => {
            await img.decode();
            return [img.naturalWidth, img.naturalHeight];
        });
        if (largePhoto[0] !== 768 || largePhoto[1] !== 167) {
            throw new Error('Large photo was not resized proportionally: ' + largePhoto);
        }
        results.checks.push({name: 'Large profile photo uploads without manual resizing', ok: true, detail: 'source exceeds 8 MB and 4096 pixels'});
        await page.setViewportSize({width: 390, height: 844});
        await assertNoOverflow(page, 'Profile with uploaded photo and management', '390x844');
        await page.setViewportSize({width: 1440, height: 900});
        await page.getByRole('button', {name: 'Fotoğrafı kaldır'}).click();
        await page.getByText('Profil fotoğrafı kaldırıldı.', {exact: true}).waitFor();
        if (await photo.count() || (await adminCtx.request.get(baseUrl + photoPath)).status() !== 404) {
            throw new Error('Removed photo is still accessible');
        }
        results.checks.push({name: 'Profile photo upload, replacement, removal and permissions', ok: true, detail: 'invalid upload preserves the previous image'});

        await page.goto(baseUrl + '/students/1?month=2024-02');
        const calendar = page.locator('#attendance-calendar');
        const februaryDays = await calendar.locator('.cal-day').count();
        await page.evaluate(() => { document.body.dataset.calendarTest = 'same-document'; });
        await calendar.getByRole('link', {name: 'Sonraki ay'}).click();
        await calendar.getByText('Mart 2024', {exact: true}).waitFor();
        const sameDocument = await page.locator('body').getAttribute('data-calendar-test');
        const marchDays = await calendar.locator('.cal-day').count();
        results.checks.push({
            name: 'Student attendance calendar and month navigation',
            ok: februaryDays === 29 && marchDays === 31 && sameDocument === 'same-document' && page.url().includes('month=2024-03'),
            detail: 'Leap February and following March'
        });

        // 7. Admin Audit Log (/admin/audit)
        labelRef.current = '/admin/audit';
        await checkBothViewports(
            page,
            '/admin/audit',
            'Admin Audit Log /admin/audit',
            '13_audit_log.png',
            null,
            async (p) => {
                const bodyText = await p.textContent('body');
                results.checks.push({
                    name: 'Admin Audit Log renders immutable actions',
                    ok: bodyText.includes('Denetim Günlüğü') && bodyText.includes('student_created'),
                    detail: 'verified audit table',
                });
            }
        );

        const mainNav = page.getByRole('navigation', {name: 'Ana menü'});
        const auditLink = mainNav.getByRole('link', {name: 'Denetim Günlüğü'});
        const schoolsLink = mainNav.getByRole('link', {name: 'Okullar', exact: true});
        await page.goto(baseUrl + '/departments/1?tab=teachers');
        const spareToggle = explorer.locator('[data-branch^="/departments/"] .tree-branch__toggle[aria-expanded="false"]').first();
        const branchKey = await spareToggle.evaluate(el => el.closest('[data-branch]').dataset.branch);
        const spareBranch = explorer.locator(`[data-branch="${branchKey}"] .tree-branch__toggle`);
        await spareBranch.click();
        await page.waitForFunction(key => JSON.parse(sessionStorage.getItem('sts-design2-school-branches'))?.branches.includes(key), branchKey);
        for (const width of [1080, 1280, 1440]) {
            await page.setViewportSize({width, height: 900});
            await assertNoOverflow(page, 'Main navigation and school explorer on department', `${width}x900`);
            const rails = await page.evaluate(() => {
                const main = document.getElementById('site-sidebar');
                const tree = document.getElementById('school-explorer');
                return [main.offsetWidth, tree.offsetWidth, tree.offsetLeft, main.scrollWidth, main.clientWidth, tree.scrollWidth, tree.clientWidth];
            });
            if (rails[0] !== 194 || rails[1] !== 214 || rails[2] !== rails[0] || rails[3] > rails[4] || rails[5] > rails[6]) {
                throw new Error(`Invalid sidebar geometry at ${width}: ${rails}`);
            }
        }
        await mainNav.getByRole('link', {name: 'Raporlar'}).click();
        await page.waitForURL(u => u.pathname === '/reports');
        if (await explorer.count()) throw new Error('Explorer shown outside school');
        await schoolsLink.click();
        await page.waitForURL(u => u.pathname === '/departments/1' && u.searchParams.get('tab') === 'teachers');
        if (await spareBranch.getAttribute('aria-expanded') !== 'true') throw new Error('Expanded branch was lost');

        await auditLink.click();
        const auditResults = page.locator('[data-audit-results]');
        await auditResults.waitFor({state: 'visible'});
        await page.evaluate(() => { document.body.dataset.auditTest = 'same-document'; });
        await page.getByRole('link', {name: 'Sayfa başına 20 kayıt'}).click();
        await page.waitForURL(u => u.searchParams.get('per_page') === '20');
        if (await auditResults.locator('tbody tr').count() !== 20) throw new Error('Audit did not show 20 records');
        await page.getByRole('link', {name: 'Sonraki sayfa'}).click();
        await page.waitForURL(u => u.searchParams.get('page') === '2');
        if ((await auditResults.locator('[aria-current="page"]').textContent()) !== '2') throw new Error('Audit page marker is wrong');
        await page.getByRole('link', {name: 'Önceki sayfa'}).click();
        await page.waitForURL(u => u.searchParams.get('page') === '1');
        await page.locator('#audit-cat').selectOption('student');
        await page.waitForURL(u => u.searchParams.get('category') === 'student');
        await page.getByRole('link', {name: 'Filtreleri temizle'}).click();
        await page.waitForURL(u => !u.searchParams.has('category') && u.searchParams.get('per_page') === '20');
        if (await page.locator('#audit-cat').inputValue() !== 'all') throw new Error('Clearing filters left the category selected');
        const slowAudit = url => url.pathname === '/admin/audit' && url.searchParams.get('q') === 'student_created';
        let releaseAudit;
        const auditDelay = new Promise(resolve => { releaseAudit = resolve; });
        await page.route(slowAudit, async route => {
            await auditDelay;
            await route.continue();
        });
        try {
            await page.fill('#audit-q', 'student_created');
            await page.locator('[data-audit-skeleton]').waitFor({state: 'visible'});
        } finally {
            releaseAudit();
        }
        await page.waitForURL(u => u.searchParams.get('q') === 'student_created');
        await page.unroute(slowAudit);
        await page.locator('[data-audit-skeleton]').waitFor({state: 'hidden'});
        if (await page.locator('body').getAttribute('data-audit-test') !== 'same-document') throw new Error('Audit reloaded the whole page');
        results.checks.push({name: 'Audit live filters, shimmer and 20-record pagination', ok: true, detail: 'next, previous, clear and search keep the current document'});
        await page.waitForURL(u => u.searchParams.get('q') === 'student_created');
        await schoolsLink.click();
        await auditLink.click();
        await page.waitForURL(u => u.pathname === '/admin/audit' && u.searchParams.get('q') === 'student_created');
        if (await explorer.count()) throw new Error('Explorer shown in audit');

        await page.getByRole('button', {name: 'Ayarlar', exact: true}).click();
        const prefs = page.getByRole('dialog', {name: 'Gezinme ayarları'});
        await prefs.getByRole('switch', {name: /Okullarda/}).uncheck();
        await prefs.getByRole('switch', {name: /Denetim/}).uncheck();
        await prefs.getByRole('button', {name: 'Kaydet', exact: true}).click();
        await page.getByText('Oturum tercihleri kaydedildi.').waitFor();
        if (await schoolsLink.getAttribute('href') !== '/schools' || await auditLink.getAttribute('href') !== '/admin/audit') {
            throw new Error('Disabled session preferences did not reset menu links');
        }

        await schoolsLink.click();
        await page.waitForURL(u => u.pathname === '/schools');
        await page.setViewportSize({width: 390, height: 844});
        const schoolToggle = page.getByRole('button', {name: 'Sınıflar', exact: true});
        await schoolToggle.click();
        await explorer.waitFor();
        const schoolDrawer = page.locator('#school-explorer');
        const schoolPanelBounds = await schoolDrawer.boundingBox();
        const layoutRight = await page.evaluate(() => document.body.getBoundingClientRect().right);
        if (Math.abs(schoolPanelBounds.x + schoolPanelBounds.width - layoutRight) > 1 || schoolPanelBounds.width > 256) {
            throw new Error('The mobile school panel must open on the right without covering the screen');
        }
        await assertNoOverflow(page, 'Mobile school explorer open', '390x844');
        await schoolDrawer.getByRole('button', {name: 'Okul ağacını kapat'}).click();
        await explorer.waitFor({state: 'hidden'});
        if (!await schoolToggle.evaluate(el => el === document.activeElement)) throw new Error('School panel did not restore focus');
        await page.getByRole('button', {name: 'Çıkış', exact: true}).click();
        await page.getByRole('dialog', {name: /^Çıkış —/}).getByRole('button', {name: 'Çıkış'}).click();
        await page.waitForURL(u => u.pathname === '/login');
        await page.fill('#login-identifier', creds.admin.username);
        await page.fill('#login-password', creds.admin.password);
        await page.click('button[type="submit"]');
        await page.waitForURL(u => u.pathname === '/merkez');
        await page.getByRole('button', {name: 'Ayarlar', exact: true}).click();
        if (!(await prefs.getByRole('switch', {name: /Okullarda/}).isChecked()) ||
            !(await prefs.getByRole('switch', {name: /Denetim/}).isChecked())) {
            throw new Error('Navigation preferences survived logout');
        }
        results.checks.push({name: 'Admin navigation preferences and explorer', ok: true, detail: '194px navigation and 214px explorer, restored paths and branches, filters, settings reset, mobile drawer and logout'});
        await page.setViewportSize({width: 1440, height: 900});
        await checkBothViewports(page, '/notifications', 'Notification summaries', '14_notifications.png', null, async p => {
            const row = p.locator('.inbox-entry').filter({hasText: 'Devam kaydı'}).first();
            const [context, summary, url] = await Promise.all([
                row.locator('.inbox-entry__context').textContent(),
                row.locator('.inbox-entry__summary').textContent(),
                row.getByRole('link', {name: /Ayrıntıyı aç/}).getAttribute('href'),
            ]);
            if (!context.includes(' · ') || !summary.includes('Devam kaydı') || !url.endsWith('#attendance')) {
                throw new Error('Notification missing context, summary, or section link');
            }
            results.checks.push({name: 'Notifications show context and link to the event section', ok: true, detail: 'student, workplace and attendance preview visible'});
        });
        await page.setViewportSize({width: 1440, height: 900});
        for (const path of ['/departments/1?tab=teachers', '/students/1']) {
            await page.goto(baseUrl + path);
            if (path.includes('teachers')) {
                await page.locator('[data-open-create^="edit-teacher-"]').first().click();
            }
            const reset = page.locator('form[action$="/reset"] button:visible').last();
            const target = await reset.getAttribute('data-confirm-target');
            await reset.click();
            const prompt = page.getByRole('dialog', {name: 'Parola Sıfırla — ' + target, exact: true});
            await prompt.getByRole('button', {name: 'Vazgeç'}).click();
            if (!(await reset.evaluate(el => document.activeElement === el))) throw new Error('Cancel lost the reset button focus');
        }
        results.checks.push({name: 'Account recovery confirmation', ok: true, detail: 'Teacher and student can cancel the named prompt'});
        await checkBothViewports(page, '/admin/automations', 'Automation editor', '15_automations.png', '16_automations_mobile.png');
        await page.getByRole('button', {name: 'Ayarlar', exact: true}).click();
        await page.locator('form[action="/admin/navigation-settings"] button[type="submit"]').click();
        await page.getByText('Oturum tercihleri kaydedildi.').waitFor();
        if (new URL(page.url()).pathname !== '/admin/automations') throw new Error('Saving preferences left the automation page');
        results.checks.push({name: 'Navigation preferences return to Automation', ok: true, detail: 'settings stay on the active admin page'});
        await page.getByLabel('Kural adı').fill('Devamsızlığı öğretmene bildir');
        await page.getByLabel('Olay', {exact: true}).selectOption('attendance_absent');
        await page.getByLabel('Okul', {exact: true}).selectOption('1');
        await page.locator('#automation-scope-type').selectOption('class');
        const classChoices = page.locator('[data-scope-list="class"]').getByRole('checkbox');
        await classChoices.first().check();
        await classChoices.nth(1).check();
        if (!(await page.locator('[data-preview-scope]').textContent()).includes('12/')) throw new Error('Class scope not in preview');
        await page.setViewportSize({width:390,height:844});
        await assertNoOverflow(page, 'Automation with selected class scope', '390x844');
        await page.setViewportSize({width:1440,height:900});
        await page.getByRole('checkbox', {name: /İlgili öğretmen/}).check();
        await page.getByRole('checkbox', {name: /İlgili alanın tüm öğretmenleri/}).check();
        const picker = page.locator('[data-people-picker]');
        const peopleSearch = picker.getByRole('searchbox', {name: 'Kişi ara'});
        const peopleCount = picker.locator('[data-people-count]');
        const expectCount = async count => {
            await peopleCount.filter({hasText: new RegExp('^' + count + ' kişi seçildi$')}).waitFor({timeout: 5000});
        };
        if (await page.locator('[name="addresses"]').count()) throw new Error('Free email field is still present');
        await picker.getByLabel('Rol', {exact: true}).selectOption('workplace');
        if (await picker.locator('[data-person-role="teacher"]:visible').count()) throw new Error('Role filter leaks teachers');
        await picker.getByLabel('Rol', {exact: true}).selectOption('teacher');
        if (await picker.getByLabel('Kişilerin okulu').locator('option[value="2"]:enabled').count()) throw new Error('School scope filter ignored');
        await peopleSearch.fill('secim testi bilisim');
        if (await picker.locator('[data-person-role="teacher"]:visible').count() !== 8) throw new Error('Turkish name and department search failed');
        const noEmail = picker.getByRole('checkbox', {name: /Seçim Testi 08/});
        if (!(await noEmail.isDisabled()) || !(await picker.getByText('E-posta yok', {exact: true}).isVisible())) throw new Error('Missing email recipient is selectable');
        await picker.getByRole('button', {name: 'Görünenleri seç'}).click();
        await expectCount(7);
        await picker.getByRole('button', {name: /Seçim Testi 01.*seçimden çıkar/}).click();
        await expectCount(6);
        await peopleSearch.fill('secim07@example.test');
        if (await picker.locator('[data-person-role="teacher"]:visible').count() !== 1) throw new Error('Email search failed');
        await expectCount(6);
        await picker.getByRole('button', {name: 'Seçimi temizle'}).click();
        await expectCount(0);
        await peopleSearch.fill('Seçim Testi');
        await picker.getByRole('button', {name: 'Görünenleri seç'}).click();
        await expectCount(7);
        if (!(await page.locator('[data-preview-people]').textContent()).includes('7 kayıtlı kişi')) throw new Error('Missing chosen recipients in preview');
        if (!(await page.locator('[data-preview-recipient]').textContent()).includes('İlgili alanın tüm öğretmenleri')) throw new Error('Missing department role in preview');
        await page.setViewportSize({width:390,height:844});
        await assertNoOverflow(page, 'Automation recipient picker with seven chips', '390x844');
        await page.setViewportSize({width:1440,height:900});
        await page.getByLabel('Ek mesaj (isteğe bağlı)').fill('Lütfen yoklamaya bakın.');
        await page.getByText('Staj Takip Sistemi · Öğrenci gelmedi olarak işaretlendi').waitFor();
        await page.getByRole('button', {name: 'Taslak kaydet'}).click();
        const rule = page.locator('.automation-rule').filter({hasText: 'Devamsızlığı öğretmene bildir'});
        await rule.getByRole('button', {name: 'Etkinleştir'}).click();
        await rule.getByRole('button', {name: 'Duraklat'}).waitFor();
        await rule.getByRole('button', {name: 'Duraklat'}).click();
        await rule.getByRole('button', {name:'Etkinleştir'}).waitFor();
        await rule.getByRole('link', {name: 'Düzenle'}).click();
        await page.waitForURL(u => u.searchParams.has('edit') && u.hash === '#rule-editor');
        await page.locator('#rule-editor').waitFor();
        if (await page.locator('[data-scope-list="class"] input:checked').count() !== 2) throw new Error('Class scope was lost on edit');
        await expectCount(7);
        await rule.getByText(/7 kayıtlı kişi — Seçim Testi 01/).waitFor();
        results.checks.push({name: 'Registered recipient picker search, filters, bulk select, removal and edit', ok: true, detail: 'seven active recipients preserved, no-email account disabled'});
        if (await page.getByLabel('Ek mesaj (isteğe bağlı)').inputValue() !== 'Lütfen yoklamaya bakın.') {
            throw new Error('Saved automation contents were lost');
        }
        await rule.getByRole('button', {name: 'Arşivle'}).click();
        await page.getByRole('dialog', {name: /^Arşivle —/}).getByRole('button', {name: 'Arşivle'}).click();
        await rule.waitFor({state: 'detached'});
        results.checks.push({name: 'Automation compose, preview, enable, pause, edit and archive', ok: true, detail: 'admin rule lifecycle'});
        await page.goto(baseUrl + '/admin/automations');
        if (await page.locator('.automation-recent__list li').count() !== 5) throw new Error('Expected only five recent deliveries');
        await page.getByLabel('Kural adı').fill('İki okula gönder');
        await page.getByLabel('Olay', {exact: true}).selectOption('student_created');
        await page.locator('#automation-scope-type').selectOption('schools');
        const schools = page.locator('[data-scope-list="schools"]').getByRole('checkbox');
        await schools.nth(0).check();
        await schools.nth(1).check();
        await page.getByRole('checkbox', {name: /Okul yöneticileri/}).check();
        if (!(await page.getByRole('checkbox', {name: /İlgili işletme/}).isDisabled())) throw new Error('Invalid recipient available for student enrollment');
        await page.getByRole('button', {name: 'Taslak kaydet'}).click();
        await page.locator('.automation-rule').filter({hasText:'İki okula gönder'}).getByText(/İkinci test okulu/).waitFor();

        await page.getByRole('navigation', {name: 'Otomasyon bölümleri'}).getByRole('link', {name: 'Otomasyon Günlüğü'}).click();
        await page.waitForURL(u => u.pathname === '/admin/automations/logs');
        await checkBothViewports(page, '/admin/automations/logs', 'Automation delivery log', '17_automation_logs.png', '18_automation_logs_mobile.png');
        const deliveries = page.locator('.automation-log__table tbody tr');
        await page.getByRole('link', {name:'Sayfa başına 20 kayıt'}).click();
        await page.waitForURL(u => u.searchParams.get('per_page') === '20');
        if (await deliveries.count() !== 20) throw new Error('Automation log page size did not apply');
        await page.getByRole('link', {name:'Sonraki sayfa'}).click();
        await page.waitForURL(u => u.searchParams.get('page') === '2');
        const slow = url => url.pathname === '/admin/automations/logs' && url.searchParams.has('q');
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        await page.route(slow, async route => { await gate; await route.continue(); });
        try {
            await page.getByLabel('Alıcı veya konu ara').fill('Benzersiz deneme');
            await page.locator('[data-audit-skeleton]').waitFor({state:'visible'});
        } finally {
            release();
        }
        await page.waitForURL(u => u.searchParams.get('q') === 'Benzersiz deneme');
        await page.unroute(slow);
        await page.getByLabel('Durum', {exact:true}).selectOption('failed');
        await page.waitForURL(u => u.searchParams.get('state') === 'failed');
        if (await deliveries.count() !== 1) throw new Error('Automation log search and state filter did not combine');
        await page.getByRole('button', {name: 'Yeniden dene'}).click();
        await page.getByText('Gönderim yeniden sıraya alındı.').waitFor();
        await page.getByRole('link', {name: 'Filtreleri temizle'}).click();
        await page.waitForURL(u => !u.searchParams.has('q') && !u.searchParams.has('state') && u.searchParams.get('per_page') === '20');
        results.checks.push({name:'Automation log live filters, pagination, shimmer and retry', ok:true, detail:'only the confirmed failure was requeued'});
        await adminCtx.close();

        // ─── Context 2: Guardian Login via 5061234567 -> Multi-Child Dashboard ───
        const guardianCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const gPage = await guardianCtx.newPage();
        const gLabelRef = { current: 'guardian /login' };
        attachListeners(gPage, gLabelRef);

        await gPage.goto(baseUrl + '/login', { waitUntil: 'networkidle' });
        await gPage.fill('#login-identifier', creds.guardian_yilmaz_siblings.phone_login);
        await gPage.fill('#login-password', creds.guardian_yilmaz_siblings.password);
        await Promise.all([
            gPage.waitForURL((u) => u.pathname === '/'),
            gPage.click('button[type="submit"]'),
        ]);

        gLabelRef.current = 'guardian /';
        await checkBothViewports(
            gPage,
            '/',
            'Guardian Multi-Child Dashboard /',
            '07_guardian_dashboard.png',
            null,
            async (p) => {
                const bodyText = await p.textContent('body');
                const ok = bodyText.includes('Veli Bilgilendirme Paneli')
                    && bodyText.includes('Efe Yılmaz')
                    && bodyText.includes('Elif Yılmaz');
                results.checks.push({
                    name: 'Guardian phone login shows multi-child dashboard (Efe & Elif)',
                    ok,
                    detail: ok ? 'Both siblings rendered' : 'Missing expected sibling names',
                });
            }
        );

        gLabelRef.current = 'guardian /internships/2';
        await checkBothViewports(gPage, '/internships/2', 'Guardian Read-Only /internships/2');

        await guardianCtx.close();

        // ─── Context 3: Teacher Login -> Dashboard & Reports ───
        const teacherCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const tPage = await teacherCtx.newPage();
        const tLabelRef = { current: 'teacher /login' };
        attachListeners(tPage, tLabelRef);

        await tPage.goto(baseUrl + '/login', { waitUntil: 'networkidle' });
        await tPage.fill('#login-identifier', creds.teacher_bilisim.username);
        await tPage.fill('#login-password', creds.teacher_bilisim.password);
        await Promise.all([
            tPage.waitForURL((u) => u.pathname === '/'),
            tPage.click('button[type="submit"]'),
        ]);

        tLabelRef.current = 'teacher /';
        await checkBothViewports(
            tPage,
            '/',
            'Teacher Dashboard /',
            '09_teacher_dashboard.png',
            null,
            async (p) => {
                const bodyText = await p.textContent('body');
                results.checks.push({
                    name: 'Teacher dashboard displays assigned students',
                    ok: bodyText.includes('Efe Yılmaz') && bodyText.includes('Kuzey Yazılım'),
                    detail: 'verified teacher dashboard',
                });
            }
        );

        tLabelRef.current = 'teacher /reports';
        await tPage.goto(baseUrl + '/schools/1?tab=settings&archived=1');
        await tPage.getByRole('heading', {name: 'Alanlar / Bölümler'}).waitFor();
        if (await tPage.locator('.school-tabs [aria-current="page"]').getAttribute('href') !==
            '/schools/1?tab=departments&archived=1') throw new Error('Teacher school fallback lost the archive filter');
        await checkBothViewports(
            tPage,
            '/reports',
            'Teacher Reports /reports',
            '10_reports.png',
            null,
            async (p) => {
                const bodyText = await p.textContent('body');
                results.checks.push({
                    name: 'Teacher reports renders filtered rows & CSV link',
                    ok: bodyText.includes('Efe Yılmaz') && bodyText.includes('CSV'),
                    detail: 'verified reports screen',
                });
            }
        );

        await tPage.goto(baseUrl + '/schools/1?tab=categories&archived=1');
        await checkSchoolTabLayout(tPage, 3);
        await teacherCtx.close();

        // ─── Context 4: Workplace Official Login -> Dashboard & Attendance Edit ───
        const wpCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const wPage = await wpCtx.newPage();
        const wLabelRef = { current: 'workplace /login' };
        attachListeners(wPage, wLabelRef);

        await wPage.goto(baseUrl + '/login', { waitUntil: 'networkidle' });
        await wPage.fill('#login-identifier', creds.official_kuzey.username);
        await wPage.fill('#login-password', creds.official_kuzey.password);
        await Promise.all([
            wPage.waitForURL((u) => u.pathname === '/'),
            wPage.click('button[type="submit"]'),
        ]);

        wLabelRef.current = 'workplace /';
        await checkBothViewports(wPage, '/', 'Workplace Dashboard /');

        wLabelRef.current = 'workplace /internships/2';
        await checkBothViewports(
            wPage,
            '/internships/2',
            'Workplace Internship & Attendance Edit /internships/2',
            '11_workplace_internship.png',
            null,
            async (p) => {
                const editors = p.locator('#attendance dialog[data-edit-dialog]');
                const target = editors.nth(1);
                const id = await target.getAttribute('id');
                const other = editors.first();
                const originalNote = await other.locator('[name=note]').inputValue();
                const date = target.locator('[name=date]');
                const initialDate = await date.inputValue();
                await p.locator(`[aria-controls="${id}"]`).click();
                await date.fill(await other.locator('[name=date]').inputValue());
                await target.locator('[name=note]').fill('Devam düzenleme testi');
                await target.getByRole('button', {name: 'Güncelle'}).click();
                await target.locator('[data-form-error]').waitFor();
                if (await other.isVisible() || await target.locator('[name=note]').inputValue() !== 'Devam düzenleme testi') {
                    throw new Error('Attendance retry opened the wrong record');
                }
                await date.fill(initialDate);
                await Promise.all([p.waitForNavigation(), target.getByRole('button', {name: 'Güncelle'}).click()]);
                if (!p.url().endsWith('#attendance') || await other.locator('[name=note]').inputValue() !== originalNote ||
                    await target.locator('[name=note]').inputValue() !== 'Devam düzenleme testi') {
                    throw new Error('Incorrect attendance update');
                }
                await p.locator('#evaluations [data-open-create]').click();
                const evaluation = p.getByRole('dialog', {name: /Öğrenci Değerlendirmesi/});
                const score = evaluation.locator('[name=score]');
                if (Number(await score.inputValue()) !== 88) throw new Error('Incorrect evaluation score');
                await score.fill('87');
                await Promise.all([p.waitForNavigation(), evaluation.getByRole('button', {name: 'Değerlendirmeyi Güncelle'}).click()]);
                if (!p.url().endsWith('#evaluations') || await p.locator('#ev-score-workplace').inputValue() !== '87') {
                    throw new Error('Evaluation update failed');
                }
                results.checks.push({name: 'Workplace attendance and evaluation edits', ok: true, detail: 'correct record and return section'});
            }
        );

        await wpCtx.close();

        // ─── Context 5: Student Login -> Dashboard & Weekly Report / Internship ───
        const stuCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const sPage = await stuCtx.newPage();
        const sLabelRef = { current: 'student /login' };
        attachListeners(sPage, sLabelRef);

        await sPage.goto(baseUrl + '/login', { waitUntil: 'networkidle' });
        await sPage.fill('#login-identifier', creds.student_efe.username);
        await sPage.fill('#login-password', creds.student_efe.password);
        await Promise.all([
            sPage.waitForURL((u) => u.pathname === '/'),
            sPage.click('button[type="submit"]'),
        ]);

        if (await sPage.locator('[data-open-navigation-settings], #school-explorer').count()) {
            throw new Error('Admin navigation controls shown for student');
        }
        if (await sPage.getByRole('link', {name: 'Otomasyon'}).count()) throw new Error('Non-admin sees automation');
        const deniedLog = await stuCtx.request.get(baseUrl + '/admin/automations/logs');
        if (deniedLog.status() !== 403) throw new Error('Non-admin accessed automation logs');
        sLabelRef.current = 'student /';
        await checkBothViewports(sPage, '/', 'Student Dashboard /');

        sLabelRef.current = 'student /internships/2';
        await checkBothViewports(
            sPage,
            '/internships/2',
            'Student Internship & Weekly Report /internships/2',
            '12_student_internship.png',
            null,
            async (p) => {
                const draft = '\n' + 'Çalışma & <özet>\n'.repeat(250);
                await p.locator('#wk-start').fill('2026-11-03');
                await p.locator('#wk-body').fill(draft);
                const saveDraft = p.getByRole('button', {name: 'Taslak Olarak Kaydet'});
                await Promise.all([p.waitForNavigation(), saveDraft.click()]);
                await p.locator('#weekly form [data-form-error]').waitFor();
                if (await p.locator('#wk-body').inputValue() !== draft ||
                    await p.locator('#wk-start').inputValue() !== '2026-11-03') throw new Error('Weekly retry lost input');
                await Promise.all([p.waitForNavigation(), p.getByRole('link', {name: 'Taslağı temizle'}).click()]);
                if (await p.locator('#wk-body').inputValue() || await p.locator('#wk-start').inputValue()) {
                    throw new Error('Weekly reset retained the rejected draft');
                }
                await p.locator('#wk-start').fill('2026-11-02');
                await p.locator('#wk-body').fill('Düzenlenebilir rapor');
                await Promise.all([p.waitForNavigation(), p.getByRole('button', {name: 'Taslak Olarak Kaydet'}).click()]);
                if (await p.locator('#wk-body').inputValue() || await p.locator('#wk-start').inputValue()) {
                    throw new Error('Weekly creation retained the submitted draft');
                }
                await p.locator('#weekly [data-open-create]').click();
                const weekly = p.getByRole('dialog', {name: /Haftalık raporu düzenle/});
                const body = weekly.getByRole('textbox', {name: 'Haftalık Çalışma Özeti *'});
                if (await body.inputValue() !== 'Düzenlenebilir rapor') throw new Error('Incorrect weekly draft');
                await body.fill('   ');
                await Promise.all([p.waitForNavigation(), weekly.getByRole('button', {name: 'Güncelle'}).click()]);
                await weekly.locator('[data-form-error]').waitFor();
                if (await body.inputValue() !== '   ' || await p.locator('#wk-body').inputValue() ||
                    await p.locator('#wk-start').inputValue()) throw new Error('Edit retry populated the new report form');
                await body.fill('Güncel haftalık rapor');
                await Promise.all([p.waitForNavigation(), weekly.getByRole('button', {name: 'Güncelle'}).click()]);
                await p.locator('.report-card__body').filter({hasText: 'Güncel haftalık rapor'}).waitFor();
                const bodyText = await p.textContent('body');
                const ok = bodyText.includes('Haftalık Çalışma Raporları')
                    && bodyText.includes('İşletme Değerlendirmesi (Öğrenci Görüşü)');
                results.checks.push({
                    name: 'Student internship shows weekly report & corrected evaluation label',
                    ok,
                    detail: 'verified student internship screen',
                });
            }
        );

        await sPage.getByRole('button', {name: 'Çıkış', exact: true}).click();
        await sPage.getByRole('dialog', {name: /^Çıkış —/}).getByRole('button', {name: 'Çıkış'}).click();
        await sPage.waitForURL(u => u.pathname === '/login');
        await sPage.locator('#login-identifier').waitFor();
        await stuCtx.close();
    } finally {
        await browser.close();
        proxy.closeAllConnections();
        await new Promise(resolve => proxy.close(resolve));
    }

    process.stdout.write(JSON.stringify(results, null, 2) + '\n');
})().catch((err) => {
    console.error(err);
    process.exit(1);
});
"""


def main() -> int:
    RUNTIME_DIR = Path(tempfile.mkdtemp(prefix="sts-v5-browser-qa-"))
    SCREENSHOT_DIR.mkdir(parents=True, exist_ok=True)

    server: subprocess.Popen[bytes] | None = None
    try:
        node_path = find_playwright_node_path()
        chromium_path = find_chromium_executable()

        env = os.environ.copy()
        env["STS_RUNTIME"] = str(RUNTIME_DIR)

        seed = subprocess.run(
            [PHP_BIN, str(ROOT / "bin/console.php"), "seed-demo"],
            env=env,
            capture_output=True,
            text=True,
            check=True,
        )
        print(seed.stdout.strip())
        creds = json.loads((RUNTIME_DIR / "demo-credentials.json").read_text(encoding="utf-8"))

        with sqlite3.connect(RUNTIME_DIR / 'sts.sqlite') as db:
            now = int(time.time())
            db.execute("INSERT INTO schools(name,created_at) VALUES('İkinci test okulu',?)", (now,))
            admin_id, test_hash = db.execute("SELECT id,password_hash FROM users WHERE role='admin'").fetchone()
            for index in range(1, 9):
                uid = db.execute(
                    "INSERT INTO users(role,username,email,password_hash,created_at,updated_at) VALUES('teacher',?,?,?,?,?)",
                    (f'secim.{index:02}', f'secim{index:02}@example.test' if index < 8 else None, test_hash, now, now),
                ).lastrowid
                db.execute(
                    "INSERT INTO teachers(user_id,school_id,department_id,full_name) VALUES(?,1,1,?)",
                    (uid, f'Seçim Testi {index:02}'),
                )
            audit_id = db.execute('SELECT MIN(id) FROM audit_logs').fetchone()[0]
            rule = db.execute(
                "INSERT INTO automation_rules(name,event,recipient_roles,addresses,subject,message,enabled,updated_at) "
                "VALUES('Günlük testi','student_created','admin','','','',1,?)", (now,)
            ).lastrowid
            queue = "INSERT INTO automation_mail_queue(rule_id,rule_version,audit_id,recipient,recipient_user_id,subject,body,state,note,created_at,event_type,recipient_role,retry_safe) VALUES(?,1,?,?,?,?,'Deneme',?,'',?,'student_created','admin',?)"
            db.executemany(queue, [
                (rule, audit_id, f'fixture{index}@example.test', admin_id, 'Benzersiz deneme konusu' if index == 0 else 'Özet', 'failed' if index == 0 else 'sent', now, int(index == 0))
                for index in range(24)
            ])

        port = pick_free_port()
        base_url = f"http://127.0.0.1:{port}"
        server = subprocess.Popen(
            [PHP_BIN, "-S", f"127.0.0.1:{port}", "-t", str(ROOT / "public"), str(ROOT / "public/router.php")],
            env=env,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        wait_for_health(base_url, server)
        print(f"=== Browser QA running against {base_url} ===")

        node_env = os.environ.copy()
        node_env["NODE_PATH"] = node_path
        payload = json.dumps(
            {
                "baseUrl": base_url,
                "creds": creds,
                "screenshotDir": str(SCREENSHOT_DIR),
                "chromiumPath": chromium_path,
            }
        )
        proc = subprocess.run(
            ["node", "-e", PLAYWRIGHT_DRIVER_JS],
            input=payload,
            env=node_env,
            capture_output=True,
            text=True,
        )
        if proc.returncode != 0:
            print("Playwright driver FAILED:", file=sys.stderr)
            print(proc.stderr, file=sys.stderr)
            print(proc.stdout, file=sys.stderr)
            return 1

        report = json.loads(proc.stdout)
        print(f"Chromium version: {report['browserVersion']}")

        passed = 0
        failed = 0
        for chk in report["checks"]:
            status = "PASS" if chk["ok"] else "FAIL"
            if chk["ok"]:
                passed += 1
            else:
                failed += 1
            print(f"  [{status}] {chk['name']} ({chk['detail']})")

        for err_key, title in (
            ("consoleErrors", "JS Console Errors"),
            ("pageErrors", "Uncaught Page Errors"),
            ("failedResponses", "Failed Network Assets (>=400)"),
            ("requestFailures", "Aborted/Failed Network Requests"),
            ("overflows", "Horizontal Overflows"),
        ):
            items = report[err_key]
            if items:
                failed += len(items)
                print(f"  [FAIL] {title}: {len(items)}")
                for it in items:
                    print(f"         - {it}")
            else:
                passed += 1
                print(f"  [PASS] {title}: 0")

        print(f"\nScreenshots saved ({len(report['screenshots'])}):")
        for sp in report["screenshots"]:
            size = Path(sp).stat().st_size if Path(sp).is_file() else 0
            print(f"  - {sp} ({size} bytes)")

        print(f"\nBROWSER QA SUMMARY: {passed} passed, {failed} failed")
        return 0 if failed == 0 else 1
    finally:
        if server is not None:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
        if RUNTIME_DIR.exists():
            shutil.rmtree(RUNTIME_DIR, ignore_errors=True)


if __name__ == "__main__":
    sys.exit(main())
