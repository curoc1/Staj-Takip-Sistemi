(() => {
    // Initial HTML, deferred controls and the visible brand images load independently.
    // Never make the page wait for hidden media or for a minimum animation duration.
    const root = document.documentElement;
    // Only direct entry and reload can show the opening placeholders.
    // In-app links and form redirects leave the previous screen intact.
    const navigationType = performance.getEntriesByType('navigation')[0]?.type;
    const fromApp = document.referrer.startsWith(location.origin + '/');
    const opening = navigationType === 'reload' || (!fromApp && navigationType !== 'back_forward');
    if (opening && document.readyState === 'loading') {
        root.setAttribute('data-sts-opening', '');
        const ready = () => {
            root.removeAttribute('data-sts-opening');
            clearTimeout(fallback);
            window.removeEventListener('keydown', escape);
        };
        const escape = event => { if (event.key === 'Escape') ready(); };
        const fallback = setTimeout(ready, 5000);
        window.addEventListener('pagehide', ready, {once:true});
        window.addEventListener('offline', ready, {once:true});
        window.addEventListener('keydown', escape);
        document.addEventListener('DOMContentLoaded', () => {
            if (!root.hasAttribute('data-sts-opening')) return;
            const logos = [...document.querySelectorAll('.login-logo, .brand img')].filter(img => !img.complete);
            if (!logos.length) return ready();
            const finish = () => { if (logos.every(img => img.complete)) ready(); };
            logos.forEach(img => {
                img.addEventListener('load', finish, {once:true});
                img.addEventListener('error', finish, {once:true});
            });
            setTimeout(ready, 1200);
            finish();
        }, {once:true});
    }


    let pending;

    function pageBusy(busy) {
        const main = document.getElementById('main-content');
        if (!main) return;
        if (busy) main.setAttribute('aria-busy', 'true');
        else main.removeAttribute('aria-busy');
        document.getElementById('page-loading-status').textContent = busy ? 'Sayfa yükleniyor…' : '';
    }

    function clear() {
        if (!pending) return;
        clearTimeout(pending.timer);
        clearTimeout(pending.recover);
        pending.signal?.removeEventListener('abort', clear);
        pageBusy(false);
        if (pending.upload) {
            pending.form.querySelector('[type=submit]').removeAttribute('aria-busy');
            pending.form.querySelector('[role="status"]').textContent = '';
        }
        pending = null;
    }

    function start(form, signal) {
        clear();
        const upload = form?.matches('[data-profile-photo-upload]');
        const timer = setTimeout(() => {
            if (upload) {
                form.querySelector('[type=submit]').setAttribute('aria-busy', 'true');
                form.querySelector('[role="status"]').textContent = 'Fotoğraf yükleniyor…';
            } else {
                pageBusy(true);
            }
        }, upload ? 0 : 120);
        pending = {form, upload, timer, signal};
        // A cancelled native request may leave the original page without an abort event.
        if (!signal || !upload) pending.recover = setTimeout(clear, 10000);
        signal?.addEventListener('abort', clear, {once: true});
    }

    // Observe the browser's own request, including POST and redirects. A handled
    // audit/calendar click, an invalid form or a new tab never navigates this window.
    if (window.navigation) {
        navigation.addEventListener('navigateerror', clear);
        navigation.addEventListener('navigate', event => {
            const url = new URL(event.destination.url);
            if (event.defaultPrevented || event.destination.sameDocument || event.hashChange ||
                event.downloadRequest != null || url.origin !== location.origin || url.pathname === '/reports.csv') {
                clear();
                return;
            }
            const source = event.sourceElement;
            let form = source?.form || source?.closest('form');
            if (!form && event.formData) {
                form = Array.from(document.forms).find(item => new URL(item.getAttribute('action') || location.href, location.href).href === url.href &&
                    (!item.matches('[data-profile-photo-upload]') || event.formData.get('operation') === 'save'));
            }
            start(form, event.signal);
        });
        // Keep the original form fields and submitter in the native POST.
        window.addEventListener('submit', event => {
            if (pending?.form === event.target) event.preventDefault();
        }, true);
    } else {
        const sameWindow = target => !target || target.toLowerCase() === '_self';
        window.addEventListener('click', event => {
            const link = event.target.closest?.('a[href]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
                event.altKey || event.shiftKey || !sameWindow(link.target) || link.hasAttribute('download')) return;
            const url = new URL(link.href);
            if (url.origin !== location.origin || url.pathname === '/reports.csv' ||
                (url.href.includes('#') && url.pathname === location.pathname && url.search === location.search)) return;
            start(null);
        });
        window.addEventListener('submit', event => {
            const form = event.target;
            const submitter = event.submitter;
            const target = submitter?.getAttribute('formtarget') ?? form.getAttribute('target');
            const action = submitter?.getAttribute('formaction') ?? form.getAttribute('action') ?? '';
            if (!event.defaultPrevented && sameWindow(target) && new URL(action, document.baseURI).origin === location.origin) {
                start(form);
            }
        });
        // Older engines expose no abort signal for the browser's Stop button.
        window.addEventListener('pointerdown', clear, true);
        window.addEventListener('keydown', clear, true);
    }

    window.addEventListener('pagehide', clear);
    window.addEventListener('pageshow', event => { if (event.persisted) clear(); });
    window.addEventListener('offline', clear);
    window.addEventListener('keydown', event => { if (event.key === 'Escape') clear(); });
})();
