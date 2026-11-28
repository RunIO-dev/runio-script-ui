import { fileURLToPath } from 'node:url';
import { test, expect } from '@playwright/test';
import { aroundEveryTest, field, messages, open, rows, stored, table } from './support.mjs';

aroundEveryTest(test);

/** Three guests under the line "name,email,country". */
const FILE = fileURLToPath(new URL('../files/guests.csv', import.meta.url));
const importing = (page) => page.getByRole('button', { name: /^Import \d+ guests$/ });

async function upload(page) {
    await open(page, 'import', 'Import guests');
    await field(page, 'Guests as CSV').setInputFiles(FILE);
    await expect(rows(page)).toHaveCount(3);
}

test('the file field takes CSV files, and there is nothing to import before a file is there', async ({ page }) => {
    await open(page, 'import', 'Import guests');

    await expect(field(page, 'Guests as CSV')).toHaveAttribute('type', 'file');
    await expect(field(page, 'Guests as CSV')).toHaveAttribute('accept', /csv/i);
    await expect(importing(page)).toHaveCount(0);
    await expect(table(page)).toHaveCount(0);
});

test('an uploaded file is shown as a table, with a button that says how many guests it has', async ({ page }) => {
    await upload(page);

    await expect(table(page)).toContainText('Mara Lind');
    await expect(table(page)).toContainText('tarek.mansour@example.com');
    await expect(importing(page)).toHaveText('Import 3 guests');
    expect(stored().guests, 'nothing is imported before the click').toHaveLength(5);
});

test('the import adds the guests, says so and takes the file out of the field', async ({ page }) => {
    await upload(page);

    await importing(page).click();

    await expect(messages(page, 'success')).toHaveText('Imported 3 guests.');
    expect(stored().guests.slice(5).map(({ name, email, country }) => [name, email, country])).toEqual([
        ['Mara Lind', 'mara.lind@example.com', 'NO'],
        ['Tarek Mansour', 'tarek.mansour@example.com', 'AE'],
        ['Ines Costa', 'ines.costa@example.com', 'PT'],
    ]);
    await expect(importing(page)).toHaveCount(0);
    await expect(table(page)).toHaveCount(0);

    // The file is gone for good, not only out of sight: a page view later there is still nothing to import.
    await page.reload();
    await expect(page.locator('#sui-body h1')).toHaveText('Import guests');
    await expect(importing(page)).toHaveCount(0);
    await expect(table(page)).toHaveCount(0);
    expect(stored().guests).toHaveLength(8);
});
