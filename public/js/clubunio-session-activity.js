(() => {
    'use strict';
    if (window.clubunioSessionActivityInstalled) return;
    const script = document.currentScript;
    if (!script?.dataset.activityUrl || !script?.dataset.csrf) return;
    window.clubunioSessionActivityInstalled = true;
    const endpoint = script.dataset.activityUrl;
    const csrf = script.dataset.csrf;
    let lastInteraction = 0;
    let lastSent = Date.now();
    let sending = false;
    for (const type of ['pointerdown', 'keydown', 'touchstart', 'scroll']) {
        window.addEventListener(type, event => {
            if (event.isTrusted && !document.hidden) lastInteraction = Date.now();
        }, { passive: true });
    }
    setInterval(async () => {
        if (sending || document.hidden || lastInteraction <= lastSent || Date.now() - lastInteraction > 60000) return;
        sending = true;
        lastSent = Date.now();
        try {
            await fetch(endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        } catch (_) { /* A failed request never extends the server session. */ }
        finally { sending = false; }
    }, 60000);
})();
