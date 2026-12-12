import { expect, test as setup } from '@playwright/test';

/** Signs the school admin persona in through the real form on the QA server and keeps the session for the sweep. */
setup('sign in: admin (QA)', async ({ page }) => {
    const password = process.env.SIS_E2E_PASSWORD ?? '';
    expect(password.length, 'SIS_E2E_PASSWORD').toBeGreaterThanOrEqual(12);
    await page.goto('/login');
    await page.locator('input[name="email"]').fill('e2e-admin@sis.test');
    await page.locator('input[name="password"]').fill(password);
    await page.locator('[data-test="login-button"]').click();
    await expect(page).not.toHaveURL(/\/login(\?|$)/, { timeout: 60_000 });
    await page.context().storageState({ path: 'playwright/.auth/qa-admin.json' });
});
