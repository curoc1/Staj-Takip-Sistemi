'use strict';

// Keep global listeners scoped to the view that installed them.
window.stsPage = (() => {
    const setup = [];
    let active;
    function create(referrer, initial) {
        const scope = new AbortController();
        const signal = scope.signal;
        return {
            referrer, initial, signal,
            dispose() { scope.abort(); },
            on(target, event, listener, options = {}) {
                target?.addEventListener(event, listener, {
                    ...(typeof options === 'boolean' ? {capture: options} : options), signal,
                });
            },
            ready(fn) {
                if (initial && document.readyState !== 'complete') this.on(window,'load',fn,{once:true});
                else queueMicrotask(() => { if (!signal.aborted) fn(); });
            },
            cleanup(fn) { signal.addEventListener('abort', fn, {once: true}); },
        };
    }
    active = create(document.referrer, true);
    return {
        register(init) { setup.push(init); init(active); },
        get referrer() { return active.referrer; },
        dispose() { active.dispose(); },
        mount(from) {
            active = create(from, false);
            for (const init of setup) init(active);
        }
    };
})();
