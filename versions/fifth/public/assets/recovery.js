(() => {
    const code = window.location.hash.slice(1);
    if (/^[0-9a-f]{64}$/.test(code)) {
        const label = document.querySelector('#recovery-code');
        label.querySelector('input').value = code;
        label.hidden = true;
        history.replaceState(null, '', location.pathname);
    }
})();
