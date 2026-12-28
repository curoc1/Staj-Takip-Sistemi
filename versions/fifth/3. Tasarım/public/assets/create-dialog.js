'use strict';

window.stsPage.register(view => {
    const scrollKey = 'sts-create-dialog-scroll';
    const archived = new URLSearchParams(location.search).get('archived') === '1';

    let restoredTop = null;

    try {
        const saved = JSON.parse(sessionStorage.getItem(scrollKey) || 'null');
        sessionStorage.removeItem(scrollKey);
        const navigation = performance.getEntriesByType('navigation')[0];
        if ((!view.initial || navigation?.redirectCount) && saved?.path === location.pathname) {
            restoredTop = saved.top;
            if (view.initial) view.on(window, 'pageshow', () => window.scrollTo(0, saved.top), { once: true });
        }
    } catch {
        // The form still submits when browser storage is unavailable.
    }

    for (const launcher of document.querySelectorAll('[data-open-create]')) {
        const dialog = document.getElementById(launcher.dataset.openCreate);
        if (!dialog?.showModal) continue;

        let openingTop;
        function open() {
            openingTop = window.scrollY;
            const focusTarget = dialog.querySelector('[data-form-error]') || dialog.querySelector('h2');
            focusTarget.setAttribute('autofocus', '');
            dialog.showModal();
            dialog.scrollTop = 0;
        }

        launcher.addEventListener('click', open);
        dialog.addEventListener('keydown', event => {
            if (event.key !== 'Tab' || event.defaultPrevented) return;
            const stops = [...dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')]
                .filter(el => el.tabIndex >= 0 && !el.matches(':disabled') && el.getClientRects().length);
            const first = stops[0];
            const last = stops[stops.length - 1];
            if (!first) return;
            const active = document.activeElement;
            if (event.shiftKey && (active === first || !stops.includes(active))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && active === last) {
                event.preventDefault();
                first.focus();
            }
        });
        dialog.addEventListener('close', () => {
            for (const form of dialog.querySelectorAll('form')) {
                // A failed create POST renders the draft as HTML defaults. Restore
                // the fresh form defaults before asking the browser to reset it.
                if (!dialog.hasAttribute('data-edit-dialog') && form.querySelector('[data-form-error]')) {
                    for (const input of form.querySelectorAll('input:not([type="hidden"]), textarea')) {
                        if (input.type === 'checkbox') input.defaultChecked = input.hasAttribute('data-default-checked');
                        else input.defaultValue = input.dataset.defaultValue ?? '';
                    }
                    for (const select of form.querySelectorAll('select')) {
                        for (const option of select.options) {
                            option.defaultSelected = option.value === (select.dataset.defaultValue ?? '');
                        }
                    }
                }
                form.reset();
                form.removeAttribute('data-form-retry');
            }
            dialog.querySelector('[data-form-error]')?.remove();
            dialog.removeAttribute('data-reopen-create');
            launcher.focus({ preventScroll: true });
            window.scrollTo(0, openingTop);
        });
        for (const cancel of dialog.querySelectorAll('[data-close-create]')) {
            cancel.addEventListener('click', () => dialog.close());
        }

        for (const form of dialog.querySelectorAll('form')) {
            form.addEventListener('formdata', event => {
                if (archived) event.formData.set('_list_archived', '1');
                if (form.hasAttribute('data-return-month')) {
                    const month = new URLSearchParams(location.search).get('month');
                    if (month) event.formData.set('_return_month', month);
                }
            });
            form.addEventListener('submit', event => {
                if (event.defaultPrevented) return;
                try {
                    sessionStorage.setItem(scrollKey, JSON.stringify({ path: location.pathname, top: window.scrollY }));
                } catch {
                    // Submit normally when browser storage is unavailable.
                }
            });
        }

        if (dialog.hasAttribute('data-reopen-create') || (dialog.id === 'student-edit' && location.hash === '#student-edit')) {
            if (dialog.dataset.editDraft) {
                const form = dialog.querySelector('form');
                for (const [name, value] of Object.entries(JSON.parse(dialog.dataset.editDraft))) {
                    form.elements.namedItem(name).value = value;
                }
                delete dialog.dataset.editDraft;
            }
            open();
            if (restoredTop !== null) openingTop = restoredTop;
        }
    }
});
