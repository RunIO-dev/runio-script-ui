import { test, expect } from '@playwright/test';
import { aroundEveryTest, button, column, field, headers, messages, open, rowWith, rows, settled, stored, table } from './support.mjs';

aroundEveryTest(test);

const GUEST = 'lena.maurer@example.com';
const question = (page) => page.locator('#sui-body').getByText('Cancel 2 bookings?', { exact: true });
const status = (id) => stored().bookings.find((booking) => booking.id === id).status;

/** Opens the tool and types the email of a guest who has three bookings that can be cancelled. */
async function find(page) {
    await open(page, 'cancel', 'Cancel bookings');
    await field(page, 'Guest email').fill(GUEST);
    await page.keyboard.press('Enter');
    await expect(rows(page)).toHaveCount(3);
}

async function tick(page, id) {
    const box = rowWith(page, id).getByRole('checkbox');

    await box.click();
    await expect(box).toBeChecked();
    await settled(page);
}

test('without an email the page asks for one and shows no table', async ({ page }) => {
    await open(page, 'cancel', 'Cancel bookings');

    await expect(messages(page, 'info')).toHaveText('Type a guest email.');
    await expect(table(page)).toHaveCount(0);
});

test('with an email the bookings of that guest that are still booked are listed, each with a tick box', async ({ page }) => {
    await find(page);

    expect(await headers(page)).toEqual(['Booking', 'Room', 'Arrival']);
    expect((await column(page, 'Booking')).sort()).toEqual(['101', '102', '103']);
    await expect(rows(page).getByRole('checkbox')).toHaveCount(3);
    await expect(messages(page, 'info')).toHaveCount(0);
});

test('the button asks first, and "Keep them" cancels nothing', async ({ page }) => {
    await find(page);
    await tick(page, 101);
    await tick(page, 103);

    await button(page, 'Cancel ticked bookings').click();

    await expect(question(page)).toBeVisible();
    await expect(button(page, 'Yes, cancel')).toBeVisible();
    expect([status(101), status(102), status(103)], 'nothing is cancelled before the answer').toEqual(['booked', 'booked', 'booked']);

    await button(page, 'Keep them').click();

    await expect(question(page)).toHaveCount(0);
    await expect(rows(page)).toHaveCount(3);
    await expect(messages(page, 'success')).toHaveCount(0);
    expect([status(101), status(102), status(103)]).toEqual(['booked', 'booked', 'booked']);
});

test('"Yes, cancel" cancels the ticked bookings, says so and shows what is left', async ({ page }) => {
    await find(page);
    await tick(page, 101);
    await tick(page, 103);

    await button(page, 'Cancel ticked bookings').click();
    await expect(question(page)).toBeVisible();
    await button(page, 'Yes, cancel').click();

    await expect(messages(page, 'success')).toHaveText('Cancelled 2 bookings.');
    await expect(rows(page)).toHaveCount(1);
    expect(await column(page, 'Booking')).toEqual(['102']);
    expect([status(101), status(102), status(103)]).toEqual(['cancelled', 'booked', 'cancelled']);
});
