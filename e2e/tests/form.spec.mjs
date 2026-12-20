import { test, expect } from '@playwright/test';
import { markDocument, sameDocument, settled, watch } from './support.mjs';
import { posts } from './reports.mjs';

// The pages of these tests are e2e/tools/test-form.php (a list outside a form, six inputs inside
// it, the button "Show orders", a button "Elsewhere" and a line that says what the tool got) and
// e2e/tools/test-form-refresh.php (a form on a page that runs again by itself).
const got = (page) => page.locator('#sui-body > .sui-note');
const box = (page) => page.locator('[data-sui-form="show-orders"]');
const send = (page) => page.getByRole('button', { name: 'Show orders' });

/** Changes every input of the form, the way a user does. */
async function fillTheForm(page) {
    await page.getByLabel('Customer').fill('Ava');
    await page.getByLabel('Status').selectOption('paid');
    await page.getByLabel('Amount').fill('12');
    await page.getByLabel('Urgent').check();
    await page.getByLabel('green').check();
    await page.getByLabel('Notes').fill('one\ntwo');
}

test.beforeEach(({ page }) => {
    watch(page);
});

test.afterEach(({ page }) => {
    expect(page.problems, 'script errors, blocked content and server errors').toEqual([]);
});

test('a change inside the form runs nothing, and its button sends all of it in one run', async ({ page }) => {
    await page.goto('/test-form');
    await markDocument(page);
    const sent = posts(page);

    await fillTheForm(page);
    // Leaving the last field would run the page outside a form.
    await page.getByLabel('Region').focus();
    await page.waitForTimeout(400);
    expect(sent.runs, 'no run while the form is filled in').toHaveLength(0);
    await expect(got(page)).toHaveText('Got: North | - | any | - | not urgent | - | -');

    await send(page).click();
    await expect(got(page)).toHaveText('Got: North | Ava | paid | 12 | urgent | green | one/two');
    await expect(page.getByText('Sent.')).toBeVisible();
    expect(sent.runs).toHaveLength(1);
    expect(await sameDocument(page)).toBe(true);

    // The box shows which inputs the button sends.
    await expect(box(page)).toHaveAttribute('role', 'group');
    await expect(page.getByRole('group', { name: 'Show orders' })).toBeVisible();
});

test('Enter in a line of the form presses its button', async ({ page }) => {
    await page.goto('/test-form');
    const sent = posts(page);

    await page.getByLabel('Customer').fill('Ben');
    await page.getByLabel('Customer').press('Enter');

    await expect(got(page)).toHaveText('Got: North | Ben | any | - | not urgent | - | -');
    await expect(page.getByText('Sent.')).toBeVisible();
    expect(sent.runs).toHaveLength(1);
});

test('a run that starts outside the form keeps what was typed in it, and sends none of it', async ({ page }) => {
    await page.goto('/test-form');

    await fillTheForm(page);
    await page.getByLabel('Region').selectOption('South');
    await settled(page);

    await expect(got(page), 'the tool got the new region and nothing of the form').toHaveText('Got: South | - | any | - | not urgent | - | -');
    await expect(page.getByLabel('Customer')).toHaveValue('Ava');
    await expect(page.getByLabel('Status')).toHaveValue('paid');
    await expect(page.getByLabel('Amount')).toHaveValue('12');
    await expect(page.getByLabel('Urgent')).toBeChecked();
    await expect(page.getByLabel('green')).toBeChecked();
    await expect(page.getByLabel('Notes')).toHaveValue('one\ntwo');

    // Another button sends nothing of the form either.
    await page.getByRole('button', { name: 'Elsewhere' }).click();
    await expect(page.getByText('Pressed elsewhere.')).toBeVisible();
    await expect(got(page)).toHaveText('Got: South | - | any | - | not urgent | - | -');
    await expect(page.getByLabel('Customer')).toHaveValue('Ava');

    await send(page).click();
    await expect(got(page)).toHaveText('Got: South | Ava | paid | 12 | urgent | green | one/two');

    // A reload starts from what was sent.
    await page.getByLabel('Customer').fill('Cleo');
    await page.reload();
    await expect(page.getByLabel('Customer')).toHaveValue('Ava');
    await expect(got(page)).toHaveText('Got: South | Ava | paid | 12 | urgent | green | one/two');
});

test('what is changed in the form while a run of the page is on its way is not lost', async ({ page }) => {
    await page.goto('/test-form');

    // The answer to the change of the region is held back until the user has changed the form.
    let release;
    const held = new Promise((resolve) => { release = resolve; });
    await page.route('**/test-form', async (route) => {
        if ('POST' === route.request().method()) await held;
        await route.continue();
    });

    await page.getByLabel('Region').selectOption('South');
    // Typed, then left; a list, a tick box and an option chosen: none of them has the focus at the end.
    await page.getByLabel('Customer').pressSequentially('Dana');
    await page.getByLabel('Status').selectOption('shipped');
    await page.getByLabel('Urgent').check();
    await page.getByLabel('blue').check();
    await page.getByLabel('Amount').fill('7');
    release();
    await settled(page);

    await expect(got(page)).toHaveText('Got: South | - | any | - | not urgent | - | -');
    await expect(page.getByLabel('Customer')).toHaveValue('Dana');
    await expect(page.getByLabel('Status')).toHaveValue('shipped');
    await expect(page.getByLabel('Urgent')).toBeChecked();
    await expect(page.getByLabel('blue')).toBeChecked();
    await expect(page.getByLabel('Amount')).toHaveValue('7');

    // And the press sends what the user sees.
    await page.unrouteAll();
    await send(page).click();
    await expect(got(page)).toHaveText('Got: South | Dana | shipped | 7 | urgent | blue | -');
});

test('a page that runs again by itself keeps what was typed in a form, and does not send it', async ({ page }) => {
    await page.goto('/test-form-refresh');
    const sent = posts(page);

    await page.getByLabel('Customer').fill('Eve');
    // Out of the field, and out of the way: the page runs again once the user rests.
    await page.locator('h1').click();
    await expect.poll(() => sent.runs.length, { timeout: 15_000 }).toBeGreaterThan(0);
    await settled(page);

    expect(sent.runs[0].headers()['x-script-ui']).toBe('refresh');
    await expect(got(page)).toHaveText('Got: -');
    await expect(page.getByLabel('Customer')).toHaveValue('Eve');

    await page.getByRole('button', { name: 'Search' }).click();
    await expect(got(page)).toHaveText('Got: Eve');
});

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('another button keeps what was typed in the form, and the button of the form sends it', async ({ page }) => {
        await page.goto('/test-form');

        await page.getByLabel('Customer').fill('Finn');
        await page.getByLabel('Urgent').check();
        await page.getByRole('button', { name: 'Elsewhere' }).click();

        await expect(page.getByText('Pressed elsewhere.')).toBeVisible();
        await expect(got(page)).toHaveText('Got: North | - | any | - | not urgent | - | -');
        await expect(page.getByLabel('Customer')).toHaveValue('Finn');
        await expect(page.getByLabel('Urgent')).toBeChecked();

        await send(page).click();
        await expect(got(page)).toHaveText('Got: North | Finn | any | - | urgent | - | -');
    });

    test('Enter in a line of the form runs the page and sends nothing', async ({ page }) => {
        await page.goto('/test-form');

        await page.getByLabel('Customer').fill('Gus');
        await page.getByLabel('Customer').press('Enter');
        await page.waitForLoadState();

        await expect(got(page)).toHaveText('Got: North | - | any | - | not urgent | - | -');
        await expect(page.getByLabel('Customer')).toHaveValue('Gus');
    });
});
