import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { runInNewContext } from 'node:vm';
import { fileURLToPath } from 'node:url';
import { build, transform } from 'esbuild';

const helperSource = await readFile(new URL('../../public/js/clubunio-payment-routing.js', import.meta.url), 'utf8');
const helperCode = (await transform(helperSource, { format: 'cjs', target: 'node22' })).code;
const reactSource = await readFile(new URL('../../resources/js/platform-app.jsx', import.meta.url), 'utf8');
// Expose the actual internal component in this isolated harness, without adding a public export.
const reactCode = (await build({ stdin: { contents: reactSource + '\nexport { Application };',
    loader: 'jsx', resolveDir: fileURLToPath(new URL('../../resources/js/', import.meta.url)) },
    bundle: true, write: false, format: 'cjs', target: 'node22',
    external: ['react', 'react-dom', 'react-dom/client', './platform-monitoring.jsx'],
})).outputFiles[0].text;

class FakeHTMLFormElement {}

function paymentForm(modeValue = 'enabled', selectedConnection = '12', marker = true) {
    const form = Object.assign(new FakeHTMLFormElement(), {
        hasAttribute: name => marker && name === 'data-payment-routing-form',
        querySelector: () => null, method: 'post', action: 'https://dev.example/platform/tenants/10/integrations/payment-routing',
    });
    const mode = { name: 'online_mode', value: modeValue, form };
    const connection = { name: 'connection_id', value: selectedConnection, disabled: false, required: false, form };
    const fields = { online_mode: mode, connection_id: connection, purpose: { name: 'purpose', value: 'general_invoice' } };
    form.fields = fields;
    form.elements = { namedItem: name => fields[name] ?? null };
    return { form, mode, connection, fields };
}

function documentHarness(forms = [], reactBoot = false) {
    const listeners = new Map();
    const document = {
        forms, listeners, listenerCount: 0, title: '', documentElement: { lang: '' }, body: { className: '' },
        querySelectorAll: selector => selector === '[data-payment-routing-form]' ? document.forms : [],
        querySelector: () => null,
        getElementById: id => reactBoot && id === 'cu-platform-boot' ? {} : null,
        addEventListener: (type, callback) => { document.listenerCount++; listeners.set(type, callback); },
    };
    return document;
}

function helperHarness(document) {
    const module = { exports: {} };
    runInNewContext(helperCode, { module, exports: module.exports, document });
    return module.exports;
}

for (const mode of ['disabled', 'inherit']) {
    test(`native ${mode}: changing an enabled rule clears and omits its prior connection`, () => {
        const fields = paymentForm();
        const document = documentHarness([fields.form]);
        helperHarness(document);
        assert.equal(fields.connection.value, '12');
        assert.equal(fields.connection.required, true);
        fields.mode.value = mode;
        document.listeners.get('change')({ target: fields.mode });
        assert.equal(fields.connection.value, '');
        assert.equal(fields.connection.disabled, true);
        assert.equal(fields.connection.required, false);
    });
}

test('returning to enabled requires a new connection selection rather than restoring an old provider', () => {
    const fields = paymentForm('disabled', '12');
    const document = documentHarness([fields.form]);
    helperHarness(document);
    assert.equal(fields.connection.value, '');
    fields.mode.value = 'enabled';
    document.listeners.get('change')({ target: fields.mode });
    assert.equal(fields.connection.value, '');
    assert.equal(fields.connection.disabled, false);
    assert.equal(fields.connection.required, true);
});

test('native delegation also handles a later form and leaves other forms and inputs unchanged', () => {
    const document = documentHarness();
    const helper = helperHarness(document);
    const late = paymentForm('inherit', '23');
    document.forms = [late.form];
    helper.initializePaymentRoutingForms(document);
    assert.equal(late.connection.value, '');
    const unrelated = paymentForm('disabled', '45', false);
    document.listeners.get('change')({ target: unrelated.mode });
    assert.equal(unrelated.connection.value, '45');
    assert.equal(unrelated.connection.disabled, false);
    late.connection.value = '67';
    document.listeners.get('change')({ target: late.connection });
    assert.equal(late.connection.value, '67');
});

