/** Real Chromium two-client browser SSO check against the private DEV fixture. */
import { spawn, execFileSync } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { createServer } from 'node:http';
import { lookup } from 'node:dns/promises';
import { mkdtemp, readFile, realpath, rm } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

const keycloak = 'http://127.0.0.1:18791';
const oidc = keycloak + '/realms/clubunio-finance-dev/protocol/openid-connect';
const callback = 'http://127.0.0.1:18792/callback';
const clients = ['clubunio-finance-dev-cookie-app', 'clubunio-finance-dev-cookie-erp'];
const username = 'finance-dev-qa@example.invalid';

async function retry(test, message, attempts = 100) {
    for (let attempt = 0; attempt < attempts; attempt++) {
        const result = await test();
        if (result) return result;
        await delay(200);
    }
    throw new Error(message);
}

async function post(url, form, cookieHeaders = {}) {
    const response = await fetch(url, { method: 'POST', redirect: 'error', headers: cookieHeaders,
        body: new URLSearchParams(form) });
    if (!response.ok) throw new Error(`Identity fixture returned HTTP ${response.status}`);
    return response.json();
}

class Cdp {
    #next = 0;
    #pending = new Map();

    constructor(url) {
        this.socket = new WebSocket(url);
        this.socket.addEventListener('message', event => {
            const message = JSON.parse(event.data);
            const handler = this.#pending.get(message.id);
            if (!handler) return;
            this.#pending.delete(message.id);
            if (message.error) handler.reject(new Error('Chromium command failed'));
            else handler.resolve(message.result);
        });
    }

    request(method, params = {}) {
        const id = ++this.#next;
        const result = new Promise((resolve, reject) => this.#pending.set(id, { resolve, reject }));
        this.socket.send(JSON.stringify({ id, method, params }));
        return result;
    }

    async js(expression) {
        const result = await this.request('Runtime.evaluate', { expression, returnByValue: true });
        if (result.exceptionDetails) throw new Error('Browser evaluation failed');
        return result.result.value;
    }
}

async function main() {
    const chrome = process.argv[2];
    if (!chrome || !(await lookup('localhost')).address) throw new Error('Chromium executable is required');
    const password = process.env.CLUBUNIO_FINANCE_DEV_QA_PASSWORD;
    if (!password || !/^[a-f0-9]{64}$/.test(password)) throw new Error('Missing isolated DEV browser credential');
    const check = await fetch(oidc.replace('/protocol/openid-connect', '/.well-known/openid-configuration'));
    if (!check.ok) throw new Error('Isolated loopback Keycloak is unavailable');
    const metadata = await check.json();
    if (metadata.authorization_endpoint !== oidc + '/auth') throw new Error('Unexpected identity fixture');

    const callbacks = [];
    const server = createServer((request, response) => {
        const address = new URL(request.url, callback);
        if (address.pathname === '/callback') callbacks.push(address.searchParams);
        response.writeHead(200, { 'Content-Type': 'text/plain', 'Cache-Control': 'no-store' });
        response.end('DEV SSO callback captured.');
    });
    const profile = await mkdtemp(path.join(os.tmpdir(), 'clubunio-chromium-sso-'));
    const browser = spawn(chrome, [
        '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
        '--disable-background-networking', '--test-third-party-cookie-phaseout',
        '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank',
    ], { stdio: 'ignore', windowsHide: true });
    try {
        server.listen(18792, '127.0.0.1');
        await once(server, 'listening');
        const devtools = await retry(async () => {
            try {
                const raw = await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8');
                return Number(raw.split('\n')[0]);
            } catch (error) {
                if (error.code !== 'ENOENT') throw error;
                return null;
            }
        }, 'Chromium did not start');
        const targets = await (await fetch(`http://127.0.0.1:${devtools}/json/list`)).json();
        const tab = targets.find(target => target.type === 'page');
        if (!tab?.webSocketDebuggerUrl) throw new Error('Missing Chromium test tab');
        const cdp = new Cdp(tab.webSocketDebuggerUrl);
        await once(cdp.socket, 'open');
        const subjects = [];
        try {
            for (const [index, client] of clients.entries()) {
                const state = randomBytes(24).toString('base64url');
                const verifier = randomBytes(48).toString('base64url');
                const query = new URLSearchParams({
                    client_id: client, redirect_uri: callback, scope: 'openid', response_type: 'code', state,
                    code_challenge: createHash('sha256').update(verifier).digest('base64url'),
                    code_challenge_method: 'S256',
                });
                if (index > 0) query.set('prompt', 'none');
                await cdp.request('Page.navigate', { url: oidc + '/auth?' + query });
                if (index === 0) {
                    await retry(() => cdp.js(
                        `location.origin === ${JSON.stringify(keycloak)} && Boolean(document.getElementById('kc-form-login'))`,
                    ), 'Keycloak login form did not open');
                    await cdp.js(`(() => {
                        if (location.origin !== ${JSON.stringify(keycloak)}) return false;
                        document.getElementById('username').value = ${JSON.stringify(username)};
                        document.getElementById('password').value = ${JSON.stringify(password)};
                        document.getElementById('kc-form-login').requestSubmit();
                        return true;
                    })()`);
                }
                const code = await retry(() => callbacks.find(value => value.get('state') === state),
                    'Expected browser callback was not delivered');
                if (code.has('error') || !code.get('code')) throw new Error('Expected a Keycloak authorization code');
                const token = await post(oidc + '/token', {
                    client_id: client, redirect_uri: callback, grant_type: 'authorization_code',
                    code_verifier: verifier, code: code.get('code'),
                });
                const identity = await fetch(oidc + '/userinfo', {
                    headers: { Authorization: 'Bearer ' + token.access_token }, redirect: 'error',
                });
                if (!identity.ok) throw new Error('Could not verify the Keycloak user identity');
                subjects.push((await identity.json()).sub);
            }
            if (!subjects[0] || subjects[0] !== subjects[1]) throw new Error('SSO subject mismatch');
            console.log('Real Chromium: two Keycloak clients, same verified subject, one interactive login.');
        } finally {
            cdp.socket.close();
        }
    } finally {
        server.close();
        browser.kill();
        // Restrict recursive cleanup to the mkdtemp path we created.
        const canonical = await realpath(profile);
        const parent = await realpath(os.tmpdir());
        if (path.dirname(canonical) === parent && path.basename(canonical).startsWith('clubunio-chromium-sso-')) {
            await rm(canonical, { recursive: true, force: true, maxRetries: 5, retryDelay: 250 });
        }
    }
}

await main();
