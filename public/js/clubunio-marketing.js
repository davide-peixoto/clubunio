const inquiryForm = document.querySelector('.inquiry-form');
const inquiryDisclosure = document.querySelector('#inquiry');
const openInquiry = () => {
    if (inquiryDisclosure?.tagName === 'DETAILS') inquiryDisclosure.open = true;
};
if (inquiryForm) {
    document.querySelectorAll('a[href="#inquiry"]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            openInquiry();
            inquiryForm.elements.namedItem('kind').value = link.dataset.inquiryKind || 'demo';
            inquiryForm.elements.namedItem('plan').value = link.dataset.inquiryPlan || '';
        });
    });
    const status = new URLSearchParams(window.location.search).get('inquiry');
    if (window.location.hash === '#inquiry' || ['success', 'failure', 'invalid', 'captcha'].includes(status)) openInquiry();
    window.addEventListener('hashchange', () => {
        if (window.location.hash === '#inquiry') openInquiry();
    });
}

const topicList = document.querySelector('.world-tabs');
if (topicList) {
    const tabs = [...topicList.querySelectorAll('a')];
    const panels = tabs.map(tab => document.querySelector(tab.getAttribute('href')));
    const activate = (index, focus = false) => {
        tabs.forEach((tab, i) => {
            tab.setAttribute('aria-selected', String(i === index));
            tab.tabIndex = i === index ? 0 : -1;
            panels[i].hidden = i !== index;
        });
        if (focus) tabs[index].focus();
    };
    topicList.setAttribute('role', 'tablist');
    tabs.forEach((tab, index) => {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[index].id);
        panels[index].setAttribute('role', 'tabpanel');
        panels[index].tabIndex = 0;
        tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            activate(index);
        });
        tab.addEventListener('keydown', event => {
            const destinations = {ArrowRight:(index + 1) % tabs.length, ArrowLeft:(index + tabs.length - 1) % tabs.length, Home:0, End:tabs.length - 1};
            if (Object.hasOwn(destinations, event.key)) {
                event.preventDefault();
                activate(destinations[event.key], true);
            }
        });
    });
    const fromHash = () => {
        const index = panels.findIndex(panel => '#'+panel.id === window.location.hash);
        if (index >= 0) activate(index);
        return index;
    };
    activate(Math.max(0, fromHash()));
    window.addEventListener('hashchange', fromHash);
}

const worldIllustration = document.querySelector('.club-world');
const motionToggle = document.querySelector('.motion-toggle');
if (worldIllustration && motionToggle && window.matchMedia) {
    const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
    let paused = preference.matches;
    const update = () => {
        motionToggle.hidden = preference.matches;
        worldIllustration.classList.add('motion-enabled');
        worldIllustration.classList.toggle('motion-paused', paused);
        motionToggle.setAttribute('aria-pressed', String(paused));
        motionToggle.textContent = paused ? motionToggle.dataset.playLabel : motionToggle.dataset.pauseLabel;
    };
    motionToggle.addEventListener('click', () => { paused = !paused; update(); });
    preference.addEventListener('change', event => { paused = event.matches; update(); });
    update();
}

const lightbox = document.querySelector('#marketing-lightbox');
if (lightbox && typeof lightbox.showModal === 'function') {
    const preview = lightbox.querySelector('img');
    const caption = lightbox.querySelector('p');
    const close = lightbox.querySelector('button');
    let opener;
    document.querySelectorAll('a[data-lightbox]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            preview.src = link.href;
            preview.alt = link.dataset.previewLabel || link.querySelector('img')?.alt || '';
            if (caption) caption.textContent = preview.alt;
            lightbox.showModal();
        });
    });
    close.addEventListener('click', () => lightbox.close());
    lightbox.addEventListener('click', event => {
        if (event.target === lightbox) lightbox.close();
    });
    lightbox.addEventListener('close', () => {
        preview.removeAttribute('src');
        opener?.focus();
    });
}
