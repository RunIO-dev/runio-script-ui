import { mkdir, readFile, rename, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { test, expect } from '@playwright/test';
import { DEMO_DIR, markDocument, sameDocument, settled, watch } from './support.mjs';

// The tool of the demo that takes long: examples/tools/export.php. Its "worker" is the clock:
// three seconds of waiting, then 2,400 orders in 24 seconds. So this test runs on the real clock.
const beside = (page) => page.locator('#sui-body .sui-progress-text');
const line = (page) => page.locator('#sui-body .sui-refresh');
const failed = (page) => page.locator('#sui-body .sui-error');
const giveUp = (page) => page.getByRole('checkbox', { name: 'Let the worker give up half way' });

// The export of the demo is one file: when it started, when it was stopped, and whether its worker
// gives up half way. How far it is follows from the clock, so a test writes the times it needs.
const FILE = path.join(DEMO_DIR, 'var', 'export.json');
const now = () => Math.floor(Date.now() / 1000);
const save = async (job) => {
    await mkdir(path.dirname(FILE), { recursive: true });
    // Beside the file and then over it, as the tool writes it: a page that reads in the same
    // moment never gets half a file, which it would take for no export at all.
    await writeFile(FILE + '.test', JSON.stringify(job));
    await rename(FILE + '.test', FILE);
};
const saved = async () => JSON.parse(await readFile(FILE, 'utf8'));

test.beforeEach(({ page }) => {
    watch(page);
});

test.afterEach(({ page }) => {
    expect(page.problems, 'script errors, blocked content and server errors').toEqual([]);
});

test('the demo exports orders: it waits for a worker, shows how far it is, and can be stopped', async ({ page }) => {
    await page.goto('/export');
    const stop = page.getByRole('button', { name: 'Stop the export' });
    if (await stop.isVisible()) {
        // An export that an earlier run left behind.
        await stop.click();
        await page.getByRole('button', { name: 'Yes' }).click();
    }
    await markDocument(page);
    await page.getByRole('button', { name: /^Start (the|a new) export$/ }).click();

    // First nobody knows how far it is. Then the worker has it, and the words beside the bar count the orders.
    await expect(page.getByLabel('Waiting for a worker')).toHaveJSProperty('position', -1);
    const exporting = page.getByLabel('Exporting orders');
    await expect(exporting).toBeVisible({ timeout: 15_000 });
    await expect(beside(page)).toHaveText(/^[\d,]+ of 2,400 orders$/);
    const early = await exporting.evaluate((element) => element.value);
    await expect.poll(() => exporting.evaluate((element) => element.value), { timeout: 15_000 }).toBeGreaterThan(early);
    expect(await sameDocument(page), 'the bar moved without a page load').toBe(true);

    await stop.click();
    await page.getByRole('button', { name: 'Yes' }).click();
    await expect(page.locator('#sui-body .sui-warning')).toHaveText(/^The export was stopped at [\d,]+ of 2,400 orders\.$/);
    await expect(page.locator('#sui-body progress')).toHaveCount(0);
    await expect(line(page)).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Start a new export' })).toBeVisible();
});

test('an export that is finished stands still and hands out its file', async ({ page }) => {
    // The export of the demo is as far as the time since its start says. This one started an hour ago.
    await save({ started: now() - 3600 });

    await page.goto('/export');
    await expect(page.locator('#sui-body .sui-success')).toHaveText('2,400 orders are exported.');
    await expect(page.locator('#sui-body progress')).toHaveCount(0);
    await expect(line(page)).toHaveCount(0);

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: 'Download orders.csv' }).click(),
    ]);
    expect(download.suggestedFilename()).toBe('orders.csv');
    const lines = (await readFile(await download.path(), 'utf8')).replace(/^\uFEFF/, '').trimEnd().split(/\r?\n/);
    expect(lines.length, 'the names of the columns and 2,400 orders').toBe(2401);
    expect(lines[0]).toBe('id,customer,total');
    expect(lines[1]).toBe('700001,"Omar Haddad",84.19');
    expect(lines[2400]).toMatch(/^702400,"Ava Morgan",/);

    await expect(page.getByRole('button', { name: 'Start a new export' })).toBeVisible();
});

test('an export whose worker gave up says so in place of the bar, stands still and hands out no file', async ({ page }) => {
    await save({ started: now() - 3600, fails: true });

    await page.goto('/export');
    await expect(failed(page)).toHaveText('The export failed at 1,200 of 2,400 orders. There is no file to download.');
    await expect(page.locator('#sui-body progress')).toHaveCount(0);
    await expect(line(page)).toHaveCount(0);
    await expect(page.locator('#sui-body .sui-success')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Download orders.csv' })).toHaveCount(0);

    // A new export is one press away, and it does not fail unless somebody asks for that again.
    await expect(giveUp(page)).not.toBeChecked();
    // Waiting or already running: a slow machine may get here after the three seconds of waiting.
    await page.getByRole('button', { name: 'Start a new export' }).click();
    await expect(page.locator('#sui-body progress')).toBeVisible();
    await expect(failed(page)).toHaveCount(0);
    expect(await saved()).not.toHaveProperty('fails');
});

test('the box under the start lets the worker give up half way, and the page turns to the error by itself', async ({ page }) => {
    await save({ started: now() - 3600 });
    await page.goto('/export');
    await giveUp(page).check();
    await settled(page);
    await markDocument(page);
    await page.getByRole('button', { name: 'Start a new export' }).click();

    await expect(page.locator('#sui-body progress')).toBeVisible();
    await expect(failed(page)).toHaveCount(0);
    const job = await saved();
    expect(job.fails).toBe(true);

    // Half of the orders take twelve seconds after the three of waiting. The test moves the start
    // back instead of waiting that long: for the page that is the same as a worker that got there.
    await save({ ...job, started: now() - 16 });
    await expect(failed(page)).toHaveText(/^The export failed at 1,200 of 2,400 orders\./, { timeout: 10_000 });
    await expect(page.locator('#sui-body progress')).toHaveCount(0);
    await expect(line(page)).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Stop the export' })).toHaveCount(0);
    expect(await sameDocument(page), 'the error came without a page load').toBe(true);
});

test('a failed export stays failed when a stop arrives late, and one that was stopped before stays stopped', async ({ page }) => {
    // Another page still showed "Stop the export" when the worker gave up, and it was pressed there.
    await save({ started: now() - 60, stopped: now() - 30, fails: true });
    await page.goto('/export');
    await expect(failed(page)).toHaveText(/^The export failed at 1,200 of 2,400 orders\./);
    await expect(page.locator('#sui-body .sui-warning')).toHaveCount(0);

    // Stopped after 5 of the 24 seconds of work: the worker never got to where it would have given up.
    await save({ started: now() - 60, stopped: now() - 60 + 3 + 5, fails: true });
    await page.reload();
    await expect(page.locator('#sui-body .sui-warning')).toHaveText('The export was stopped at 500 of 2,400 orders.');
    await expect(failed(page)).toHaveCount(0);
});
