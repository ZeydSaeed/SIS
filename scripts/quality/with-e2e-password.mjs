// QA — run one command with SIS_E2E_PASSWORD read from a file (never on the command line), against a sis_e2e_qa* copy.
//   node scripts/quality/with-e2e-password.mjs <password-file> <sis_e2e_qa_db> <command> [args…]
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const [passwordFile, db, cmd, ...args] = process.argv.slice(2);
if (!passwordFile || !cmd || !/^sis_e2e_qa[a-z0-9_]*$/.test(db ?? '')) {
    console.error('usage: with-e2e-password.mjs <password-file> <sis_e2e_qa…> <command> [args]');
    process.exit(2);
}
const env = {
    ...process.env,
    DB_CONNECTION: 'pgsql',
    DB_DATABASE: db,
    SIS_DESTRUCTIVE_ALLOWED_DATABASES: db,
    E2E_DB: db,
    QA_DB: db,
    SIS_E2E_PASSWORD: readFileSync(passwordFile, 'utf8').trim(),
};
const run = spawnSync(cmd, args, { stdio: 'inherit', env, shell: true });
process.exit(run.status ?? 1);
