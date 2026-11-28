import { test, expect } from '@playwright/test';
import { aroundEveryTest, button, field, messages, open } from './support.mjs';

aroundEveryTest(test);

test('the button is there before a name is typed, and a click without a name warns', async ({ page }) => {
    await open(page, 'welcome', 'Welcome card');

    await expect(field(page, 'Guest name')).toHaveValue('');
    await expect(button(page, 'Make card')).toBeVisible();
    await expect(messages(page, 'warning')).toHaveCount(0);
    await expect(messages(page, 'success')).toHaveCount(0);

    await button(page, 'Make card').click();

    await expect(messages(page, 'warning')).toHaveText('Type a name first.');
    await expect(messages(page, 'success')).toHaveCount(0);
    await expect(button(page, 'Make card')).toBeVisible();
});

test('a click with a name in the field greets the guest', async ({ page }) => {
    await open(page, 'welcome', 'Welcome card');

    await field(page, 'Guest name').fill('Lena');
    await button(page, 'Make card').click();

    await expect(messages(page, 'success')).toHaveText('Welcome, Lena!');
    await expect(messages(page, 'warning')).toHaveCount(0);
    await expect(button(page, 'Make card')).toBeVisible();
});
