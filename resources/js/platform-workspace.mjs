// Progressive enhancement only: links and mutation forms stay server-rendered.
document.documentElement.classList.add('cu-platform-enhanced');
const menu = document.querySelector('[data-platform-menu]');
const scrim = document.querySelector('[data-platform-menu-close]');
const sidebar = document.querySelector('.cu-platform-sidebar');
const shell = document.querySelector('.cu-platform-shell');
const mobile = matchMedia('(max-width:800px)');
function syncSidebar() {
    if (sidebar) sidebar.inert = mobile.matches && !document.body.hasAttribute('data-menu-open');
    if (shell) shell.inert = mobile.matches && document.body.hasAttribute('data-menu-open');
}
function closeMenu() {
    document.body.removeAttribute('data-menu-open');
    menu?.setAttribute('aria-expanded', 'false');
    if (scrim) scrim.hidden = true;
    syncSidebar();
}
menu?.addEventListener('click', () => {
    const open = !document.body.hasAttribute('data-menu-open');
    document.body.toggleAttribute('data-menu-open', open);
    menu.setAttribute('aria-expanded', String(open));
    if (scrim) scrim.hidden = !open;
    syncSidebar();
    if (open) document.querySelector('.cu-platform-sidebar nav a')?.focus();
});
mobile.addEventListener('change', closeMenu);
syncSidebar();
scrim?.addEventListener('click', () => { closeMenu(); menu?.focus(); });
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && document.body.hasAttribute('data-menu-open')) {
        closeMenu(); menu?.focus();
    }
    if (event.key === 'Tab' && mobile.matches && document.body.hasAttribute('data-menu-open')) {
        const items = [...sidebar.querySelectorAll('a[href],button')];
        const first = items[0], last = items.at(-1);
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
    }
});
const returnFocus = new WeakMap();
function showDialog(dialog, trigger) {
    if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;
    returnFocus.set(dialog, trigger || document.activeElement);
    dialog.showModal();
}
document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-platform-dialog-open]');
    if (trigger) {
        const dialog = document.getElementById(trigger.dataset.platformDialogOpen);
        if (dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function') {
            event.preventDefault(); showDialog(dialog, trigger);
        }
    }
    const close = event.target.closest('[data-platform-dialog-close]');
    if (close) close.closest('dialog')?.close();
});
for (const dialog of document.querySelectorAll('dialog.platform-dialog')) {
    dialog.addEventListener('close', () => returnFocus.get(dialog)?.focus());
    dialog.addEventListener('click', event => {
        const rect = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
    });
    if (dialog.hasAttribute('data-platform-dialog-auto-open')) showDialog(dialog);
}
for (const workspace of document.querySelectorAll('[data-platform-workspace]')) {
    const links = [...workspace.querySelectorAll('[data-platform-section]')];
    const panels = [...workspace.querySelectorAll('[data-platform-panel]')];
    const aliases = { club: 'general', brand: 'general', domains: 'infrastructure', 'document-storage': 'infrastructure' };
    function activate(section, update = false) {
        if (!panels.some(panel => panel.dataset.platformPanel === section)) return;
        panels.forEach(panel => { panel.hidden = panel.dataset.platformPanel !== section; });
        links.forEach(link => {
            if (link.dataset.platformSection === section) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        if (update) {
            const url = new URL(location.href);
            url.searchParams.set('section', section); url.hash = section;
            history.pushState({}, '', url);
        }
    }
    links.forEach(link => link.addEventListener('click', event => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); activate(link.dataset.platformSection, true);
    }));
    function fromLocation() {
        const hash = location.hash.slice(1);
        activate(aliases[hash] || hash || new URL(location.href).searchParams.get('section') || 'monitoring');
    }
    window.addEventListener('popstate', fromLocation);
    window.addEventListener('hashchange', fromLocation);
    // Validation's server-selected panel takes precedence over an old hash.
    if (!document.querySelector('.errors[role="alert"]')) fromLocation();
}
function revealHash() {
    const id = location.hash.slice(1);
    if (!id) return;
    const target = document.getElementById(id);
    if (target instanceof HTMLDialogElement) showDialog(target);
    else if (target) {
        let parent = target;
        while (parent) { if (parent instanceof HTMLDetailsElement) parent.open = true; parent = parent.parentElement; }
    }
}
revealHash();
window.addEventListener('hashchange', revealHash);

for (const input of document.querySelectorAll('[data-platform-table-filter]')) {
    const table = document.getElementById(input.dataset.platformTableFilter);
    input.addEventListener('input', () => {
        const query = input.value.trim().toLocaleLowerCase();
        table?.querySelectorAll('tbody tr').forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase().includes(query); });
    });
}
