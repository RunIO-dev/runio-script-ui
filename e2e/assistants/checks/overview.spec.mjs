import { test, expect } from '@playwright/test';
import { NEW_BOOKING, aroundEveryTest, open, startWith } from './support.mjs';

aroundEveryTest(test);

const metrics = (page) => page.locator('#sui-body .sui-metric');
const chart = (page) => page.locator('#sui-body figure.sui-chart');

/** How high each bar is, from left to right, with the highest bar as 1. */
async function heights(page) {
    const bars = await chart(page).locator('svg .sui-bar').evaluateAll((all) => all.map((bar) => {
        const { x, height } = bar.getBBox();

        return { x, height };
    }));
    const highest = Math.max(...bars.map(({ height }) => height));

    return bars.sort((a, b) => a.x - b.x).map(({ height }) => Math.round((height / highest) * 100) / 100);
}

test('three metrics stand side by side with the numbers of the hotel', async ({ page }) => {
    await open(page, 'overview', 'Overview');

    await expect(metrics(page)).toHaveCount(3);
    await expect(metrics(page).locator('.sui-metric-label')).toHaveText(['Bookings', 'Guests in house', 'Revenue']);
    await expect(metrics(page).locator('.sui-metric-value')).toHaveText(['12', '3', '3,950.00']);

    const places = await metrics(page).evaluateAll((all) => all.map((one) => {
        const { top, left } = one.getBoundingClientRect();

        return { top, left };
    }));
    expect(Math.max(...places.map(({ top }) => top)) - Math.min(...places.map(({ top }) => top)), 'on one line').toBeLessThan(4);
    expect(places[0].left < places[1].left && places[1].left < places[2].left, 'from left to right').toBe(true);
});

test('a bar chart with its title shows the bookings of every day', async ({ page }) => {
    await open(page, 'overview', 'Overview');

    await expect(chart(page)).toHaveCount(1);
    await expect(page.locator('#sui-body').getByText('Bookings per day', { exact: true }).first()).toBeVisible();
    // The seven days have 1, 3, 0, 2, 4, 1 and 1 bookings. The library draws no bar for the day without one.
    await expect(chart(page).locator('svg .sui-bar')).toHaveCount(6);
    expect(await heights(page)).toEqual([0.25, 0.75, 0.5, 1, 0.25, 0.25]);
});

test('the numbers and the bars follow the data of the application', async ({ page }) => {
    startWith((data) => {
        data.bookings.push(NEW_BOOKING);
        data.bookings_per_day[2].bookings = 5;
    });
    await open(page, 'overview', 'Overview');

    await expect(metrics(page).locator('.sui-metric-value')).toHaveText(['13', '4', '4,950.50']);
    await expect(chart(page).locator('svg .sui-bar')).toHaveCount(7);
    expect(await heights(page)).toEqual([0.2, 0.6, 1, 0.4, 0.8, 0.2, 0.2]);
});
