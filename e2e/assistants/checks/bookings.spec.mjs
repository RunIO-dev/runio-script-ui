import { test, expect } from '@playwright/test';
import { NEW_BOOKING, aroundEveryTest, column, field, headers, number, open, rowWith, rows, startWith } from './support.mjs';

aroundEveryTest(test);

const ALL = ['101', '102', '103', '104', '105', '106', '107', '108', '109', '110', '111', '112'];

test('at the start every booking is listed under the five headers', async ({ page }) => {
    await open(page, 'bookings', 'Bookings');
    const status = field(page, 'Status');

    expect(await status.locator('option').allTextContents()).toEqual(['All', 'Booked', 'Checked in', 'Cancelled', 'No show']);
    await expect(status.locator('option:checked')).toHaveText('All');

    await expect(rows(page)).toHaveCount(12);
    expect(await headers(page)).toEqual(['Booking', 'Guest', 'Room', 'Nights', 'Total']);
    expect((await column(page, 'Booking')).sort()).toEqual(ALL);

    const first = await rowWith(page, 101).locator('td').allTextContents();
    expect(first.slice(0, 4).map((cell) => cell.trim())).toEqual(['101', 'Lena Maurer', 'Room 12', '2']);
    expect(number(first[4]), 'the total of booking 101').toBe(240);
});

test('a status leaves only the bookings that have it', async ({ page }) => {
    await open(page, 'bookings', 'Bookings');

    await field(page, 'Status').selectOption({ label: 'Checked in' });
    await expect(rows(page)).toHaveCount(3);
    expect((await column(page, 'Booking')).sort()).toEqual(['105', '107', '110']);

    await field(page, 'Status').selectOption({ label: 'Cancelled' });
    await expect(rows(page)).toHaveCount(2);
    expect((await column(page, 'Booking')).sort()).toEqual(['104', '108']);

    await field(page, 'Status').selectOption({ label: 'All' });
    await expect(rows(page)).toHaveCount(12);
});

test('a booking that the application got later is listed too', async ({ page }) => {
    startWith((data) => data.bookings.push(NEW_BOOKING));
    await open(page, 'bookings', 'Bookings');

    await expect(rows(page)).toHaveCount(13);
    const added = await rowWith(page, 113).locator('td').allTextContents();
    expect(added.slice(0, 4).map((cell) => cell.trim())).toEqual(['113', 'Nora Quist', 'Room 9', '3']);
    expect(number(added[4]), 'the total of booking 113').toBe(1000.5);

    await field(page, 'Status').selectOption({ label: 'Checked in' });
    await expect(rows(page)).toHaveCount(4);
    expect((await column(page, 'Booking')).sort()).toEqual(['105', '107', '110', '113']);
});

test('a status that no booking has says so', async ({ page }) => {
    await open(page, 'bookings', 'Bookings');

    await field(page, 'Status').selectOption({ label: 'No show' });

    await expect(page.locator('#sui-body').getByText('No bookings.', { exact: true })).toBeVisible();
    await expect(rowWith(page, 101)).toHaveCount(0);
});
