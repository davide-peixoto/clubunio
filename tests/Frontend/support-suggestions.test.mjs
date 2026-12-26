import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {test} from 'node:test';
import {runInNewContext} from 'node:vm';

const script = await readFile(new URL('../../public/js/clubunio-support.js', import.meta.url), 'utf8');
const guide = {key: 'expense_review', surface: 'app', revision: 2, title: 'Review <img> expenses',
    url: '/help?tab=knowledge&surface=app#faq-expense_review'};
const ok = data => ({ok: true, json: async () => ({data})});

function setup(responder, chat = false) {
    const element = tag => ({
        tag, children: [], listeners: {}, textContent: '',
        addEventListener(name, fn) { this.listeners[name] = fn; },
        setAttribute(name, value) { this[name] = value; },
        append(...nodes) { this.children.push(...nodes); },
        replaceChildren() { this.children = []; this.textContent = ''; },
        focus() {},
    });
    const output = element('output');
    const subject = {...element('input'), value: ''};
    const form = {...element('form'),
        dataset: chat ? {supportChat: '', source: 'Source', error: 'Error'} :
            {supportSuggestions: '', suggestionsHeading: 'Guides', suggestionsEmpty: 'No matches',
                suggestionsUnavailable: 'Unavailable'},
        elements: {subject, _token: {value: 'csrf'}, body: {...element('textarea'), value: 'Private details'},
            attachment: {value: 'private.pdf'}},
        querySelector: selector => selector === 'output' ? output : element('other'),
    };
    const calls = [];
    const timers = new Map();
    const path = chat ? '/platform/support' : '/support/club/1';
    runInNewContext(script, {
        document: {
            currentScript: {dataset: {surface: 'web', web: 'Web', app: 'App', newTab: 'New tab'}},
            querySelector: selector => (chat ? ['[data-support-guide]', '[data-support-chat]'] :
                ['[data-support-suggestions]']).includes(selector) ? form : null,
            createElement: element,
        },
        location: {pathname: path, hash: '', origin: 'https://unit.invalid', href: 'https://unit.invalid' + path},
        URL, AbortController,
        FormData: class extends Map {
            constructor(source) {
                super();
                if (source) for (const [key, field] of Object.entries(source.elements)) this.set(key, field.value);
            }
        },
        setTimeout(handler, ms) { timers.set(handler, ms); return handler; },
        clearTimeout(handler) { timers.delete(handler); },
        fetch: (url, request) => { calls.push({url, ...request}); return responder(); },
    });
    return {
        form, calls, output,
        type(value) { subject.value = value; subject.listeners.input({}); },
        submit() { return form.listeners.submit({currentTarget: form, preventDefault() {}}); },
        async tick() {
            for (const [handler, ms] of [...timers]) if (ms === 650) {
                timers.delete(handler);
                await handler();
            }
        },
    };
}

test('ticket suggestions debounce the subject, keep private fields local and preserve the draft', async () => {
    const draft = setup(() => ok({suggestions: [guide]}));
    draft.type('abc');
    await draft.tick();
    draft.type('Expenses');
    draft.type('  Expense review  ');
    assert.equal(draft.calls.length, 0);
    await draft.tick();
    assert.equal(draft.calls.length, 1);
    const [request] = draft.calls;
    assert.equal(request.method, 'POST');
    assert.equal(request.url, '/support/club/1');
    assert.deepEqual(Object.fromEntries(request.body), {
        _token: 'csrf', operation: 'suggest', surface: 'web', body: 'Expense review',
    });
    const link = draft.output.children.at(-1);
    assert.equal(link.tag, 'a');
    assert.equal(link.href, 'https://unit.invalid' + guide.url);
    assert.equal(link.textContent, 'Review <img> expenses · App · #2');
    assert.equal(link.target, '_blank');
    assert.equal(link.rel, 'noopener noreferrer');
    assert.equal(draft.form.elements.body.value, 'Private details');
    assert.equal(draft.form.elements.attachment.value, 'private.pdf');
});

test('stale and external suggestions cannot replace the current result or submit a ticket', async () => {
    let resolveFirst;
    let count = 0;
    const draft = setup(() => ++count === 1 ? new Promise(resolve => { resolveFirst = resolve; })
        : ok({suggestions: [{...guide, url: 'https://other.invalid' + guide.url}]}));
    draft.type('Old subject');
    const old = draft.tick();
    draft.type('New subject');
    assert.equal(draft.calls[0].signal.aborted, true);
    await draft.tick();
    resolveFirst(ok({suggestions: [guide]}));
    await old;
    assert.equal(draft.output.textContent, 'No matches');
    assert.equal(draft.output.children.length, 0);
    draft.type('Submit');
    draft.submit();
    await draft.tick();
    assert.equal(draft.calls.length, 2);
    assert.equal(draft.output.hidden, true);
});

test('the suggestion limit leaves room for sending tickets even on request errors', async () => {
    const draft = setup(() => ({ok: false}));
    for (let i = 1; i <= 9; i++) {
        draft.type('Expenses ' + i);
        await draft.tick();
    }
    assert.equal(draft.calls.length, 6);
    assert.equal(draft.output.textContent, 'Unavailable');
    assert.equal(draft.form.elements.body.value, 'Private details');
});

test('assistant links the public source and forwards a guide reference only for the next turn', async () => {
    let turn = 0;
    const chat = setup(() => ok(++turn === 1 ? {text: 'Guide', guide} : {text: 'No match'}), true);
    await chat.submit();
    assert.equal(chat.calls[0].body.get('surface'), 'web');
    assert.equal(chat.output.children.at(-1).children.at(-1).href, 'https://unit.invalid' + guide.url);
    chat.form.elements.body.value = 'What next?';
    await chat.submit();
    assert.equal(chat.calls[1].body.get('previous_guide'), 'app:expense_review');
    chat.form.elements.body.value = 'Other question';
    await chat.submit();
    assert.equal(chat.calls[2].body.has('previous_guide'), false);
});
