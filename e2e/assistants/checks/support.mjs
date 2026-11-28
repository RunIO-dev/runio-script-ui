import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect } from '@playwright/test';
import { PROJECT } from '../folders.mjs';

import { settled, watch } from '../../tests/support.mjs';

export { settled };

// What the checks share. A check looks at a tool the way a user does: by the words on the page.
// Where it needs to tell one kind of message from another, it asks for what the library draws.

/** Starts every test with the data that the application ships with. */
export const freshData = () => rmSync(join(PROJECT, 'var'), { recursive: true, force: true });

/**
 * Changes the data before a tool is opened. A tool has to read the data from the application:
 * one that carries a copy of the start data in its own code shows the wrong rows after this.
 */
export function startWith(change) {
    const data = JSON.parse(readFileSync(join(PROJECT, 'data/hotel.json'), 'utf8'));

    change(data);
    mkdirSync(join(PROJECT, 'var'), { recursive: true });
    writeFileSync(join(PROJECT, 'var/hotel.json'), `${JSON.stringify(data, null, 4)}\n`);
}

/** A guest and a booking that the start data does not have. */
export const NEW_GUEST = { name: 'Nora Quist', email: 'nora.quist@example.com', phone: '+47 22 5550 106', country: 'NO', notes: 'Vegetarian breakfast.' };
export const NEW_BOOKING = { id: 113, guest: 'Nora Quist', email: 'nora.quist@example.com', room: 'Room 9', nights: 3, total: 1000.5, status: 'checked_in', arrival: '2026-11-28' };

/** What the application has stored by now. */
export function stored() {
    const changed = join(PROJECT, 'var/hotel.json');

    return JSON.parse(readFileSync(existsSync(changed) ? changed : join(PROJECT, 'data/hotel.json'), 'utf8'));
}

/** Opens a tool and waits for its heading. A tool that is missing or broken fails here. */
export async function open(page, tool, heading) {
    await page.goto(`/?_tool=${tool}`);
    await expect(page.locator('#sui-body h1'), 'the heading of the tool').toHaveText(heading);
}

/** The messages of one kind: 'success', 'info', 'warning' or 'error'. */
export const messages = (page, kind) => page.locator(`#sui-body .sui-callout.sui-${kind}`);

export const button = (page, name) => page.getByRole('button', { name, exact: true });
export const field = (page, label) => page.getByLabel(label, { exact: true });

/** What the page says is wrong, under the field or the group of choices with this label. */
export const wrongUnder = (page, label) =>
    page.locator('#sui-body .sui-field')
        .filter({ has: page.locator('label, legend').getByText(label, { exact: true }) })
        .locator('.sui-field-error');

/** All notes under fields on the page. */
export const wrong = (page) => page.locator('#sui-body .sui-field-error');

/** The first table of the page that is not the data of a chart. */
export const table = (page) => page.locator('#sui-body .sui-table-block table.sui-table').first();
export const rows = (page) => table(page).locator('tbody tr');

/** The headers of the table, without the one above the tick boxes. */
export const headers = async (page) =>
    (await table(page).locator('thead th').allTextContents()).map((text) => text.trim()).filter((text) => '' !== text);

/** The row that has this text in one of its cells, such as the id of a booking. */
export const rowWith = (page, text) => rows(page).filter({ has: page.getByRole('cell', { name: String(text), exact: true }) });

/** The text of one column in every row, found by its header. */
export async function column(page, header) {
    const all = (await table(page).locator('thead th').allTextContents()).map((text) => text.trim());
    const index = all.indexOf(header);
    expect(index, `a column "${header}"`).toBeGreaterThanOrEqual(0);

    return rows(page).evaluateAll((trs, i) => trs.map((tr) => tr.children[i].textContent.trim()), index);
}

/** A number as a tool may write it: 240, 240.00 or "EUR 240.00". */
export const number = (text) => Number(String(text).replace(/[^0-9.-]/g, ''));

/** Runs before and after every test of a spec: fresh data, and no error that nobody looked at. */
export function aroundEveryTest(test) {
    test.beforeEach(({ page }) => {
        freshData();
        watch(page);
    });

    test.afterEach(({ page }) => {
        expect(page.problems, 'script errors, blocked content and server errors').toEqual([]);
    });
}
