import { test, expect } from '@playwright/test';
import { aroundEveryTest, button, messages, open } from './support.mjs';

aroundEveryTest(test);

const bar = (page) => page.locator('#sui-body progress');
const ready = (page) => messages(page, 'success').filter({ hasText: /^The plan is ready\.$/ });

test('before a plan is asked for there is the button, and no bar', async ({ page }) => {
    await open(page, 'cleaning', 'Cleaning plan');

    await expect(button(page, 'Make the plan')).toBeVisible();
    await expect(bar(page)).toHaveCount(0);
    await expect(ready(page)).toHaveCount(0);
});

test('a click starts the plan, the page follows it by itself, and at the end it says that the plan is ready', async ({ page }) => {
    await open(page, 'cleaning', 'Cleaning plan');

    await button(page, 'Make the plan').click();

    // The bar takes the place of the button. The worker of the application needs six seconds.
    await expect(bar(page)).toHaveCount(1);
    await expect(page.getByRole('progressbar', { name: 'Making the plan' })).toBeVisible();
    // The words may be the text of the bar, or a line of their own beside it.
    await expect(page.locator('#sui-body').getByText(/(^|\s)\d+ of 12 rooms/).first()).toBeVisible();
    await expect(button(page, 'Make the plan')).toHaveCount(0);
    await expect(ready(page)).toHaveCount(0);

    // Nobody touches the page from here on.
    await expect(ready(page)).toBeVisible({ timeout: 30_000 });
    await expect(bar(page)).toHaveCount(0);
    await expect(button(page, 'Make the plan')).toBeVisible();
});
