// Small pictures for the cards (#124): bytes and time until the first screenful of the Sets page
// is complete, with multi-MB product pictures, without and with thumbnails. The numbers go to the
// log and to the step summary; the test fails when the thumbnails do not shrink the load.
import { execFileSync } from 'node:child_process';
import { appendFileSync, copyFileSync, mkdirSync, statSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, resetData, exists, DATA } from './fixtures.js';

const ROOT = resolve(import.meta.dirname, '../..');
const SETS = 30;

function bigPicture(path) {
  // 2400 x 1800 noise: a few MB as a JPEG, like the pictures of a product page
  execFileSync('php', ['-r', `
    $w = 2400; $h = 1800; $i = imagecreatetruecolor($w, $h);
    mt_srand(7);
    for ($y = 0; $y < $h; $y++) { for ($x = 0; $x < $w; $x++) { imagesetpixel($i, $x, $y, mt_rand(0, 0xFFFFFF)); } }
    imagejpeg($i, $argv[1], 90);
  `, path]);
}

function makeCollection() {
  resetData();
  const source = resolve(DATA, 'big.jpg');
  bigPicture(source);
  for (let i = 0; i < SETS; i += 1) {
    const dir = resolve(DATA, `sets/lego/${60000 + i}`);
    mkdirSync(dir, { recursive: true });
    writeFileSync(resolve(dir, 'set.txt'), `id: lego/${60000 + i}\nname: Big ${i}\nimage: ${60000 + i}_Prod.jpg\ninstruction: ${1500000 + i}.pdf\n`);
    copyFileSync(source, resolve(dir, `${60000 + i}_Prod.jpg`));
    writeFileSync(resolve(dir, `${1500000 + i}.pdf`), '%PDF-1.4');
    copyFileSync(source, resolve(dir, `${1500000 + i}.jpg`));
  }
}

async function firstScreenful(page) {
  let bytes = 0;
  const pending = [];
  page.on('response', (response) => {
    if (response.request().resourceType() === 'image') pending.push(response.body().then((b) => { bytes += b.length; }, () => {}));
  });
  await page.goto('/');
  // all pictures that are inside the first screen have loaded
  await page.waitForFunction(() => {
    const inView = [...document.querySelectorAll('#cards img')].filter((img) => img.getBoundingClientRect().top < window.innerHeight);
    return inView.length > 0 && inView.every((img) => img.complete && img.naturalWidth > 0);
  });
  const ms = await page.evaluate(() => Math.round(performance.now()));
  await Promise.all(pending);
  return { bytes, ms };
}

test('thumbnails shrink the first screenful of the Sets page', async ({ page }) => {
  test.setTimeout(240000);
  makeCollection();
  const before = await firstScreenful(page);
  // the backfill's step for every set, as bin/backfill.php runs it
  execFileSync('php', ['-r', `
    require $argv[1] . '/src/bootstrap.php';
    foreach (glob($argv[2] . '/sets/lego/6*') as $dir) { Studstash\\Thumbnails::forSet($dir, null, basename($dir)); }
  `, ROOT, DATA]);
  const after = await firstScreenful(await page.context().newPage());
  const table = `| Sets page, ${SETS} sets with ~${Math.round(statSync(resolve(DATA, 'big.jpg')).size / 1e6)} MB pictures | picture bytes | time to a complete first screenful |\n|---|---|---|\n`
    + `| originals | ${(before.bytes / 1e6).toFixed(1)} MB | ${before.ms} ms |\n| thumbnails | ${(after.bytes / 1e6).toFixed(2)} MB | ${after.ms} ms |\n`;
  console.log(table);
  if (process.env.GITHUB_STEP_SUMMARY) appendFileSync(process.env.GITHUB_STEP_SUMMARY, table + '\n');
  expect(after.bytes).toBeLessThan(before.bytes / 10);
  expect(exists('sets/lego/60000/thumbs/60000_Prod.jpg.400.jpg')).toBe(true);
  expect(exists('sets/lego/60000/thumbs/1500000.jpg.200.jpg')).toBe(true);
});
