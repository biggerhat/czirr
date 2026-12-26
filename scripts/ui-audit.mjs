#!/usr/bin/env node
/**
 * UI audit: crawls the app in a real browser at phone / phone-dark / desktop sizes and checks the
 * things that regress quietly — console errors, horizontal overflow, accessibility (axe),
 * page title + one <h1>, form fields under 16px (iOS zoom) and tap targets under 32px.
 *
 *   npm run audit:ui                       # needs the app running + a login
 *   AUDIT_URL=http://127.0.0.1:8000 AUDIT_EMAIL=you@example.com AUDIT_PASSWORD=secret npm run audit:ui
 *   npm run audit:ui -- --screenshots storage/ui-audit   # also save a PNG per page/viewport
 *   npm run audit:ui -- --pages /dashboard,/chores       # just these pages
 *   npm run audit:ui -- --all                            # every parameter-free page behind login (from the route list)
 *
 * Needs a browser: `npx playwright-core install chromium` (or set CHROMIUM_PATH to an existing one).
 * Exits 1 when anything fails, so it can gate a CI step.
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { chromium } from 'playwright-core';

const require = createRequire(import.meta.url);
const axeSource = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

const BASE = process.env.AUDIT_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.AUDIT_EMAIL ?? 'test@example.com';
const PASSWORD = process.env.AUDIT_PASSWORD ?? 'password';
const args = process.argv.slice(2);
const opt = (name) => {
    const i = args.indexOf(`--${name}`);

    return i === -1 ? null : (args[i + 1] ?? true);
};

const DEFAULT_PAGES = [
    '/dashboard',
    '/calendar',
    '/my-day',
    '/board',
    '/lists',
    '/rides',
    '/meal-plans',
    '/pantry',
    '/recipes',
    '/chores',
    '/scoreboard',
    '/rewards',
    '/savings',
    '/games',
    '/yahtzee',
    '/family',
    '/info',
    '/growth',
    '/memories',
    '/places',
    '/whats-new',
    '/calendar/subscriptions',
    '/health',
    '/pets',
    '/contacts',
    '/gallery',
    '/gallery/people',
    '/budgeting',
    '/maintenance',
    '/year-in-review',
    '/settings/profile',
    '/settings/appearance',
    '/settings/notifications',
    '/settings/integrations',
];
// --all: the same page list crash-check walks (every GET route behind `auth` with no URL parameter), so a new page is
// audited the day it exists instead of only when somebody remembers to add it above.
function allPages() {
    const skip =
        /(export|download|callback|connect|logout|broadcasting|^api\/|^up$|^offline$|^storage|confirm|two-factor|^email\/|^share-target|^csp-report)/;
    const out = execFileSync(
        'php',
        ['artisan', 'route:list', '--json', '--method=GET'],
        { encoding: 'utf8', maxBuffer: 20 * 1024 * 1024 },
    );

    return JSON.parse(out.slice(out.indexOf('[')))
        .filter(
            (r) =>
                !r.uri.includes('{') &&
                (r.middleware ?? []).some((m) => m === 'auth') &&
                !(r.middleware ?? []).some((m) =>
                    String(m).startsWith('guest'),
                ) &&
                !skip.test(r.uri),
        )
        .map((r) => `/${r.uri}`.replace(/^\/\/+/, '/'))
        .sort();
}
const PAGES = opt('pages')
    ? String(opt('pages')).split(',')
    : opt('all')
      ? allPages()
      : DEFAULT_PAGES;
const SHOTS = opt('screenshots');
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

const VIEWPORTS = [
    { name: 'phone', width: 390, height: 844, scheme: 'light', mobile: true },
    {
        name: 'phone-dark',
        width: 360,
        height: 640,
        scheme: 'dark',
        mobile: true,
    },
    // Largest in-app text size on the narrowest phone: the layout most likely to overflow or clip.
    {
        name: 'phone-xl',
        width: 360,
        height: 640,
        scheme: 'light',
        mobile: true,
        textSize: 'xlarge',
    },
    {
        name: 'desktop',
        width: 1280,
        height: 800,
        scheme: 'light',
        mobile: false,
    },
];

const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || undefined,
    args: ['--no-sandbox'],
});

const failures = [];
const warn = [];
let checked = 0;

for (const vp of VIEWPORTS) {
    const ctx = await browser.newContext({
        viewport: { width: vp.width, height: vp.height },
        colorScheme: vp.scheme,
        isMobile: vp.mobile,
        hasTouch: vp.mobile,
    });
    if (vp.textSize) {
        await ctx.addCookies([
            { name: 'textsize', value: vp.textSize, url: BASE },
        ]);
    }
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', (e) =>
        errors.push(`exception: ${e.message.slice(0, 120)}`),
    );
    page.on('console', (m) => {
        // A missing sample thumbnail (404) isn't a UI bug.
        if (
            m.type() === 'error' &&
            !/404|Failed to load resource/.test(m.text())
        )
            errors.push(m.text().slice(0, 120));
    });

    await page.goto(`${BASE}/login`);
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([
        page.waitForURL((u) => !u.pathname.includes('login')).catch(() => {}),
        page.click('button[type=submit]'),
    ]);

    for (const path of PAGES) {
        errors.length = 0;
        const res = await page
            .goto(BASE + path, { waitUntil: 'networkidle' })
            .catch(() => null);
        await page.waitForTimeout(200);
        // A JSON endpoint is not a page (the route list can't tell them apart): skip it rather than flag it.
        if (
            res &&
            !String(res.headers()['content-type'] ?? '').includes('html')
        ) {
            continue;
        }
        checked++;
        const tag = `${vp.name} ${path}`;

        if (!res || res.status() >= 400) {
            failures.push(`${tag}: HTTP ${res?.status() ?? 'no response'}`);
            continue;
        }

        const info = await page.evaluate(() => {
            const visible = (e) => {
                const r = e.getBoundingClientRect();
                const cs = getComputedStyle(e);

                return (
                    r.width > 0 &&
                    r.height > 0 &&
                    cs.visibility !== 'hidden' &&
                    cs.display !== 'none' &&
                    r.bottom > 0
                );
            };
            const fields = [
                ...document.querySelectorAll(
                    'input:not([type=hidden]):not([type=checkbox]):not([type=radio]),select,textarea',
                ),
            ].filter(visible);
            const taps = [
                ...document.querySelectorAll(
                    'button,a[href],[role=button],select',
                ),
            ]
                .filter(visible)
                .filter(
                    (e) => !e.classList.contains('sr-only') && !e.closest('p'),
                )
                .filter((e) => {
                    const r = e.getBoundingClientRect();
                    return r.height < 32 || r.width < 32;
                });

            return {
                title: document.title,
                // Rendered (not display:none) — screen-reader-only headings count.
                h1: [...document.querySelectorAll('h1')].filter((e) =>
                    e.checkVisibility({ visibilityProperty: true }),
                ).length,
                overflow: document.documentElement.scrollWidth - innerWidth,
                smallFields: fields.filter(
                    (e) => parseFloat(getComputedStyle(e).fontSize) < 16,
                ).length,
                smallTaps: taps.length,
                smallTapNames: [
                    ...new Set(
                        taps.map(
                            (e) =>
                                `${e.tagName.toLowerCase()}${e.getAttribute('aria-label') ? `[${e.getAttribute('aria-label').slice(0, 24)}]` : ''}${e.textContent?.trim() ? ` "${e.textContent.trim().slice(0, 16)}"` : ''} ${Math.round(e.getBoundingClientRect().width)}x${Math.round(e.getBoundingClientRect().height)}`,
                        ),
                    ),
                ].slice(0, 4),
            };
        });

        if (info.overflow > 1)
            failures.push(`${tag}: scrolls sideways by ${info.overflow}px`);
        if (!info.title || /^Laravel$|^Czirr Family$/.test(info.title))
            failures.push(`${tag}: missing page <title>`);
        if (info.h1 !== 1)
            failures.push(`${tag}: ${info.h1} <h1> elements (want 1)`);
        if (vp.mobile && info.smallFields)
            failures.push(
                `${tag}: ${info.smallFields} form field(s) under 16px (iOS will zoom)`,
            );
        if (vp.mobile && info.smallTaps > 6)
            warn.push(
                `${tag}: ${info.smallTaps} tap targets under 32px, e.g. ${info.smallTapNames.join('; ')}`,
            );
        for (const e of errors) failures.push(`${tag}: console error — ${e}`);

        await page.evaluate(axeSource);
        const violations = await page.evaluate(async () =>
            (
                await axe.run({
                    runOnly: ['wcag2a', 'wcag2aa', 'best-practice'],
                })
            ).violations.map(
                (v) =>
                    `${v.id} (${v.nodes.length}) e.g. ${v.nodes[0].html.slice(0, 90).replace(/\s+/g, ' ')}${v.id === 'color-contrast' ? ` — ratio ${v.nodes[0].any[0]?.data?.contrastRatio}` : ''}`,
            ),
        );
        for (const v of violations)
            failures.push(`${tag}: accessibility — ${v}`);

        if (SHOTS)
            await page.screenshot({
                path: `${SHOTS}/${vp.name}-${path.replace(/\//g, '_') || 'home'}.png`,
            });
    }
    await ctx.close();
}
await browser.close();

console.log(
    `\nChecked ${checked} page views (${PAGES.length} pages × ${VIEWPORTS.length} viewports).`,
);
if (warn.length)
    console.log(`\nWarnings (${warn.length}):\n  ` + warn.join('\n  '));
if (failures.length) {
    console.log(`\nFAILED (${failures.length}):\n  ` + failures.join('\n  '));
    process.exit(1);
}
console.log('\nAll clear ✔');
