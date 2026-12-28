'use strict';

window.stsPage.register(view => {
    const compactSidebar = window.matchMedia('(max-width: 1079px)');
    let openPane = null;

    function closePane(returnFocus = false) {
        if (!openPane) return;
        const { panel, button } = openPane;
        panel.classList.remove('sidebar-open');
        button.setAttribute('aria-expanded', 'false');
        openPane = null;
        if (returnFocus) button.focus();
    }

    for (const button of document.querySelectorAll('.sidebar-toggle')) {
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        if (!panel) continue;

        document.body.classList.add('has-sidebar-toggle');
        button.hidden = false;
        const closeButton = panel.querySelector('.sidebar-close');
        if (closeButton) {
            closeButton.hidden = false;
            view.on(closeButton, 'click', () => closePane(true));
        }
        view.on(button, 'click', () => {
            if (openPane?.panel === panel) {
                closePane(true);
                return;
            }
            closePane();
            openPane = { panel, button };
            panel.classList.add('sidebar-open');
            button.setAttribute('aria-expanded', 'true');
            closeButton?.focus();
        });
    }

    view.on(document, 'keydown', (event) => {
        if (event.key === 'Escape' && !document.querySelector('dialog:modal')) closePane(true);
    });
    view.on(document, 'click', (event) => {
        if (openPane && !openPane.panel.contains(event.target) && !openPane.button.contains(event.target)) {
            closePane();
        }
    });
    view.on(compactSidebar, 'change', () => closePane());

    const navigationSettings = document.querySelector('.navigation-settings');
    const settingsButton = document.querySelector('[data-open-navigation-settings]');
    if (navigationSettings && settingsButton && typeof navigationSettings.showModal === 'function') {
        settingsButton.hidden = false;
        view.on(settingsButton, 'click', () => {
            navigationSettings.querySelector('form').reset();
            navigationSettings.showModal();
        });
        for (const button of navigationSettings.querySelectorAll('[data-close-navigation-settings]')) {
            button.addEventListener('click', () => navigationSettings.close());
        }
    }

    const schoolExplorer = document.getElementById('school-explorer');
    const { navigationScope, rememberBranches } = document.body.dataset;
    const storageKey = 'sts-design2-school-branches';
    const branches = new Set();
    const remembersBranches = rememberBranches === '1';

    if (navigationScope) {
        try {
            if (remembersBranches) {
                const saved = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
                if (saved?.scope === navigationScope && Array.isArray(saved.branches)) {
                    for (const key of saved.branches) branches.add(key);
                }
            } else {
                sessionStorage.removeItem(storageKey);
            }
        } catch {
            // Navigation still works when storage is unavailable.
        }
    }

    if (schoolExplorer) {
        const indexDefaults = schoolExplorer.hasAttribute('data-index-defaults');

        for (const button of schoolExplorer.querySelectorAll('.tree-branch__toggle')) {
            const panel = document.getElementById(button.getAttribute('aria-controls'));
            const key = button.closest('[data-branch]').dataset.branch;
            const defaultOpen = button.getAttribute('aria-expanded') === 'true';

            function setExpanded(expanded) {
                button.setAttribute('aria-expanded', String(expanded));
                panel.hidden = !expanded;
            }

            if (!indexDefaults && branches.has(key)) setExpanded(true);
            if (indexDefaults) {
                view.on(window, 'pageshow', event => {
                    if (!event.persisted) return;
                    if (!defaultOpen && panel.contains(document.activeElement)) button.focus({ preventScroll: true });
                    setExpanded(defaultOpen);
                });
            }

            button.addEventListener('click', () => {
                const expanded = panel.hidden;
                setExpanded(expanded);
                if (!remembersBranches) return;
                if (expanded) branches.add(key);
                else branches.delete(key);
                try {
                    sessionStorage.setItem(storageKey, JSON.stringify({ scope: navigationScope, branches: [...branches] }));
                } catch {
                    // Expansion remains available when storage is unavailable.
                }
            });
        }
    }
});
