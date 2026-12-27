export function navigationMotion() {
    const sidebar = document.querySelector('.fi-sidebar');
    if (!sidebar || sidebar.dataset.cuMotionReady) return;
    sidebar.dataset.cuMotionReady = '1';
    const marker = document.createElement('span');
    marker.className = 'cu-nav-orbit'; marker.setAttribute('aria-hidden', 'true');
    sidebar.append(marker);
    const active = () => [...sidebar.querySelectorAll('.fi-sidebar-item.fi-active > .fi-sidebar-item-btn, .fi-sidebar-item.fi-active > .cu-submenu-row > .fi-sidebar-item-btn')].filter(node => node.getClientRects().length).at(-1);
    const desktop = matchMedia('(min-width: 1024px)');
    let target;
    const move = node => {
        // The mobile active state scrolls with its link, without measuring each frame.
        if (!desktop.matches) return;
        target?.classList.remove('cu-orbit-target');
        target = node || active();
        const icon = target?.querySelector('svg');
        if (!icon || !target.getClientRects().length) { marker.style.opacity = '0'; return; }
        target.classList.add('cu-orbit-target');
        const base = sidebar.getBoundingClientRect(), box = icon.getBoundingClientRect();
        marker.style.transform = `translate(${box.left - base.left + box.width / 2 - 20}px, ${box.top - base.top + box.height / 2 - 20}px)`;
        marker.style.opacity = '1';
    };
    sidebar.querySelectorAll('.fi-sidebar-item-btn').forEach(link => {
        const label = link.querySelector('.fi-sidebar-item-label')?.textContent?.trim();
        if (label) { link.title = label; link.setAttribute('aria-label', label); }
    });
    sidebar.addEventListener('pointerover', event => { const link = event.target.closest('.fi-sidebar-item-btn'); if (link) move(link); });
    sidebar.addEventListener('pointerleave', () => move());
    sidebar.addEventListener('focusin', event => move(event.target.closest('.fi-sidebar-item-btn')));
    sidebar.addEventListener('focusout', () => requestAnimationFrame(() => { if (!sidebar.contains(document.activeElement)) move(); }));
    sidebar.querySelector('.fi-sidebar-nav')?.addEventListener('scroll', () => move(target), { passive: true });
    sidebar.addEventListener('click', () => requestAnimationFrame(() => move(target)));
    new ResizeObserver(() => move(target)).observe(sidebar);
    window.addEventListener('resize', () => {
        if (desktop.matches) return move();
        target?.classList.remove('cu-orbit-target');
        target = null;
    }, { passive: true });
    requestAnimationFrame(() => move());
}

export function setNavigationMotion(mode) {
    const full = mode === 'full' || (mode !== 'reduced' && !matchMedia('(prefers-reduced-motion: reduce)').matches);
    document.documentElement.dataset.cuMotion = full ? 'full' : 'reduced';
    // Keep cross-document opt-in stable while Chrome reveals the incoming page.
    return full;
}
