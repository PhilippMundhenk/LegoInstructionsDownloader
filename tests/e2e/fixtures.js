// Shared helpers for the browser tests.
//
// Every test starts from the same data folder (synthetic sets of every earlier format, migrated
// as at container start unless a test asks otherwise). V8 coverage of public/js is written to
// coverage/v8 for c8, with the served URLs mapped back to the files.
import { test as base, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync, rmSync, readFileSync, existsSync, appendFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { pathToFileURL } from 'node:url';
import { RUN } from '../../playwright.config.js';

const ROOT = resolve(import.meta.dirname, '../..');
const COVERAGE = resolve(ROOT, 'coverage/v8');
export const DATA = resolve(RUN, 'data');
export const LOG = resolve(RUN, 'studstash.log');
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
let n = 0;

function put(relative, content = '') {
  const path = resolve(DATA, relative);
  mkdirSync(dirname(path), { recursive: true });
  writeFileSync(path, content);
}

const dataJson = (title, versions) => JSON.stringify({ hits: { hits: [{ _source: { locale: { 'de-de': { display_title: title } }, product_versions: versions } }] } });

/** The synthetic collection: one set per format of every version. */
export function resetData({ migrate = true, extra = 0 } = {}) {
  rmSync(DATA, { recursive: true, force: true });
  mkdirSync(DATA, { recursive: true });
  // every test reads only its own log lines
  mkdirSync(dirname(LOG), { recursive: true });
  writeFileSync(LOG, '');
  // v1: data.json names the canonical PDFs; the 110001x copies are another region's duplicates
  put('31099/data.json', dataJson('Propellerflugzeug', [
    { building_instructions: [
      { file: { url: 'https://x/1100001.pdf' }, sequence: { element: 1 } },
      { file: { url: 'https://x/1100002.pdf' }, sequence: { element: 2 } },
    ] },
    { building_instructions: [
      { file: { url: 'https://x/1100011.pdf' }, sequence: { element: 1 } },
      { file: { url: 'https://x/1100012.pdf' }, sequence: { element: 2 } },
    ] },
  ]));
  put('31099/31099_Prod.jpg', PNG);
  for (const pdf of ['1100001', '1100002', '1100011', '1100012']) {
    put(`31099/${pdf}.pdf`, '%PDF-1.4');
    put(`31099/${pdf}.png`, PNG);
  }
  // v2: name.txt, id.txt and the raw page
  put('30640/name.txt', 'Cute Pug\n');
  put('30640/id.txt', '<html></html>');
  put('30640/30640_Prod.png', PNG);
  put('30640/1200001.pdf', '%PDF-1.4');
  // v0: only files and the raw page
  put('7696/7696', '<meta property="og:title" content="Train Station">');
  put('7696/1300001.pdf', '%PDF-1.4');
  // sold, new format
  put('sets/lego/30699/set.txt', 'id: lego/30699\nname: Hedgehog Habitat\nsold: 2026-09-28\n');
  put('sets/lego/30699/30699_Prod.png', PNG);
  // more cards, to fill rows for the menu and scroll tests
  for (let i = 0; i < extra; i += 1) put(`sets/lego/${50000 + i}/set.txt`, `name: Filler ${i}\n`);
  // start.sh tees the migration into the log the same way
  if (migrate) appendFileSync(LOG, execFileSync('php', [resolve(ROOT, 'bin/migrate.php'), DATA]));
}

export function log() {
  return existsSync(LOG) ? readFileSync(LOG, 'utf8') : '';
}

export function readData(relative) {
  return readFileSync(resolve(DATA, relative), 'utf8');
}

export function exists(relative) {
  return existsSync(resolve(DATA, relative));
}

/** The header the page sends with every change. */
export const API_HEADERS = { 'X-Studstash': '1' };

/** axe-core with the WCAG 2.1 A and AA rules (contrast included); fails with the violations found. */
export async function axe(page, what) {
  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  const found = result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`);
  expect(found, what).toEqual([]);
}

/**
 * Runs an action that makes the page reload itself (window.location.reload) and loads the new page.
 * The page's own reload is cancelled (ERR_ABORTED keeps the old document), so the coverage of the
 * code that ran just before it is saved by goto() before the page is loaded again.
 */
export async function reloadedBy(page, action) {
  // pages, not the JSON endpoints (api.php, parts-api.php, settings-api.php, …)
  const isPage = (url) => url.pathname === '/' || (url.pathname.endsWith('.php') && !url.pathname.endsWith('api.php'));
  let seen;
  const requested = new Promise((r) => { seen = r; });
  await page.route(isPage, (route) => {
    seen();
    return route.abort('aborted');
  }, { times: 1 });
  await action();
  await requested;
  await page.goto(page.url());
}

/**
 * Like reloadedBy(), for an action that goes to another page of the app (a GET form, a link): the
 * navigation is held back, then the page it asked for is opened with goto() (#100).
 */
export async function navigatedBy(page, action) {
  const isPage = (url) => url.pathname === '/' || (url.pathname.endsWith('.php') && !url.pathname.endsWith('api.php'));
  let seen;
  const requested = new Promise((r) => { seen = r; });
  await page.route(isPage, (route) => {
    seen(route.request().url());
    return route.abort('aborted');
  }, { times: 1 });
  await action();
  await page.goto(await requested);
}

export const test = base.extend({
  // Most tests use advanced mode (card menus, delete, rename, sold); test.use({ mode: 'simple' })
  // starts in the default simple mode (#14). Without an admin PIN the cookie is just "advanced".
  mode: ['advanced', { option: true }],
  page: async ({ page, mode }, use) => {
    resetData();
    if (mode === 'advanced') {
      await page.context().addCookies([{ name: 'studstash_mode', value: 'advanced', url: 'http://127.0.0.1:8864/' }]);
    }
    const errors = [];
    page.on('pageerror', (err) => errors.push(err));
    // V8 drops a page's counters when it navigates, so take a snapshot before every goto() and
    // reload() and write them all at the end
    const snapshots = [];
    const snapshot = async () => {
      snapshots.push(...await page.coverage.stopJSCoverage());
      await page.coverage.startJSCoverage({ resetOnNavigation: false });
    };
    for (const name of ['goto', 'reload']) {
      const original = page[name].bind(page);
      page[name] = async (...args) => {
        await snapshot();
        return original(...args);
      };
    }
    await page.coverage.startJSCoverage({ resetOnNavigation: false });
    await use(page);
    expect(errors, 'no script errors on the page').toEqual([]);
    await snapshot();
    const result = snapshots
      .filter((e) => /^\/js\/[\w-]+\.js$/.test(new URL(e.url).pathname))
      .map((e) => ({
        scriptId: e.scriptId,
        url: pathToFileURL(resolve(ROOT, 'public', new URL(e.url).pathname.slice(1))).href,
        functions: e.functions,
      }));
    mkdirSync(COVERAGE, { recursive: true });
    n += 1;
    writeFileSync(resolve(COVERAGE, `coverage-e2e-${process.pid}-${n}.json`), JSON.stringify({ result }));
  },
});

export { expect };
