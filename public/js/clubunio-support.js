if (/^#(?:faq-[a-z0-9_-]+|article-(?:[0-9]+|wiki-(?:de|en)|kb-[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}))$/.test(location.hash)) {
    const source = document.getElementById(location.hash.slice(1));
    if (source instanceof HTMLDetailsElement) source.open = true;
}

function appendSupportEmphasis(container, text) {
    let offset = 0;
    for (const match of text.matchAll(/(?<!\*)\*\*([^*\r\n]+)\*\*(?!\*)|(?<!\*)\*([^*\r\n]+)\*(?!\*)/g)) {
        container.append(text.slice(offset, match.index));
        const emphasis = document.createElement(match[1] ? 'strong' : 'em');
        emphasis.textContent = match[1] ?? match[2];
        container.append(emphasis);
        offset = match.index + match[0].length;
    }
    container.append(text.slice(offset));
}

const guideLabels = document.currentScript?.dataset ?? {};

function supportQuestion(form) {
    const body = new FormData(form);
    if (guideLabels.surface) body.set('surface', guideLabels.surface);
    if (form.dataset.guide) body.set('previous_guide', form.dataset.guide);
    else if (form.dataset.topic) body.set('previous_topic', form.dataset.topic);
    return body;
}

function guideLink(guide) {
    if (!guide || !['web', 'app'].includes(guide.surface) || typeof guide.key !== 'string'
        || !/^[a-z0-9_-]+$/.test(guide.key) || !guide.title || !Number.isInteger(guide.revision)
        || guide.revision < 1 || typeof guide.url !== 'string') return null;
    // Only link to the public help page, never to a URL from editorial text.
    const url = new URL('/help', location.href);
    url.searchParams.set('tab', 'knowledge');
    url.searchParams.set('surface', guide.surface);
    url.hash = 'faq-' + guide.key;
    if (guide.url !== url.pathname + url.search + url.hash) return null;
    const link = document.createElement('a');
    link.href = url.href;
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.textContent = guide.title + ' · ' + guideLabels[guide.surface] + ' · #' + guide.revision;
    link.setAttribute('aria-label', link.textContent + ' · ' + guideLabels.newTab);
    link.title = guideLabels.newTab;
    return link;
}

function addGuideSource(form, container, data) {
    delete form.dataset.guide;
    form.dataset.topic = data.source || '';
    const link = guideLink(data.guide);
    if (!link) return false;
    form.dataset.guide = data.guide.surface + ':' + data.guide.key;
    container.append(' ' + form.dataset.source + ' ', link);
    return true;
}

function enableGuideSuggestions(form) {
    const input = form.elements.subject;
    const output = form.querySelector('output');
    form.querySelector('#ticket-suggestion-hint').hidden = false;
    let timer, request;
    const recent = [];
    const clear = () => {
        clearTimeout(timer);
        request?.abort();
        request = null;
        output.replaceChildren();
        output.hidden = true;
    };
    const refresh = event => {
        clear();
        const subject = input.value.trim().slice(0, 160);
        if (event?.isComposing || Array.from(subject).length < 4) return;
        timer = setTimeout(async () => {
            // Leave room for ticket submission and navigation under the shared endpoint limit.
            const now = Date.now();
            while (recent.length && recent[0] <= now - 60000) recent.shift();
            if (recent.length >= 6) {
                output.textContent = form.dataset.suggestionsUnavailable;
                output.hidden = false;
                return;
            }
            recent.push(now);
            const controller = new AbortController();
            request = controller;
            const timeout = setTimeout(() => controller.abort(), 8000);
            // Never serialize the ticket form. Message and attachment must stay on the device.
            const body = new FormData();
            body.set('_token', form.elements._token.value);
            body.set('operation', 'suggest');
            body.set('body', subject);
            body.set('surface', guideLabels.surface);
            try {
                const response = await fetch(location.pathname, {
                    method: 'POST', credentials: 'same-origin', redirect: 'error', body,
                    headers: {Accept: 'application/json'}, signal: controller.signal,
                });
                if (!response.ok) throw new Error();
                const {data} = await response.json();
                if (controller.signal.aborted) throw new Error();
                const links = data.suggestions.slice(0, 3).map(guideLink).filter(Boolean);
                if (links.length) {
                    const heading = document.createElement('strong');
                    heading.textContent = form.dataset.suggestionsHeading;
                    output.append(heading);
                    for (const link of links) output.append(document.createElement('br'), link);
                } else output.textContent = form.dataset.suggestionsEmpty;
                output.hidden = false;
            } catch {
                if (controller === request) {
                    output.textContent = form.dataset.suggestionsUnavailable;
                    output.hidden = false;
                }
            } finally {
                clearTimeout(timeout);
            }
        }, 650);
    };
    input.addEventListener('input', refresh);
    input.addEventListener('compositionend', refresh);
    form.addEventListener('submit', clear);
    refresh();
}

