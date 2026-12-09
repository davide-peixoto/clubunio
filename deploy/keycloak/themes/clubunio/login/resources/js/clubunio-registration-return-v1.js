/* Navigation after completed required actions, never authentication. */
(() => {
  const continueRegistration = () => {
    const info = document.getElementById('kc-info-message');
    if (!info) return;
    const origins = new Set(['https://dev.clubunio.ch', 'https://stage.clubunio.com', 'https://app.clubunio.com']);
    for (const link of info.querySelectorAll('a[href]')) {
      let target;
      try { target = new URL(link.href, window.location.href); } catch { continue; }
      if (!origins.has(target.origin) || target.username || target.password ||
          target.pathname !== '/vereinslogin/oidc/callback' || target.search || target.hash) continue;
      window.location.replace(target.href);
      break;
    }
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', continueRegistration, {once: true});
  else continueRegistration();
})();
