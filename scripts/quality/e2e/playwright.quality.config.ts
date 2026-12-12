import { defineConfig, devices } from '@playwright/test';

/**
 * QA page sweep (GATE 3) — a separate run from the e2e suite: its own server on 127.0.0.1:8124 and an isolated
 * sis_e2e_qa* database only (never sis, never sis.test). One sign-in through the real form, kept for the sweep.
 *
 *   QA_DB=sis_e2e_qa_c SIS_E2E_PASSWORD=… npx playwright test --config scripts/quality/e2e/playwright.quality.config.ts
 */
const QA_DB = process.env.QA_DB ?? '';
if (!/^sis_e2e_qa[a-z0-9_]*$/.test(QA_DB)) {
    throw new Error(`QA_DB «${QA_DB}» is not an isolated QA copy (sis_e2e_qa…).`);
}
const PORT = 8124;
const BASE_URL = `http://127.0.0.1:${PORT}`;
const AUTH = 'playwright/.auth/qa-admin.json';

export default defineConfig({
    testDir: '.',
    fullyParallel: false,
    workers: 1,
    timeout: 180_000,
    reporter: [['line'], ['json', { outputFile: '../../../test-results/qa-page-sweep-results.json' }]],
    use: { baseURL: BASE_URL, locale: 'ar-IQ', timezoneId: 'Asia/Baghdad', storageState: AUTH, trace: 'off', screenshot: 'only-on-failure' },
    projects: [
        { name: 'qa-setup', testMatch: /qa\.setup\.ts/, use: { storageState: { cookies: [], origins: [] } } },
        { name: 'desktop', testMatch: /page-sweep\.spec\.ts/, dependencies: ['qa-setup'], use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
        { name: 'mobile', testMatch: /page-sweep\.spec\.ts/, dependencies: ['qa-setup'], use: { ...devices['Pixel 7'] } },
    ],
    webServer: {
        command: `php -S 127.0.0.1:${PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: '../../../public',
        url: `${BASE_URL}/up`,
        reuseExistingServer: false,
        timeout: 60_000,
        stdout: 'ignore',
        stderr: 'ignore',
        env: {
            ...(process.env as Record<string, string>),
            DB_CONNECTION: 'pgsql',
            DB_DATABASE: QA_DB,
            SIS_DESTRUCTIVE_ALLOWED_DATABASES: QA_DB,
            APP_URL: BASE_URL,
            SESSION_DRIVER: 'file',
            QUEUE_CONNECTION: 'sync',
            MAIL_MAILER: 'log',
            SECURITY_OPS_BOOTSTRAP_ENABLED: 'false',
        },
    },
});
