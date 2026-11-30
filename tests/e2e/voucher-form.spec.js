import { test, expect } from '@playwright/test';

const check = async (page, code, shop = 'e2e') => {
    await page.goto(`/${shop}/poukazka`);
    await page.getByLabel('Kód poukážky').fill(code);
    await page.getByRole('button', { name: 'Overiť zostatok' }).click();
};

test('active voucher shows balance, expiry and a masked code', async ({ page }) => {
    // Lowercase without dashes, the way people retype it from a card.
    await check(page, 'actvactvactv2345');

    const result = page.locator('section.result');
    await expect(result.locator('.balance')).toHaveText('30,00 €');
    await expect(result).toContainText('50,00 €');
    await expect(result).toContainText('31. 12. 2099');
    await expect(result.locator('.status')).toHaveText('Platná');
    await expect(result.locator('.code')).toHaveAttribute('aria-label', 'Kód končiaci na 2345');
    // The full code never comes back: not in the page, not in the field.
    await expect(page.locator('body')).not.toContainText('ACTVACTVACTV2345');
    await expect(page.getByLabel('Kód poukážky')).toHaveValue('');
});

test('typo keeps the typed code so only one character needs fixing', async ({ page }) => {
    await check(page, 'ACTV-ACTV-ACTV-234X');

    await expect(page.getByRole('alert')).toContainText('nenašli');
    await expect(page.getByLabel('Kód poukážky')).toHaveValue('ACTV-ACTV-ACTV-234X');
    await expect(page.locator('section.result')).toHaveCount(0);
});

test('empty submit asks for the code', async ({ page }) => {
    await check(page, '');
    await expect(page.locator('#code-error')).toHaveText('Zadajte kód poukážky.');
    await expect(page.getByLabel('Kód poukážky')).toHaveAttribute('aria-invalid', 'true');
});

for (const [code, status, note] of [
    ['BLCKBLCKBLCK2345', 'Zablokovaná', 'nedá sa použiť'],
    ['EXPREXPREXPR2345', 'Platnosť vypršala', 'Platnosť skončila'],
    ['USEDUSEDUSED2345', 'Vyčerpaná', 'už bola minutá'],
]) {
    test(`${status} voucher explains why it cannot be used`, async ({ page }) => {
        await check(page, code);
        await expect(page.locator('.status')).toHaveText(status);
        await expect(page.locator('.note')).toContainText(note);
    });
}

test("another shop's form does not reveal the voucher", async ({ page }) => {
    await check(page, 'ACTVACTVACTV2345', 'e2e-other');
    await expect(page.getByRole('alert')).toContainText('nenašli');
    await expect(page.locator('body')).not.toContainText('30,00 €');
});

test('unknown shop is a 404', async ({ page }) => {
    const response = await page.goto('/neexistuje/poukazka');
    expect(response.status()).toBe(404);
});

test('layout fits the screen without horizontal scroll', async ({ page }) => {
    await page.goto('/e2e/poukazka');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(0);

    const button = await page.getByRole('button', { name: 'Overiť zostatok' }).boundingBox();
    expect(button.height).toBeGreaterThanOrEqual(44); // touch target
});
