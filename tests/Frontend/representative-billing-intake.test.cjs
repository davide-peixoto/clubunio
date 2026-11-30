const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync, existsSync } = require('node:fs');
const { resolve, join } = require('node:path');
const { homedir } = require('node:os');
const registerCases = require('./representative-billing-cases.cjs');
const scripts = Object.fromEntries(['clubunio-representatives.js', 'clubunio-registration.js']
    .map(file => [file, readFileSync(resolve(__dirname, '../../public/js', file), 'utf8')]));

// Overrides point at existing installations, never install or change repository dependencies.
// PowerShell: $env:JSDOM_MODULE='C:/path/to/node_modules/jsdom'; node --test <this file>
let JSDOM;
let domError;
try { ({ JSDOM } = require(process.env.JSDOM_MODULE || 'jsdom')); }
catch (error) { domError = error; }

if (JSDOM) {
    registerCases({ test, assert, scripts,
        createDOM: html => new JSDOM(html, { runScripts: 'outside-only', url: 'https://fixture.example.invalid/' }) });
} else {
    test('representative billing: bundled browser fallback', async t => {
        t.diagnostic(`jsdom unavailable (${domError.code}); using existing Playwright, no installation.`);
        const modulePath = process.env.PLAYWRIGHT_MODULE || join(homedir(),
            '.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
        let chromium;
        try { ({ chromium } = require(modulePath)); }
        catch (error) { throw new Error('Set JSDOM_MODULE to a complete jsdom installation or PLAYWRIGHT_MODULE to existing Playwright.', { cause: error }); }
        const edge = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
        const browser = await chromium.launch({ headless: true,
            ...(process.env.TEST_BROWSER_EXECUTABLE ? { executablePath: process.env.TEST_BROWSER_EXECUTABLE }
                : existsSync(edge) ? { executablePath: edge } : {}),
            args: ['--disable-background-networking', '--disable-component-update', '--no-first-run'] });
        try {
            const page = await browser.newPage();
            await page.route('**/*', route => route.abort());
            const results = await page.evaluate(({ source, scripts }) => {
                const results = [];
                const fail = message => { throw new Error(message); };
                const assert = {
                    equal: (a, b) => { if (a !== b) fail(`${JSON.stringify(a)} !== ${JSON.stringify(b)}`); },
                    notEqual: (a, b) => { if (a === b) fail('Values unexpectedly equal'); },
                    deepEqual: (a, b) => { if (JSON.stringify(a) !== JSON.stringify(b)) fail(`${JSON.stringify(a)} != ${JSON.stringify(b)}`); },
                    match: (value, pattern) => { if (!pattern.test(value)) fail(`Unexpected format: ${value}`); },
                };
                const createDOM = html => {
                    const iframe = document.createElement('iframe');
                    document.body.append(iframe);
                    const window = iframe.contentWindow;
                    window.document.open();
                    window.document.write(html);
                    window.document.close();
                    window.close = () => iframe.remove();
                    return { window };
                };
                const register = (0, eval)(`(${source})`);
                register({ scripts, assert, createDOM, test: (name, fn) => {
                    try { fn(); results.push({ name }); }
                    catch (error) { results.push({ name, error: error.stack || error.message }); }
                } });
                return results;
            }, { source: registerCases.toString(), scripts });
            for (const result of results) await t.test(result.name, () => assert.equal(result.error, undefined, result.error));
        } finally { await browser.close(); }
    });
}
