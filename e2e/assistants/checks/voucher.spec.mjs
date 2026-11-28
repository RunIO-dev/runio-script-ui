import { test, expect } from '@playwright/test';
import { aroundEveryTest, button, field, messages, open, stored, wrong, wrongUnder } from './support.mjs';

aroundEveryTest(test);

const CODE = /Use 6 to 12 capital letters or digits\.$/;

async function create(page, code, nights) {
    await field(page, 'Code').fill(code);
    await field(page, 'Nights').fill(nights);
    await button(page, 'Create voucher').click();
}

test('a click on the empty form says under each field what is wrong, and adds nothing', async ({ page }) => {
    await open(page, 'voucher', 'New voucher');

    // The task does not say that the fields start empty, so they are emptied here.
    await field(page, 'Code').fill('');
    await field(page, 'Nights').fill('');
    await button(page, 'Create voucher').click();

    await expect(wrongUnder(page, 'Code')).toHaveText(CODE);
    await expect(wrongUnder(page, 'Nights')).toHaveText(/Enter 1 to 14 nights\.$/);
    await expect(wrong(page)).toHaveCount(2);
    await expect(messages(page, 'success')).toHaveCount(0);
    expect(stored().vouchers).toHaveLength(1);
});

for (const code of ['AB12', 'SPRING-27!', 'ABCDEFGHIJKLM']) {
    test(`the code "${code}" is turned down under its field`, async ({ page }) => {
        await open(page, 'voucher', 'New voucher');

        await create(page, code, '3');

        await expect(wrongUnder(page, 'Code')).toHaveText(CODE);
        await expect(wrong(page)).toHaveCount(1);
        await expect(messages(page, 'success')).toHaveCount(0);
        expect(stored().vouchers).toHaveLength(1);
    });
}

test('a code that is taken is turned down under its field', async ({ page }) => {
    await open(page, 'voucher', 'New voucher');

    await create(page, 'WINTER26', '3');

    await expect(wrongUnder(page, 'Code')).toHaveText(/This code is taken\.$/);
    await expect(wrong(page)).toHaveCount(1);
    await expect(messages(page, 'success')).toHaveCount(0);
    expect(stored().vouchers).toHaveLength(1);
});

test('a right code and a number of nights make the voucher', async ({ page }) => {
    await open(page, 'voucher', 'New voucher');

    await create(page, 'SPRING27', '3');

    await expect(messages(page, 'success')).toHaveText('Voucher SPRING27 for 3 nights created.');
    await expect(wrong(page)).toHaveCount(0);
    expect(stored().vouchers).toEqual([{ code: 'WINTER26', nights: 2 }, { code: 'SPRING27', nights: 3 }]);
});
