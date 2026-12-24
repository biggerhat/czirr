#!/usr/bin/env node
/**
 * Crash check: opens EVERY page of the app (found from the Laravel route list, so a new page is covered the day it
 * is added) in a real browser and fails on a script exception, a console error (a CSP violation shows up as one when
 * the app runs with CSP_MODE=enforce), or a server error. It is the cheap, wide net under the fussier `audit:ui`
 * (which checks layout and accessibility on a hand-picked list) and the e2e flows: a page that throws on load, like
 * a `watch` reading a ref declared further down, is caught the moment it is written.
 *
 *   AUDIT_URL=http://127.0.0.1:8000 AUDIT_EMAIL=you@example.com AUDIT_PASSWORD=secret npm run crash-check
 *   npm run crash-check -- --only /health,/school     # just these
 *
 * Pages that need an id in the URL (a single recipe, say) aren't reached; list/index pages and pages with their own
 * forms are. Needs the app running and Chromium (`npx playwright-core install chromium`, or CHROMIUM_PATH).
 */
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright-core';

const BASE = process.env.AUDIT_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.AUDIT_EMAIL ?? 'test@example.com';
const PASSWORD = process.env.AUDIT_PASSWORD ?? 'password';
const args = process.argv.slice(2);
const onlyIdx = args.indexOf('--only');
const only = onlyIdx === -1 ? null : String(args[onlyIdx + 1]).split(',');

// Routes that are not pages, or that do something when opened (a download, an OAuth hop).
const SKIP =
    /(export|download|callback|connect|logout|broadcasting|^api\/|^up$|^offline$|^storage|confirm|two-factor|^email\/)/;

function pageRoutes() {
    const out = execFileSync(
        'php',
        ['artisan', 'route:list', '--json', '--method=GET'],
        { encoding: 'utf8', maxBuffer: 20 * 1024 * 1024 },
    );
    const routes = JSON.parse(out.slice(out.indexOf('[')));

    return routes
        .filter(
            (r) =>
                !r.uri.includes('{') &&
                (r.middleware ?? []).some((m) => m === 'auth') &&
                !(r.middleware ?? []).some((m) =>
                    String(m).startsWith('guest'),
                ) &&
                !SKIP.test(r.uri),
        )
        .map((r) => `/${r.uri}`.replace(/^\/\/+/, '/'))
        .sort();
}

const wanted = only ?? pageRoutes();

const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || undefined,
    args: ['--no-sandbox'],
});
const ctx = await browser.newContext({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
});
const page = await ctx.newPage();

await page.goto(`${BASE}/login`);
await page.fill('input[name=email]', EMAIL);
await page.fill('input[name=password]', PASSWORD);
await Promise.all([
    page.waitForURL((u) => !u.pathname.includes('login')).catch(() => {}),
    page.click('button[type=submit]'),
]);
if (new URL(page.url()).pathname.includes('login')) {
    console.error('Could not sign in with AUDIT_EMAIL / AUDIT_PASSWORD.');
    process.exit(2);
}

let current = '';
let problems = [];
page.on('pageerror', (e) =>
    problems.push(`exception: ${e.message.slice(0, 160)}`),
);
page.on('console', (m) => {
    // A missing thumbnail or a blocked tracker (404 / "Failed to load resource") isn't an app crash.
    if (m.type() === 'error' && !/404|Failed to load resource/.test(m.text())) {
        problems.push(`console: ${m.text().slice(0, 160)}`);
    }
});
page.on('response', (r) => {
    if (r.status() >= 500 && r.url().startsWith(BASE)) {
        problems.push(`HTTP ${r.status()} from ${new URL(r.url()).pathname}`);
    }
});

const failures = [];
let opened = 0;
let skipped = 0;

for (const path of wanted) {
    // Look first without the browser: only real pages (HTML with the Inertia payload) are opened.
    const probe = await ctx.request
        .get(`${BASE}${path}`, {
            maxRedirects: 0,
            headers: { Accept: 'text/html' },
            timeout: 30_000,
        })
        .catch(() => null);
    const type = probe?.headers()['content-type'] ?? '';
    if (!probe) {
        failures.push(`${path}: no response`);
        continue;
    }
    if (probe.status() >= 500) {
        failures.push(`${path}: server error ${probe.status()}`);
        continue;
    }
    // Redirects (a permission bounce, an OAuth hop), JSON and files aren't pages.
    if (
        probe.status() !== 200 ||
        !type.includes('text/html') ||
        !(await probe.text()).includes('data-page')
    ) {
        skipped++;
        continue;
    }

    current = path;
    problems = [];
    await page
        .goto(`${BASE}${path}`, { waitUntil: 'networkidle', timeout: 45_000 })
        .catch((e) => {
            problems.push(`navigation: ${String(e.message).slice(0, 120)}`);
        });
    await page.waitForTimeout(400); // deferred props and effects settle
    opened++;
    for (const p of [...new Set(problems)]) failures.push(`${current}: ${p}`);
}

await browser.close();

console.log(
    `Opened ${opened} pages (${skipped} routes skipped as redirects, JSON or files).`,
);
if (failures.length) {
    console.log(`\nFAILED (${failures.length}):\n  ` + failures.join('\n  '));
    process.exit(1);
}
console.log('\nNo page threw an error ✔');
