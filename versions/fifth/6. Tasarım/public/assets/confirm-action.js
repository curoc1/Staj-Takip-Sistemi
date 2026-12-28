'use strict';

window.stsPage.register(view => {
    const dialog = document.getElementById('action-confirmation');
    if (!dialog?.showModal) return;

    const accept = dialog.querySelector('[data-accept-action]');
    const cancel = dialog.querySelector('[data-cancel-action]');
    let pending;
    let approved;

    view.on(document, 'submit', event => {
        const button = event.submitter;
        if (!button?.hasAttribute('data-confirm-target') || event.defaultPrevented || button === approved) return;
        event.preventDefault();
        if (dialog.open) return;
        pending = button;
        const label = button.textContent.trim();
        dialog.querySelector('h2').textContent = label + ' — ' + button.dataset.confirmTarget;
        dialog.querySelector('p').textContent = button.dataset.confirmEffect;
        accept.textContent = label;
        dialog.showModal();
        cancel.focus();
    }, true);

    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const wrapTo = event.shiftKey && document.activeElement === cancel ? accept
            : !event.shiftKey && document.activeElement === accept ? cancel : null;
        if (wrapTo) {
            event.preventDefault();
            wrapTo.focus();
        }
    });
    cancel.addEventListener('click', () => dialog.close());
    accept.addEventListener('click', () => {
        const button = pending;
        dialog.close();
        approved = button;
        try {
            button.form.requestSubmit(button);
        } finally {
            approved = null;
        }
    });
    dialog.addEventListener('close', () => {
        pending?.focus();
        pending = null;
    });
    for (const button of document.querySelectorAll('button[data-confirm-target]')) {
        button.disabled = false;
    }
});
