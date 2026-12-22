const assert = require('node:assert/strict');
const { readFile } = require('node:fs/promises');
const path = require('node:path');
const { test } = require('node:test');

const root = path.resolve(__dirname, '../..');
const manifest = require('../../public/js/react-ui/manifest.json');
const dates = ['2026-12-21', '2026-12-22', '2026-12-23'];
const data = {
    mode: 'week', date: dates[0], canManage: true, canRequest: true,
    fields: [{ id: 11, name: 'Testplatz', available: true }], sources: { training: 'Training' },
    statuses: { approved: 'Genehmigt' },
    text: { bookings: 'Belegungen', pending: 'Offen', conflicts: 'Konflikte', open: ':title', slot: ':field :date :time', schedule: 'Zeitraster', list: 'Liste', scroll: 'Kalender' },
    days: dates.map((date, i) => ({
        date, label: date, events: i === 0 ? [{
            key: 'training-test', title: 'Testtraining', field_id: 11, date,
            source: 'training', status: 'approved', editable: true, minute: 600, until: 690,
            time_label: '10:00–11:30', conflicts: 0,
        }] : [],
    })),
};

async function browserPage(width, run) {
    const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome' });
    try {
        const page = await browser.newPage({ viewport: { width, height: 850 } });
        await page.route('http://clubunio-fixture.test/**', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/help') {
                return route.fulfill({ contentType: 'text/html', body: '<h1>Testhilfe</h1>' });
            }
            if (url.pathname === '/') {
                return route.fulfill({ contentType: 'text/html', body: `<!doctype html><meta charset="utf-8">
<link rel="stylesheet" href="/css/clubunio-facility-planner.css">
<style>*{box-sizing:border-box}body{margin:28px;font-family:system-ui}.fixture-button{position:fixed;bottom:24px;right:24px}</style>
<section class="pitch-modern" wire:id="fixture"><div data-cu-facility-planner><div data-cu-facility-canvas></div></div></section>
<button class="fixture-button" onclick="window.actionClicked=true">Speichern</button>
<script>window.calls=[];window.Livewire={find:()=>({$call:(...args)=>{calls.push(args);return Promise.resolve()}})};
document.querySelector('[data-cu-facility-planner]').dataset.props=JSON.stringify(${JSON.stringify(data)});</script>
<script type="module" src="/${manifest.facility}"></script>
<script src="/js/clubunio-help-widget.js" data-support-label="Hilfe &amp; Support" data-support-url="/help" data-close-label="Schliessen"></script>` });
            }
            if (!/^\/(css|js)\/[a-zA-Z0-9_./-]+\.(css|js)$/.test(url.pathname)) return route.abort();
            return route.fulfill({
                contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: await readFile(path.join(root, 'public', url.pathname)),
            });
        });
        await page.goto('http://clubunio-fixture.test/');
        await run(page);
    } finally {
        await browser.close();
    }
}

test('drag previews the target day and time, and sends that proposal on release', async () => {
    await browserPage(1200, async page => {
        const entry = page.getByRole('button', { name: /10:00.*Testtraining/ });
        const day = page.locator('[data-cu-drop-date="2026-12-22"]');
        await entry.waitFor();
        const from = await entry.boundingBox();
        const to = await day.boundingBox();
        const x = to.x + to.width / 2;
        const y = to.y + 720 * (100 / 60) + 10;
        await page.mouse.move(from.x + 22, from.y + 23);
        await page.mouse.down();
        await page.mouse.move(x, y, { steps: 12 });
        const preview = day.locator('.cu-facility-drag-preview');
        const geometry = await preview.boundingBox({ timeout: 3000 });
        assert.ok(geometry && geometry.y <= y && geometry.y + geometry.height > y);
        assert.match(await preview.innerText(), /12:00.*13:30/s);
        await page.mouse.up();
        assert.deepEqual(await page.evaluate(() => window.calls), [['proposeMove', 'training-test', 11, dates[1], '12:00']]);
        assert.equal(await preview.count(), 0);
        await page.mouse.move(from.x + 22, from.y + 23);
        await page.mouse.down();
        await page.mouse.move(x, y, { steps: 6 });
        await preview.waitFor();
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.deepEqual(await page.evaluate(() => window.calls), [['proposeMove', 'training-test', 11, dates[1], '12:00']]);
    });
});

test('help is an icon on the right, leaves bottom actions clickable and opens the side panel', async () => {
    for (const width of [1200, 390]) {
        await browserPage(width, async page => {
            const help = page.getByRole('link', { name: 'Hilfe & Support' });
            await help.waitFor();
            const placement = await help.boundingBox();
            assert.ok(placement.width <= 48 && placement.x + placement.width >= width - 16);
            assert.equal((await help.innerText()).trim(), '?');
            await page.getByRole('button', { name: 'Speichern' }).click({ timeout: 3000 });
            assert.equal(await page.evaluate(() => window.actionClicked), true);
            await help.click();
            await page.getByRole('dialog', { name: 'Hilfe & Support' }).waitFor();
            await page.frameLocator('iframe').getByRole('heading', { name: 'Testhilfe' }).waitFor();
            await page.getByRole('button', { name: 'Schliessen' }).click();
            assert.equal(await help.evaluate(el => el === document.activeElement), true);
            await page.locator('.fixture-button').evaluate(el => el.classList.add('fi-modal-open'));
            await help.waitFor({ state: 'hidden' });
        });
    }
});
