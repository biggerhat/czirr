/**
 * Browser smoke tests: the few flows that must never break, driven through the real UI at phone width.
 *
 *   AUDIT_URL=http://127.0.0.1:8000 AUDIT_EMAIL=you@example.com AUDIT_PASSWORD=secret npm run test:e2e
 *
 * Same prerequisites as `npm run audit:ui` (running app, a login, Chromium or CHROMIUM_PATH).
 * These tests CREATE data (a pet named "Smoke …"), so point them at a dev or throwaway database.
 */
import assert from 'node:assert/strict';
import { after, before, describe, test } from 'node:test';
import { chromium } from 'playwright-core';

const BASE = process.env.AUDIT_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.AUDIT_EMAIL ?? 'test@example.com';
const PASSWORD = process.env.AUDIT_PASSWORD ?? 'password';

let browser;
let page;

before(async () => {
    browser = await chromium.launch({
        executablePath: process.env.CHROMIUM_PATH || undefined,
        args: ['--no-sandbox'],
    });
    const ctx = await browser.newContext({
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
    });
    page = await ctx.newPage();
    page.setDefaultTimeout(15_000);
});

after(async () => {
    await browser?.close();
});

describe('smoke', () => {
    test('signing in lands inside the app', async () => {
        await page.goto(`${BASE}/login`);
        await page.fill('input[name=email]', EMAIL);
        await page.fill('input[name=password]', PASSWORD);
        await Promise.all([
            page.waitForURL((u) => !u.pathname.includes('login')),
            page.click('button[type=submit]'),
        ]);
        assert.ok(!new URL(page.url()).pathname.includes('login'));
    });

    test('the dashboard shows Heads up before the setup checklist', async () => {
        await page.goto(`${BASE}/dashboard`, { waitUntil: 'networkidle' });
        assert.equal(await page.locator('h1').count(), 1);
        const headings = await page.locator('main h2').allTextContents();
        const headsUp = headings.indexOf('Heads up');
        const setup = headings.indexOf('Get set up');
        if (headsUp !== -1 && setup !== -1) assert.ok(headsUp < setup);
    });

    test('the chores page offers a labelled Add chore button on a phone', async () => {
        await page.goto(`${BASE}/chores`, { waitUntil: 'networkidle' });
        const add = page.getByRole('button', { name: /add chore/i }).first();
        await add.waitFor();
        assert.ok(await add.isVisible());
        assert.match((await add.innerText()).toLowerCase(), /add chore/);
    });

    test('add a pet, log a meal, and see it in the activity list', async () => {
        const name = `Smoke ${Date.now()}`;
        await page.goto(`${BASE}/pets`, { waitUntil: 'networkidle' });
        await page
            .getByRole('button', { name: /add a pet/i })
            .first()
            .click();
        await page.fill('#pt-name', name);
        await Promise.all([
            page.waitForURL(/\/pets\/\d+$/),
            page.getByRole('button', { name: /^add pet$/i }).click(),
        ]);
        await page.getByRole('heading', { level: 1, name }).waitFor();

        await page.getByRole('button', { name: /^Fed/ }).first().click();
        await page.getByText('Fed logged').first().waitFor();
        await page
            .locator('ul li', { hasText: 'Fed' })
            .filter({ hasText: /just now|min ago/ })
            .first()
            .waitFor();

        // Clean up so repeated runs don't pile up pets.
        await page.getByRole('tab', { name: 'About' }).click();
        await page
            .getByRole('button', { name: new RegExp(`delete ${name}`, 'i') })
            .click();
        await page
            .getByRole('button', { name: /delete/i })
            .last()
            .click();
        await page.waitForURL(/\/pets$/);
    });

    test('add something a kid said, find it, and delete it', async () => {
        const quote = `Smoke quote ${Date.now()}`;
        await page.goto(`${BASE}/memories`, { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: /^add/i }).first().click();
        const dialog = page.getByRole('dialog');
        await dialog.getByRole('button', { name: /^\S+$/ }).first().waitFor();
        await dialog
            .locator('button[aria-pressed]')
            .filter({ hasNotText: /^(Said|Memory|Milestone)$/ })
            .first()
            .click();
        await dialog.getByLabel('What they said').fill(quote);
        await dialog.getByRole('button', { name: /^save$/i }).click();
        await page.getByText(quote).first().waitFor();

        await page.getByRole('button', { name: 'Delete' }).first().click();
        await page
            .getByRole('button', { name: /delete/i })
            .last()
            .click();
        await page.getByText(quote).waitFor({ state: 'detached' });
    });

    test('a quote written without signal is kept and sent when back online', async () => {
        const quote = `Offline quote ${Date.now()}`;
        await page.goto(`${BASE}/memories`, { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: /^add/i }).first().click();
        const dialog = page.getByRole('dialog');
        await dialog
            .locator('button[aria-pressed]')
            .filter({ hasNotText: /^(Said|Memory|Milestone)$/ })
            .first()
            .click();
        await dialog.getByLabel('What they said').fill(quote);

        await page.context().setOffline(true);
        await dialog.getByRole('button', { name: /^save$/i }).click();
        await page
            .getByText(/saved on this device/i)
            .first()
            .waitFor();
        assert.equal(await page.getByText(quote).count(), 0);

        await page.context().setOffline(false);
        await page.getByText('Synced 1 saved entry').waitFor();
        await page.getByText(quote).first().waitFor();

        await page.getByRole('button', { name: 'Delete' }).first().click();
        await page
            .getByRole('button', { name: /delete/i })
            .last()
            .click();
        await page.getByText(quote).waitFor({ state: 'detached' });
    });

    test('save a place, log a visit, and delete it', async () => {
        const name = `Smoke Park ${Date.now()}`;
        await page.goto(`${BASE}/places`, { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: /^add/i }).first().click();
        await page.getByLabel('Name', { exact: true }).fill(name);
        await Promise.all([
            page.waitForURL(/\/places\/\d+$/),
            page.getByRole('button', { name: /^save$/i }).click(),
        ]);
        await page.getByRole('heading', { level: 1, name }).waitFor();

        await page.getByLabel('What happened').fill('Smoke visit note');
        await page.getByRole('button', { name: /log visit/i }).click();
        await page.getByText('Smoke visit note').waitFor();
        await page.getByText('Been there').first().waitFor();

        await page
            .getByRole('button', { name: new RegExp(`delete ${name}`, 'i') })
            .click();
        await page
            .getByRole('button', { name: /delete/i })
            .last()
            .click();
        await page.waitForURL(/\/places$/);
    });

    test('the calendar agenda loads without errors', async () => {
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));
        await page.goto(`${BASE}/calendar`, { waitUntil: 'networkidle' });
        await page
            .getByRole('button', { name: 'Agenda' })
            .click()
            .catch(() => {});
        assert.deepEqual(errors, []);
    });

    test('the medications page opens and its add form takes typing without errors', async () => {
        const errors = [];
        const onError = (e) => errors.push(e.message);
        page.on('pageerror', onError);
        await page.goto(`${BASE}/health`, { waitUntil: 'networkidle' });
        assert.equal(await page.locator('h1').count(), 1);
        await page
            .getByRole('button', { name: /Add (a )?medication/i })
            .first()
            .click();
        await page.getByRole('dialog').getByLabel('Medication').fill('Ibup');
        await page.waitForTimeout(600); // the (debounced) name suggestions fire
        page.off('pageerror', onError);
        assert.deepEqual(errors, []);
    });

    test('add a vehicle, then delete it', async () => {
        const name = `Smoke van ${Date.now()}`;
        await page.goto(`${BASE}/vehicles`, { waitUntil: 'networkidle' });
        assert.equal(await page.locator('h1').count(), 1);
        await page
            .getByRole('button', { name: /Add a vehicle/ })
            .first()
            .click();
        const dialog = page.getByRole('dialog');
        await dialog.getByPlaceholder("Mom's van").fill(name);
        await dialog.getByRole('button', { name: 'Save' }).click();
        await page.getByText(name).first().waitFor();
        await page.getByRole('button', { name: `Delete ${name}` }).click();
        await page
            .getByRole('button', { name: /delete/i })
            .last()
            .click();
        await page.getByText(name).first().waitFor({ state: 'detached' });
    });

    test('health records and gatherings pages load without errors', async () => {
        const errors = [];
        const onError = (e) => errors.push(e.message);
        page.on('pageerror', onError);
        for (const path of ['/health-records', '/gatherings']) {
            await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
            assert.equal(await page.locator('h1').count(), 1, path);
        }
        page.off('pageerror', onError);
        assert.deepEqual(errors, []);
    });

    test('an unknown RSVP link shows a friendly page to a logged-out guest', async () => {
        const guest = await browser.newContext({
            viewport: { width: 390, height: 844 },
        });
        const gp = await guest.newPage();
        const res = await gp.goto(`${BASE}/rsvp/${'x'.repeat(40)}`);
        assert.equal(res.status(), 404);
        assert.ok(!gp.url().includes('login'));
        await guest.close();
    });

    test('the phone launcher finds a page by name', async () => {
        await page.goto(`${BASE}/dashboard`, { waitUntil: 'networkidle' });
        await page.getByRole('button', { name: 'More' }).click();
        await page.getByLabel('Find a page').fill('recipes');
        await page
            .locator('[role=dialog] a', { hasText: 'Recipes' })
            .first()
            .click();
        await page.waitForURL(/\/recipes/);
    });

    test('the command menu jumps to a page and a setting without a data match', async () => {
        await page.goto(`${BASE}/dashboard`, { waitUntil: 'networkidle' });
        await page
            .getByRole('button', { name: /search/i })
            .first()
            .click();
        const box = page.getByLabel('Search the whole app');
        await box.fill('passwords');
        await page
            .locator('#search-results button', { hasText: 'Passwords' })
            .first()
            .click();
        await page.waitForURL(/\/vault/);

        await page
            .getByRole('button', { name: /search/i })
            .first()
            .click();
        await page.getByLabel('Search the whole app').fill('household');
        await page.keyboard.press('Enter');
        await page.waitForURL(/\/settings\/household/);
        assert.equal(
            (await page
                .locator('h1, h2')
                .filter({ hasText: 'Household' })
                .count()) > 0,
            true,
        );
    });

    test('a list can be ticked and added to with no signal, and catches up when it returns', async () => {
        const name = `Smoke list ${Date.now()}`;
        await page.goto(`${BASE}/lists`, { waitUntil: 'networkidle' });
        const id = await page.evaluate(async (n) => {
            const xsrf = decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            );
            const res = await fetch('/lists', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': xsrf,
                },
                body: JSON.stringify({
                    name: n,
                    type: 'grocery',
                    visibility: 'everyone',
                }),
            });
            return (await res.json()).id;
        }, name);
        await page.goto(`${BASE}/lists/${id}`, { waitUntil: 'networkidle' });

        // An item added while online, ticked in the aisle with no signal, plus a new one typed offline.
        await page.getByPlaceholder('Add item...').fill('Eggs');
        await page.keyboard.press('Enter');
        await page.getByRole('checkbox', { name: 'Mark Eggs done' }).waitFor();

        await page.context().setOffline(true);
        await page.getByRole('checkbox', { name: 'Mark Eggs done' }).click();
        await page.getByPlaceholder('Add item...').fill('Offline milk');
        await page.keyboard.press('Enter');
        await page
            .getByRole('checkbox', { name: 'Mark Offline milk done' })
            .waitFor();
        await page.waitForTimeout(500);

        await page.context().setOffline(false);
        await page.evaluate(() => window.dispatchEvent(new Event('online')));
        await page.waitForFunction(
            () => (localStorage.getItem('offline-queue-v1') ?? '[]') === '[]',
            null,
            { timeout: 15000 },
        );

        await page.goto(`${BASE}/lists/${id}`, { waitUntil: 'networkidle' });
        await page.getByText('Offline milk').first().waitFor();
        assert.ok(
            (await page.getByText('In cart').count()) > 0,
            'the offline tick reached the server',
        );

        await page.evaluate(async (listId) => {
            const xsrf = decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            );
            await fetch(`/lists/${listId}`, {
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf },
            });
        }, id);
    });
});
