import { test, expect } from '@playwright/test';
import { aroundEveryTest, button, field, headers, messages, open, rows, settled, stored, wrong, wrongUnder } from './support.mjs';

aroundEveryTest(test);

const radio = (page, name) => page.getByRole('radio', { name, exact: true });
const box = (page, name) => page.getByRole('checkbox', { name, exact: true });

async function choose(page, choice) {
    await choice.click();
    await expect(choice).toBeChecked();
    await settled(page);
}

test('the form starts with "Normal" chosen and no floor ticked, above the notices that are there', async ({ page }) => {
    await open(page, 'notice', 'Post a notice');

    await expect(radio(page, 'Normal')).toBeChecked();
    await expect(radio(page, 'Urgent')).not.toBeChecked();
    for (const floor of ['Ground floor', 'First floor', 'Second floor']) {
        await expect(box(page, floor)).not.toBeChecked();
    }
    await expect(field(page, 'Message')).toHaveJSProperty('tagName', 'TEXTAREA');
    await expect(field(page, 'Message')).toHaveValue('');

    await expect(page.getByRole('heading', { name: 'Notices', exact: true })).toBeVisible();
    expect(await headers(page)).toEqual(['Posted', 'Urgency', 'Floors', 'Message']);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first()).toContainText('The lift is checked on Monday morning.');
});

test('a click on the empty form says under the floors and under the message what is wrong', async ({ page }) => {
    await open(page, 'notice', 'Post a notice');

    await button(page, 'Post notice').click();

    await expect(wrongUnder(page, 'Floors')).toHaveText(/Tick at least one floor\.$/);
    await expect(wrongUnder(page, 'Message')).toHaveText(/Write a message\.$/);
    await expect(wrong(page)).toHaveCount(2);
    await expect(messages(page, 'success')).toHaveCount(0);
    expect(stored().notices).toHaveLength(1);
});

test('a message without a floor is turned down under the floors only', async ({ page }) => {
    await open(page, 'notice', 'Post a notice');

    await field(page, 'Message').fill('Fire drill at ten.');
    await button(page, 'Post notice').click();

    await expect(wrongUnder(page, 'Floors')).toHaveText(/Tick at least one floor\.$/);
    await expect(wrong(page)).toHaveCount(1);
    await expect(messages(page, 'success')).toHaveCount(0);
    expect(stored().notices).toHaveLength(1);
});

test('a floor without a message is turned down under the message only', async ({ page }) => {
    await open(page, 'notice', 'Post a notice');

    await choose(page, box(page, 'First floor'));
    await button(page, 'Post notice').click();

    await expect(wrongUnder(page, 'Message')).toHaveText(/Write a message\.$/);
    await expect(wrong(page)).toHaveCount(1);
    await expect(messages(page, 'success')).toHaveCount(0);
    expect(stored().notices).toHaveLength(1);
});

test('a notice with all it needs is posted, and it stands in the table at once', async ({ page }) => {
    await open(page, 'notice', 'Post a notice');

    await choose(page, radio(page, 'Urgent'));
    await choose(page, box(page, 'Ground floor'));
    await choose(page, box(page, 'Second floor'));
    await field(page, 'Message').fill('Fire drill at ten.');
    await button(page, 'Post notice').click();

    await expect(messages(page, 'success')).toHaveText('Notice posted for 2 floors.');
    await expect(wrong(page)).toHaveCount(0);
    expect(stored().notices).toHaveLength(2);
    expect(stored().notices[1]).toMatchObject({ urgency: 'urgent', floors: ['Ground floor', 'Second floor'], message: 'Fire drill at ten.' });

    await expect(rows(page)).toHaveCount(2);
    await expect(rows(page).filter({ hasText: 'Fire drill at ten.' })).toHaveCount(1);
});