test('native fallback registers one change listener when both the owner bundle and page module initialize it', () => {
    const document = documentHarness([paymentForm('disabled').form]);
    helperHarness(document);
    helperHarness(document);
    assert.equal(document.listenerCount, 1);
});

function reactHarness(initial, document) {
    let cursor = 0;
    const state = [], effects = [], requests = [];
    const React = {
        createContext: () => ({ Provider: 'WorkspaceProvider' }),
        useContext: () => ({}),
        useRef: value => ({ current: value }),
        useState: value => {
            const index = cursor++;
            if (!(index in state)) state[index] = value;
            return [state[index], next => { state[index] = next; }];
        },
        useEffect: (callback, dependencies) => effects.push({ callback, dependencies }),
        createElement: (type, props, ...children) => ({ type, props: { ...props, children } }),
    };
    const module = { exports: {} };
    runInNewContext(reactCode, {
        module, exports: module.exports, document, location: { hash: '', href: initial.url, origin: new URL(initial.url).origin },
        matchMedia: () => ({ matches: false }),
        URL, AbortController, HTMLDialogElement: class {}, HTMLDetailsElement: class {}, HTMLFormElement: FakeHTMLFormElement,
        FormData: class {
            constructor(form) { this.entries = Object.values(form.fields).filter(field => !field.disabled).map(field => [field.name, field.value]); }
            append(name, value) { this.entries.push([name, value]); }
            *[Symbol.iterator]() { yield* this.entries; }
        },
        fetch: async (url, options) => {
            requests.push({ url, options });
            return { ok: false, headers: { get: () => 'application/json' }, json: async () => ({ errors: { fixture: ['Synthetic response'] } }) };
        },
        require: name => name === 'react' ? React : name === 'react-dom' ? { flushSync: action => action() }
            : name === 'react-dom/client' ? { createRoot() {} } : {},
    });
    return {
        requests,
        render(page = initial) {
            state[0] = page;
            cursor = 0;
            effects.length = 0;
            const tree = module.exports.Application({ initial });
            const root = tree.props.children[0];
            const pageEffect = effects.find(effect => effect.dependencies?.length === 1 && effect.dependencies[0] === page);
            assert.ok(pageEffect, 'the current React page has an initialization effect');
            pageEffect.callback();
            return root;
        },
    };
}

test('React initializes routing forms after initial render and a later page navigation', () => {
    const initial = { url: 'https://dev.example/platform/tenants/10', title: 'Club', locale: 'en', body_class: '', styles: [], tree: [] };
    const document = documentHarness([], true);
    const app = reactHarness(initial, document);
    app.render();
    assert.equal(document.listeners.size, 0, 'the React page does not install a second native change listener');
    const fields = paymentForm('disabled', '34');
    document.forms = [fields.form];
    app.render({ ...initial, url: initial.url + '/integrations' });
    assert.equal(fields.connection.value, '');
    assert.equal(fields.connection.disabled, true);
    assert.equal(fields.connection.required, false);
});

for (const mode of ['disabled', 'inherit']) {
    test(`React delegates enabled → ${mode} → enabled changes to the shared form behavior`, async () => {
        const initial = { url: 'https://dev.example/platform/tenants/10/integrations', title: 'Integrations', locale: 'de', body_class: '', styles: [], tree: [] };
        const fields = paymentForm();
        const document = documentHarness([fields.form], true);
        const app = reactHarness(initial, document);
        const root = app.render();
        assert.equal(fields.connection.value, '12');
        assert.equal(fields.connection.required, true);
        fields.mode.value = mode;
        root.props.onChange({ target: fields.mode });
        assert.equal(fields.connection.value, '');
        assert.equal(fields.connection.disabled, true);
        root.props.onSubmit({ target: fields.form, nativeEvent: {}, preventDefault() {} });
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(app.requests.length, 1);
        const payload = Object.fromEntries(app.requests[0].options.body);
        assert.equal(payload.online_mode, mode);
        assert.equal(payload.purpose, 'general_invoice');
        assert.equal('connection_id' in payload, false, 'the React submit handler does not send the prior provider');
        fields.mode.value = 'enabled';
        root.props.onChange({ target: fields.mode });
        assert.equal(fields.connection.value, '');
        assert.equal(fields.connection.disabled, false);
        assert.equal(fields.connection.required, true);
    });
}
