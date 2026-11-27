/* Zero-FOUC saved theme preloader (CSP-safe external script) */
(() => {
    try {
        const saved = localStorage.getItem('nis_theme');
        if (saved && /^[a-z0-9-]{3,40}$/.test(saved)) {
            document.documentElement.setAttribute('data-theme', saved);
        }
    } catch {}
})();
