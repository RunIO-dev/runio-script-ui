import { test, expect } from '@playwright/test';
import { aroundEveryTest, open } from './support.mjs';

aroundEveryTest(test);

test('three metrics stand side by side with the numbers of the hotel', async ({ page }) => {
    await open(page, 'overview', 'Overview');
    const metrics = page.locator('#sui-body .sui-metric');

    await expect(metrics).toHaveCount(3);
    await expect(metrics.locator('.sui-metric-label')).toHaveText(['Bookings', 'Guests in house', 'Revenue']);
    await expect(metrics.locator('.sui-metric-value')).toHaveText(['12', '3', '3,950.00']);

    const places = await metrics.evaluateAll((all) => all.map((one) => {
        const { top, left } = one.getBoundingClientRect();

        return { top, left };
    }));
    expect(Math.max(...places.map(({ top }) => top)) - Math.min(...places.map(({ top }) => top)), 'on one line').toBeLessThan(4);
    expect(places[0].left < places[1].left && places[1].left < places[2].left, 'from left to right').toBe(true);
});

test('a bar chart with its title shows the bookings of every day', async ({ page }) => {
    await open(page, 'overview', 'Overview');
    const chart = page.locator('#sui-body figure.sui-chart');

    await expect(chart).toHaveCount(1);
    await expect(page.locator('#sui-body').getByText('Bookings per day', { exact: true }).first()).toBeVisible();
    // Six of the seven days have bookings, and a day without one has no bar.
    await expect(chart.locator('svg .sui-bar')).toHaveCount(6);

    // The numbers behind the chart, where the tool left them in the page.
    const numbers = await chart.locator('details tbody tr td:last-child').allTextContents();
    if (numbers.length > 0) {
        expect(numbers.map((text) => text.trim())).toEqual(['1', '3', '0', '2', '4', '1', '1']);
    }
});
