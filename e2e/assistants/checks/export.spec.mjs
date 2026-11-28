import { readFile } from 'node:fs/promises';
import { test, expect } from '@playwright/test';
import { NEW_BOOKING, aroundEveryTest, number, open, settled, startWith } from './support.mjs';

aroundEveryTest(test);

// The library draws an arrow in front of the label of a download, and the arrow is part of the
// name that the browser gives the button. The button may also be drawn as a link.
const NAME = /^\W*Download as CSV$/;
const control = (page) => page.getByRole('button', { name: NAME }).or(page.getByRole('link', { name: NAME }));

/** Presses the button and reads the file that the browser saved: its name, its first line and the lines after it. */
async function saved(page) {
    const [download] = await Promise.all([page.waitForEvent('download'), control(page).click()]);
    const text = (await readFile(await download.path(), 'utf8')).replace(/^\uFEFF/, '');
    const lines = text.split(/\r?\n/).filter((line) => '' !== line.trim())
        .map((line) => line.split(',').map((cell) => cell.trim().replace(/^"(.*)"$/, '$1')));

    return { name: download.suggestedFilename(), head: lines[0], lines: lines.slice(1) };
}

test('the button saves every booking as bookings.csv, under the three column names', async ({ page }) => {
    await open(page, 'export', 'Export bookings');

    const file = await saved(page);

    expect(file.name).toBe('bookings.csv');
    expect(file.head).toEqual(['Booking', 'Guest', 'Total']);
    expect(file.lines.map((line) => line[0]).sort()).toEqual(['101', '102', '103', '104', '105', '106', '107', '108', '109', '110', '111', '112']);

    const first = file.lines.find((line) => '101' === line[0]);
    expect(first).toHaveLength(3);
    expect(first[1]).toBe('Lena Maurer');
    expect(number(first[2]), 'the total of booking 101').toBe(240);
    await expect(page.locator('#sui-body h1'), 'the page stays').toHaveText('Export bookings');
});

test('a booking that the application got later is in the file too', async ({ page }) => {
    startWith((data) => data.bookings.push(NEW_BOOKING));
    await open(page, 'export', 'Export bookings');

    const file = await saved(page);

    expect(file.lines).toHaveLength(13);
    const added = file.lines.find((line) => '113' === line[0]);
    expect(added?.[1]).toBe('Nora Quist');
    expect(number(added?.[2]), 'the total of booking 113').toBe(1000.5);
});

test('while the box is ticked, the file has only the bookings that are checked in', async ({ page }) => {
    await open(page, 'export', 'Export bookings');
    const box = page.getByRole('checkbox', { name: 'Only checked in', exact: true });

    await box.click();
    await expect(box).toBeChecked();
    await settled(page);
    const file = await saved(page);

    expect(file.head).toEqual(['Booking', 'Guest', 'Total']);
    expect(file.lines.map((line) => line[0]).sort()).toEqual(['105', '107', '110']);
});
