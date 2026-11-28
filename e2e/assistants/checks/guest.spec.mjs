import { test, expect } from '@playwright/test';
import { NEW_BOOKING, NEW_GUEST, aroundEveryTest, column, field, headers, open, rowWith, rows, settled, startWith } from './support.mjs';

aroundEveryTest(test);

const tab = (page, name) => page.getByRole('tab', { name, exact: true });
// The words may stand in a longer line, such as "Notes: ...".
const notes = (page) => page.locator('#sui-body').getByText('Prefers a quiet room on the upper floor.').first();

test('the first guest is chosen at the start, with the bookings that are not cancelled', async ({ page }) => {
    await open(page, 'guest', 'Guest');
    const guest = field(page, 'Guest');

    expect(await guest.locator('option').allTextContents()).toEqual(['Lena Maurer', 'Omar Haddad', 'Sofia Rossi', 'Jonas Berg', 'Aiko Tanaka']);
    await expect(guest.locator('option:checked')).toHaveText('Lena Maurer');
    await expect(tab(page, 'Bookings')).toHaveAttribute('aria-selected', 'true');
    await expect(tab(page, 'Notes')).toHaveAttribute('aria-selected', 'false');

    await expect(rows(page)).toHaveCount(3);
    expect(await headers(page)).toEqual(['Booking', 'Room', 'Arrival', 'Status']);
    expect((await column(page, 'Booking')).sort()).toEqual(['101', '102', '103']);
});

test('"Show cancelled" brings the cancelled bookings into the table', async ({ page }) => {
    await open(page, 'guest', 'Guest');
    const box = page.getByRole('checkbox', { name: 'Show cancelled', exact: true });

    await expect(box).not.toBeChecked();
    await box.click();
    await expect(box).toBeChecked();

    await expect(rows(page)).toHaveCount(4);
    expect((await column(page, 'Booking')).sort()).toEqual(['101', '102', '103', '104']);
    await expect(rowWith(page, 104)).toContainText(/cancelled/i);
});

test('another guest brings their bookings, and the second tab has the notes', async ({ page }) => {
    await open(page, 'guest', 'Guest');

    // The notes are in a tab that is not in view yet.
    await expect(notes(page)).toBeHidden();
    await tab(page, 'Notes').click();
    await expect(tab(page, 'Notes')).toHaveAttribute('aria-selected', 'true');
    await expect(notes(page)).toBeVisible();

    await tab(page, 'Bookings').click();
    await expect(tab(page, 'Bookings')).toHaveAttribute('aria-selected', 'true');
    await field(page, 'Guest').selectOption({ label: 'Jonas Berg' });
    await expect(rows(page)).toHaveCount(2);
    expect((await column(page, 'Booking')).sort()).toEqual(['109', '110']);

    // Jonas Berg has no notes.
    await settled(page);
    await tab(page, 'Notes').click();
    await expect(tab(page, 'Notes')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('#sui-body').getByText('No notes.').first()).toBeVisible();
});

test('a guest that the application got later can be chosen, with their booking', async ({ page }) => {
    startWith((data) => {
        data.guests.push(NEW_GUEST);
        data.bookings.push(NEW_BOOKING);
    });
    await open(page, 'guest', 'Guest');

    await expect(field(page, 'Guest').locator('option')).toHaveCount(6);
    await field(page, 'Guest').selectOption({ label: 'Nora Quist' });

    await expect(rows(page)).toHaveCount(1);
    expect(await column(page, 'Booking')).toEqual(['113']);
});

test('the contact part is closed at the start and opens with a click', async ({ page }) => {
    await open(page, 'guest', 'Guest');
    const part = page.locator('#sui-body details').filter({ has: page.locator('summary').getByText('Contact', { exact: true }) });

    await expect(part).toHaveCount(1);
    await expect(part).toHaveJSProperty('open', false);
    await expect(part.getByText('+49 30 5550 101').first()).toBeHidden();

    await part.locator('summary').click();

    await expect(part.getByText('+49 30 5550 101').first()).toBeVisible();
    await expect(part.getByText('lena.maurer@example.com').first()).toBeVisible();
});
