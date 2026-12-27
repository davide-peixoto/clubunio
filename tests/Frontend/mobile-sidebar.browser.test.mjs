// Offline Filament shell with the shipped styles and native Chromium touch input.
import {after, before, test} from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {pathToFileURL} from 'node:url';

const asset = file => readFile(new URL('../../public/' + file, import.meta.url), 'utf8');
const styles = await Promise.all(['filament/filament/app', 'svs', 'clubunio-navigation',
    'clubunio-backend-theme', 'clubunio-react-navigation'].map(name => asset('css/' + name + '.css')));
const manifest = JSON.parse(await asset('js/react-ui/manifest.json'));
let browser;
before(async () => {
    const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    browser = await chromium.launch({channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
});
after(async () => { await browser?.close(); });

async function swipe(session, x, from, to) {
    const touch = (type, y) => session.send('Input.dispatchTouchEvent', {
        type, touchPoints: y === undefined ? [] : [{x, y}],
    });
    await touch('touchStart', from);
    for (let step = 1; step <= 10; step++) await touch('touchMove', from + (to - from) * step / 10);
    await touch('touchEnd');
}

for (const [mode, width, height] of [['native', 320, 568], ['module', 390, 700], ['legacy', 844, 390]]) {
    test(`mobile sidebar keeps swipes inside the menu (${mode}, ${width}px)`, async t => {
        const page = await browser.newPage({viewport: {width, height}, isMobile: true, hasTouch: true});
        t.after(() => page.close());
        await page.route('**/*', route => route.abort());
        const session = await page.context().newCDPSession(page);
        const items = Array.from({length: 36}, (_, i) => `
            <li class="fi-sidebar-item ${i === 0 ? 'fi-active' : ''}">
                <div class="cu-submenu-row">
                    <a class="fi-sidebar-item-btn" href="#item-${i}">
                        <svg class="fi-icon" width="20" height="20"></svg>
                        <span class="fi-sidebar-item-label">Item ${i}</span>
                    </a>
                    <button class="cu-submenu-toggle" type="button">+</button>
                </div>
            </li>`).join('');
        await page.setContent(`<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
            <style>${(mode === 'native' ? styles.slice(0, -1) : styles).join('\n')}</style>
            <body class="fi-body fi-body-has-topbar fi-body-has-navigation">
            <div class="fi-layout"><div class="fi-sidebar-close-overlay"></div><div>
                <div class="fi-sidebar fi-main-sidebar fi-sidebar-open">
                    <div class="fi-sidebar-header-ctn"><header class="fi-sidebar-header"></header></div>
                    <nav class="fi-sidebar-nav"><div data-cu-navigation></div>
                        <ul class="fi-sidebar-nav-groups"><li class="fi-sidebar-group">
                            <ul class="fi-sidebar-group-items">${items}</ul>
                        </li></ul>
                    </nav>
                </div>
            </div><main class="fi-main-ctn" style="height:4000px"></main></div>`);
        await page.addScriptTag({content: await asset('js/clubunio-navigation.js')});
        if (mode === 'module') {
            for (const file of [manifest.navigation, ...manifest.preloads.navigation]) {
                await page.route('https://test.invalid/' + file, async route =>
                    route.fulfill({contentType: 'text/javascript', headers: {'Access-Control-Allow-Origin': '*'}, body: await asset(file)}));
            }
            await page.addScriptTag({type: 'module', url: 'https://test.invalid/' + manifest.navigation});
        } else if (mode === 'legacy') {
            await page.addScriptTag({content: await asset('js/clubunio-react-navigation.js')});
        }

        const nav = page.locator('.fi-sidebar-nav');
        const lower = Math.round(height * .8), upper = Math.round(height * .42);
        const first = nav.locator('.fi-sidebar-item-btn').first();
        if (mode !== 'native') {
            assert.equal(await page.locator('.cu-nav-orbit').count(), 1);
            assert.equal(await page.locator('.cu-nav-orbit').isVisible(), false);
            assert.notEqual(await first.evaluate(el => getComputedStyle(el).backgroundColor), 'rgba(0, 0, 0, 0)');
        }
        await swipe(session, 100, lower, upper);
        await page.waitForFunction(() => document.querySelector('.fi-sidebar-nav').scrollTop > 80);
        assert.equal(await page.locator('.cu-orbit-target').count(), 0);
        assert.equal(await page.evaluate(() => location.hash), '');
        assert.equal(await page.evaluate(() => scrollY), 0);
        await nav.evaluate(el => el.scrollTop = el.scrollHeight);
        await swipe(session, 100, lower, upper);
        await swipe(session, width - 20, lower, upper);
        assert.equal(await page.evaluate(() => scrollY), 0, 'the page behind the menu moved at the lower edge');
        await swipe(session, 100, upper, lower);
        await page.waitForFunction(() => {
            const el = document.querySelector('.fi-sidebar-nav');
            return el.scrollTop < el.scrollHeight - el.clientHeight - 80;
        });
        await nav.evaluate(el => {
            el.scrollTop = 0;
            el.addEventListener('click', event => {
                event.preventDefault();
                el.dataset.tapped = event.target.closest('a,button').tagName;
            });
        });
        await nav.locator('.cu-submenu-toggle').first().tap();
        assert.equal(await nav.getAttribute('data-tapped'), 'BUTTON');
        await first.tap();
        assert.equal(await nav.getAttribute('data-tapped'), 'A');
        if (mode === 'module') {
            await page.setViewportSize({width: 1280, height: 800});
            await page.locator('.cu-orbit-target').waitFor();
            assert.equal(await page.locator('.cu-nav-orbit').isVisible(), true);
            assert.notEqual(await page.evaluate(() => getComputedStyle(document.documentElement).overflowY), 'hidden');
            await page.setViewportSize({width, height});
            await page.locator('.cu-orbit-target').waitFor({state: 'detached'});
        }
        await page.locator('.fi-sidebar').evaluate(el => el.classList.remove('fi-sidebar-open'));
        await page.locator('.fi-sidebar-close-overlay').evaluate(el => el.remove());
        await swipe(session, width - 20, lower, upper);
        await page.waitForFunction(() => scrollY > 80);
    });
}
