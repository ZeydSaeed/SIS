// QA — run the existing Playwright suite against an isolated sis_e2e_qa* copy (never sis / sis.test).
// The persona password is read from a file (never the command line):
//   node scripts/quality/run-e2e.mjs <password-file> <sis_e2e_qa_db> [playwright args…]
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const [passwordFile, db, ...args] = process.argv.slice(2);
if (!passwordFile || !/^sis_e2e_qa[a-z0-9_]*$/.test(db ?? '')) {
    console.error('usage: run-e2e.mjs <password-file> <sis_e2e_qa…> [args]');
    process.exit(2);
}
// E2E_DB drives the e2e suite, QA_DB the QA page sweep (scripts/quality/e2e/playwright.quality.config.ts).
const env = { ...process.env, E2E_DB: db, QA_DB: db, SIS_E2E_PASSWORD: readFileSync(passwordFile, 'utf8').trim() };
const run = spawnSync('npx', ['playwright', 'test', ...args], { stdio: 'inherit', env, shell: true });
process.exit(run.status ?? 1);
