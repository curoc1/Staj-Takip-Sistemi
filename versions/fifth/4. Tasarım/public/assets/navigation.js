'use strict';

// The normal links and form actions also work without JavaScript.
(() => {
    const body = document.body;
    if (!body.matches('.page-app') || !window.fetch || !window.AbortController ||
        !('signal' in AbortController.prototype) || !('signal' in Request.prototype) ||
        !window.SubmitEvent || !('submitter' in SubmitEvent.prototype)) return;
    const main = document.getElementById('main-content');
    const sidebar = document.getElementById('site-sidebar');
    const status = document.getElementById('page-loading-status');
    const header = document.querySelector('.workspace-header');
    const pages = window.stsPage;
    const route = /^\/(?:merkez|ogrenciler|schools(?:\/\d+)?|(?:departments|classes|students|guardians|internships)\/\d+|reports(?:\/monthly)?|notifications|admin\/(?:audit|automations(?:\/logs)?))?$/;
    const local = url => url.origin === location.origin && !url.username && !url.password;
    const path = url => url.pathname + url.search;
    const visible = node => !!node?.getClientRects().length;
    const self = target => !target || target.toLowerCase() === '_self';
    const csrf = doc => doc.querySelector('.account form[action="/logout"] input[name="_csrf"]')?.value;
    if (!main || !sidebar || !header || !pages || !csrf(document)) return;

    // Keep scroll and list searches in memory, never form contents or server HTML.
    const positions = new Map();
    let serial = 0;
    let current = ++serial;
    let shown = new URL(location.href);
    let pending;
    history.scrollRestoration = 'manual';
    history.replaceState({...history.state, sts: current}, '', location.href);

    function snapshot() {
        const filters = new Map();
        for (const el of main.querySelectorAll('input[data-table-filter]')) {
            if (el.value) filters.set(el.dataset.tableFilter, el.value);
        }
        return {x: scrollX, y: scrollY, top: sidebar.scrollTop,
            tree: document.querySelector('.tree-drawer')?.scrollTop || 0,
            filters, referrer: pages.referrer};
    }
    function remember() {
        positions.set(current, snapshot());
        if (positions.size > 60) positions.delete(positions.keys().next().value);
    }

    function render(next, referrer) {
        pages.dispose();
        const oldTree = document.getElementById('school-explorer');
        const newTree = next.getElementById('school-explorer');
        if (oldTree && newTree) oldTree.replaceWith(newTree);
        else if (newTree) sidebar.after(newTree);
        else oldTree?.remove();

        body.className = next.body.className;
        for (const key of ['navigationScope', 'rememberBranches']) {
            if (key in next.body.dataset) body.dataset[key] = next.body.dataset[key];
            else delete body.dataset[key];
        }
        sidebar.classList.remove('sidebar-open');
        sidebar.querySelector('.topnav').replaceChildren(...next.querySelector('.topnav').children);
        // Keep the brand, the account and the theme switch mounted.
        const row = header.firstElementChild;
        const account = row.querySelector('.account');
        for (const node of [...row.children]) if (node !== account) node.remove();
        for (const node of [...next.querySelector('.workspace-header__inner').children]) {
            if (!node.matches('.account')) row.insertBefore(node, account);
        }
        for (const selector of ['.navigation-settings', '#action-confirmation']) {
            const old = document.querySelector(selector);
            const fresh = next.querySelector(selector);
            if (old && fresh) old.replaceWith(fresh);
            else if (old) old.remove();
            else if (fresh) body.append(fresh);
        }
        document.title = next.title;
        main.replaceChildren(...next.getElementById('main-content').childNodes);
        pages.mount(referrer);
    }

    function restore(url, previous, opts, old, saved) {
        sidebar.scrollTop = (saved || old).top;
        const tree = document.querySelector('.tree-drawer');
        if (tree) tree.scrollTop = (saved || old).tree;
        const same = url.pathname === previous.pathname;
        const keep = same && (opts.tab || opts.post || opts.keep);
        const state = saved || (keep ? old : null);
        if (state) {
            for (const input of main.querySelectorAll('input[data-table-filter]')) {
                if (!state.filters.has(input.dataset.tableFilter)) continue;
                input.value = state.filters.get(input.dataset.tableFilter);
                input.dispatchEvent(new Event('input', {bubbles:true}));
            }
        }
        const selected = main.querySelector('.tab-bar [aria-current="page"]');
        const dialog = document.querySelector('dialog[open]');
        const error = main.querySelector('[data-form-error]');
        if (!dialog && !visible(error)) {
            const focus = opts.tab && selected ? selected : main;
            focus.focus({preventScroll:true});
        }
        window.scrollTo({left:state?.x || 0, top:state?.y || 0, behavior:'instant'});
        if (dialog) return;
        const anchor = url.hash && document.getElementById(url.hash.slice(1));
        if (visible(error)) error.scrollIntoView({block:'center', behavior:'instant'});
        else if (anchor && !saved) anchor.scrollIntoView({behavior:'instant'});
        else if (opts.post) {
            const feedback = main.querySelector('.cred-banner, .alert--error, [role="alert"]');
            if (visible(feedback)) feedback.scrollIntoView({block:'nearest',behavior:'instant'});
        }
    }

    function done(job) {
        clearTimeout(job.timer);
        if (pending !== job) return;
        pending = null;
        body.removeAttribute('data-visiting');
        main.removeAttribute('aria-busy');
        status.textContent = '';
    }
    function cancel() {
        if (!pending) return;
        pending.controller.abort();
        done(pending);
    }

    async function visit(target, opts = {}) {
        if (pending?.post && !opts.history) return;
        cancel();
        const previous = new URL(opts.history ? shown : location.href);
        const job = {controller:new AbortController(), post:!!opts.post};
        const signal = job.controller.signal;
        pending = job;
        job.timer = setTimeout(() => {
            body.setAttribute('data-visiting', '');
            main.setAttribute('aria-busy','true');
            status.textContent = job.post ? 'Kaydediliyor…' : 'Sayfa yükleniyor…';
        }, 180);
        const request = {signal, headers:{'X-STS-Visit':'1'}, cache:'no-store', mode:'same-origin', credentials:'same-origin'};
        let destination = target;
        let committed = false;
        try {
            let response;
            if (opts.post) {
                // A write is sent exactly once. The opt-in response preserves the
                // server's redirect fragment, which fetch otherwise drops.
                response = await fetch(target, {...request, method:'POST', body:opts.post});
                if (response.ok && response.headers.get('content-type')?.includes('application/json')) {
                    const redirect = await response.json();
                    if (typeof redirect.location !== 'string') throw new Error('Missing redirect');
                    destination = new URL(redirect.location, location.origin);
                    if (!local(destination)) throw new Error('Invalid redirect');
                    if (!route.test(destination.pathname)) return location.replace(destination.href);
                    response = null;
                }
            }
            if (!response) response = await fetch(destination, request);
            if (signal.aborted) return;
            const url = new URL(response.url);
            if (!local(url)) throw new Error('Unexpected origin');
            if (!response.redirected) url.hash = destination.hash;
            if (url.pathname === '/login') return location.replace(url.href);
            if (!response.headers.get('content-type')?.includes('text/html')) throw new Error('Not HTML');
            const html = await response.text();
            if (signal.aborted) return;
            const next = new DOMParser().parseFromString(html,'text/html');
            if (!next.querySelector('body.page-app #main-content') || !next.querySelector('.workspace-header__inner') ||
                !next.querySelector('#site-sidebar .topnav') || csrf(next) !== csrf(document) ||
                next.body.dataset.visitVersion !== body.dataset.visitVersion) {
                if (response.ok && (!job.post || destination !== target)) return location.replace(url.href);
                throw new Error('Unexpected response');
            }
            const old = snapshot();
            const saved = opts.history ? positions.get(opts.history) : null;
            if (!opts.history) remember();
            const push = !opts.history && url.href !== location.href;
            current = opts.history || (push ? ++serial : current);
            if (push) history.pushState({sts:current}, '', url);
            else history.replaceState({...history.state,sts:current},'',url);
            committed = true;
            shown = url;
            const from = saved?.referrer ?? (job.post && previous.pathname === url.pathname
                ? pages.referrer : previous.href);
            render(next, from);
            restore(url, previous, opts, old, saved);
            done(job);
            status.textContent = document.title;
        } catch (error) {
            if (signal.aborted) return;
            if (committed || opts.history) return location.replace(location.href);
            const container = document.querySelector('dialog[open]') || main.firstElementChild;
            let alert = container.querySelector('[data-visit-error]');
            if (!alert) {
                alert = document.createElement('p');
                alert.setAttribute('role','alert');
                alert.setAttribute('data-visit-error','');
                alert.className = 'alert alert--error';
                container.prepend(alert);
            }
            alert.textContent = job.post
                ? 'İşlem sonucu alınamadı. Tekrar göndermeden önce kaydı kontrol edin.'
                : 'Sayfa açılamadı. Bağlantınızı kontrol edip yeniden deneyin.';
            alert.scrollIntoView({block:'nearest'});
        } finally {
            done(job);
        }
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey ||
            event.altKey || event.shiftKey) return;
        const a = event.target.closest?.('a[href]');
        if (!a || !self(a.target) || a.hasAttribute('download') || a.matches('[data-native],[data-attendance-month]')) return;
        const url = new URL(a.href);
        if (!local(url) || !route.test(url.pathname) || url.searchParams.has('fragment')) return;
        if (path(url) === path(location) && a.href.includes('#')) return;
        event.preventDefault();
        if (pending?.post) return;
        const tab = !!a.closest('.tab-bar,.automation-tabs');
        if (url.href === location.href || (tab && a.getAttribute('aria-current') === 'page')) {
            cancel();
            return;
        }
        visit(url, {tab, keep: url.pathname === location.pathname &&
            url.searchParams.get('archived') !== new URL(location.href).searchParams.get('archived')});
    });

    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target, button = event.submitter;
        const method = (button?.getAttribute('formmethod') || form.method).toLowerCase();
        const url = new URL(button?.getAttribute('formaction') || form.getAttribute('action') || location.href, location.href);
        if (!local(url) || !self(button?.getAttribute('formtarget') || form.target) ||
            form.matches('[data-native],[data-profile-photo-upload]') || form.enctype !== 'application/x-www-form-urlencoded' ||
            (method !== 'get' && method !== 'post')) return;
        if (method === 'get' && !route.test(url.pathname)) return;
        if (method === 'post' && (!form.querySelector('input[name="_csrf"]') ||
            !/^\/(?:schools|departments|classes|students|guardians|internships|admin|notifications|reports)(?:\/|$)/.test(url.pathname))) return;
        event.preventDefault();
        if (pending?.post) return;
        const data = new FormData(form, button || undefined);
        if (button?.name && !data.has(button.name)) data.append(button.name, button.value);
        const fields = new URLSearchParams(data);
        if (method === 'get') url.search = fields;
        visit(url, {post:method === 'post' ? fields : null, keep:true});
    });

    window.addEventListener('popstate', event => {
        const url = new URL(location.href);
        if (event.state?.sts === current && !pending) return;
        if (!event.state?.sts && path(url) === path(shown)) {
            history.replaceState({...history.state,sts:current},'',url);
            return;
        }
        if (pending?.post) { cancel(); location.replace(url.href); return; }
        remember();
        visit(url,{history:event.state?.sts || ++serial});
    });
    window.addEventListener('pagehide', () => { remember(); cancel(); });
    window.addEventListener('pageshow', event => {
        if (event.persisted && positions.has(current)) window.scrollTo(0,positions.get(current).y);
    });
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape' && pending && !pending.post) cancel();
    });
})();
