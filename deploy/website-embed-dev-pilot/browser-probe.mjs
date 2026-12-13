import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { setTimeout as sleep } from 'node:timers/promises';

const [chrome, fixtures] = process.argv.slice(2);
assert(chrome && fixtures, 'Use: node browser-probe.mjs CHROME CMS_RENDERED_FIXTURES');
const profile = await mkdtemp(path.join(os.tmpdir(), 'clubunio-cms-browser-'));
const browser = spawn(chrome, [
    '--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`,
    '--no-first-run', '--no-default-browser-check', '--disable-background-networking', 'about:blank',
], { stdio: 'ignore', windowsHide: true });
const commands = new Map();
const observers = new Set();
let requestId = 0;
let socket;

async function poll(operation, label) {
    const deadline = Date.now() + 20_000;
    do {
        const result = await operation();
        if (result) return result;
        await sleep(100);
    } while (Date.now() < deadline);
    throw new Error(`Timed out: ${label}`);
}

function send(method, params = {}, sessionId) {
    const id = ++requestId;
    return new Promise((resolve, reject) => {
        const timeout = setTimeout(() => {
            commands.delete(id);
            reject(new Error(`Chrome DevTools command timed out: ${method}`));
        }, 10_000);
        commands.set(id, (message) => {
            clearTimeout(timeout);
            if (message.error) reject(new Error(`${method}: ${message.error.message}`));
            else resolve(message.result);
        });
        socket.send(JSON.stringify({ id, method, params, sessionId }));
    });
}

const origins = { allowed: 'https://cms-pilot.test', blocked: 'https://cms-unapproved.test' };

async function verifyFrame(cms, marker, width, allowed = true) {
    const source = await readFile(path.join(fixtures, `${cms}.html`), 'utf8');
    const frameUrl = source.match(/<iframe[^>]* src="(https:\/\/dev\.clubunio\.ch\/api\/v1\/website-embeds\/[a-f0-9]{32}\/(?:de|en))"/u)?.[1];
    assert(frameUrl, `${cms} did not render the real DEV iframe`);
    const origin = allowed ? origins.allowed : origins.blocked;
    const wrapperUrl = `${origin}/${cms}`;
    const wrapper = `<!doctype html><meta charset="UTF-8"><title>${cms}</title><style>body{margin:0}</style>${source}`;
    const { targetId } = await send('Target.createTarget', { url: 'about:blank' });
    const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
    let failure;
    let blockedByCsp = false;
    const attachedFrames = new Set();
    const observe = (message) => {
        if (message.sessionId !== sessionId) return;
        if (message.method === 'Target.attachedToTarget' && message.params.targetInfo.type === 'iframe') {
            attachedFrames.add(message.params.sessionId);
        }
        if (message.method === 'Log.entryAdded' && /frame-ancestors/.test(message.params.entry.text)) {
            blockedByCsp = true;
        }
        if (message.method !== 'Fetch.requestPaused') return;
        const { requestId, request } = message.params;
        const response = request.url === wrapperUrl
            ? send('Fetch.fulfillRequest', {
                requestId, responseCode: 200,
                responseHeaders: [{ name: 'Content-Type', value: 'text/html; charset=utf-8' }],
                body: Buffer.from(wrapper).toString('base64'),
            }, sessionId)
            : send('Fetch.failRequest', { requestId, errorReason: 'BlockedByClient' }, sessionId);
        response.catch((error) => { failure = error; });
    };
    observers.add(observe);
    try {
        await send('Page.enable', {}, sessionId);
        await send('Log.enable', {}, sessionId);
        await send('Target.setAutoAttach', { autoAttach: true, waitForDebuggerOnStart: false, flatten: true }, sessionId);
        await send('Fetch.enable', { patterns: [{ urlPattern: `${origin}/*` }] }, sessionId);
        await send('Emulation.setDeviceMetricsOverride', { width, height: 850, deviceScaleFactor: 1, mobile: false }, sessionId);
        await send('Page.navigate', { url: wrapperUrl }, sessionId);
        await poll(async () => {
            if (failure) throw failure;
            if (!allowed) return blockedByCsp;
            if (blockedByCsp) throw new Error(`${cms} was unexpectedly blocked by frame-ancestors`);
            for (const child of attachedFrames) {
                const { result } = await send('Runtime.evaluate', {
                    expression: '({url:location.href,text:document.body?.innerText,width:innerWidth,scroll:document.documentElement?.scrollWidth})',
                    returnByValue: true,
                }, child).catch(() => ({ result: {} }));
                if (result.value?.url === frameUrl && result.value.text?.includes(marker)) {
                    assert(result.value.scroll <= result.value.width, `${cms} iframe has horizontal overflow`);
                    return true;
                }
            }
            return false;
        }, `${cms} ${allowed ? 'rendered iframe' : 'CSP denial'}`);
        console.log(`${cms}, ${width}px: ${allowed ? 'live DEV iframe rendered' : 'unapproved frame blocked by CSP'}`);
    } finally {
        observers.delete(observe);
        await send('Target.closeTarget', { targetId });
    }
}

try {
    const port = await poll(async () => (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')
        .catch(() => '')).split('\n')[0], 'Chrome DevTools startup');
    const version = await (await fetch(`http://127.0.0.1:${port}/json/version`)).json();
    socket = new WebSocket(version.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        socket.addEventListener('open', resolve, { once: true });
        socket.addEventListener('error', reject, { once: true });
    });
    socket.addEventListener('message', ({ data }) => {
        const message = JSON.parse(data);
        if (message.id !== undefined) {
            commands.get(message.id)?.(message);
            commands.delete(message.id);
        } else {
            for (const observer of observers) observer(message);
        }
    });
    await verifyFrame('wordpress', 'Nina Muster', 390);
    await verifyFrame('joomla', 'Präsidium', 680);
    await verifyFrame('typo3', '3:1', 390);
    await verifyFrame('wordpress', 'Nina Muster', 680, false);
} finally {
    socket?.close();
    browser.kill();
    await sleep(250);
    if (path.dirname(path.resolve(profile)) === path.resolve(os.tmpdir()) && path.basename(profile).startsWith('clubunio-cms-browser-')) {
        await rm(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 250 }).catch(() => {});
    }
}