const ticketDraft = document.querySelector('[data-support-suggestions]');
if (ticketDraft?.dataset.supportSuggestions !== undefined) enableGuideSuggestions(ticketDraft);

document.querySelector('[data-support-guide]')?.addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    if (form.dataset.supportChat !== undefined) {
        await sendSupportChat(form);
        return;
    }
    const output = form.querySelector('output');
    const button = form.querySelector('button');
    button.disabled = true;
    try {
        const dataToSend = supportQuestion(form);
        const reply = await fetch(location.pathname, {
            method: 'POST', body: dataToSend, credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (!reply.ok) throw new Error();
        const {data} = await reply.json();
        const turn = document.createElement('p');
        if (data.ai) {
            turn.append(form.dataset.ai + ': ');
            appendSupportEmphasis(turn, data.text);
        } else {
            turn.textContent = data.text;
        }
        output.append(turn);
        while (output.children.length > 8) output.firstElementChild.remove();
        form.elements.body.value = '';
        if (addGuideSource(form, turn, data)) return;
        if (form.dataset.knowledge && (data.article || data.source)) {
            const link = document.createElement('a');
            const target = new URL(form.dataset.knowledge, location.href);
            const page = new URL(location.href || location.pathname, target);
            if (target.origin === page.origin && /^https?:$/.test(target.protocol)) {
                target.hash = data.article ? 'article-' + data.article.id : 'faq-' + data.source;
                link.href = target.href;
                link.textContent = form.dataset.source + (data.article ? ': ' + data.article.title : '');
                turn.append(' ', link);
            }
        } else if (data.article) {
            const source = document.createElement('span');
            source.textContent = ' (' + form.dataset.source + ': ' + data.article.title + ')';
            turn.append(source);
        }
        if (data.source && document.getElementById('faq-' + data.source)) {
            const link = document.createElement('a');
            link.href = '#faq-' + data.source;
            link.textContent = form.dataset.source;
            link.onclick = () => { document.getElementById('faq-' + data.source).open = true; };
            turn.append(' ', link);
        }
    } catch {
        output.textContent = form.dataset.error;
    } finally {
        button.disabled = false;
    }
});

async function sendSupportChat(form) {
    if (form.dataset.sending === '1') return;
    const input = form.elements.body;
    const question = input.value.trim();
    if (!question) return;
    const log = form.querySelector('output');
    const button = form.querySelector('button');
    const message = (kind, author, text) => {
        const bubble = document.createElement('div');
        bubble.className = 'cs-chat-message cs-chat-' + kind;
        const heading = document.createElement('strong');
        heading.textContent = author;
        const content = document.createElement('p');
        content.textContent = text;
        bubble.append(heading, content);
        log.append(bubble);
        log.scrollTop = log.scrollHeight;
        return {bubble, content};
    };
    const dataToSend = supportQuestion(form);
    message('user', form.dataset.you, question);
    const pending = message('pending', form.dataset.assistant, form.dataset.pending);
    form.dataset.sending = '1';
    button.disabled = true;
    input.value = '';
    const abort = new AbortController();
    const timeout = setTimeout(() => abort.abort(), 60000);
    try {
        const reply = await fetch(location.pathname, {
            method: 'POST', body: dataToSend, credentials: 'same-origin',
            headers: {Accept: 'application/json'}, signal: abort.signal,
        });
        if (!reply.ok) throw new Error();
        const {data} = await reply.json();
        pending.content.textContent = '';
        if (data.ai) appendSupportEmphasis(pending.content, data.text);
        else pending.content.textContent = data.text;
        pending.bubble.className = 'cs-chat-message cs-chat-assistant';
        if (!addGuideSource(form, pending.bubble, data) && (data.article || data.source)) {
            const target = new URL(form.dataset.knowledge, location.href);
            if (target.origin === location.origin) {
                target.hash = data.article ? 'article-' + data.article.id : 'faq-' + data.source;
                const source = document.createElement('a');
                source.href = target.href;
                source.textContent = form.dataset.source + (data.article ? ': ' + data.article.title : '');
                pending.bubble.append(source);
            }
        }
    } catch {
        pending.content.textContent = form.dataset.error;
        pending.bubble.className = 'cs-chat-message cs-chat-error';
        if (!input.value) input.value = question;
    } finally {
        clearTimeout(timeout);
        delete form.dataset.sending;
        button.disabled = false;
        log.scrollTop = log.scrollHeight;
        input.focus();
    }
}

const chatForm = document.querySelector('[data-support-chat]');
if (chatForm?.dataset.supportChat !== undefined) {
    chatForm.elements.body.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            chatForm.requestSubmit();
        }
    });
}
