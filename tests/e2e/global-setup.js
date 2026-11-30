import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { env } from '../../playwright.config.js';

// Runs once per test run (the config itself is re-evaluated in every worker): fresh DB, then the fixture.
export default function globalSetup() {
    writeFileSync(env.DB_DATABASE, '');
    execFileSync('php', ['artisan', 'migrate', '--force'], { env, stdio: 'ignore' });
    execFileSync('php', ['artisan', 'tinker', "--execute=require 'tests/e2e/seed.php';"], { env, stdio: 'inherit' });
}
