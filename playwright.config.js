import { defineConfig, devices } from '@playwright/test';
import { resolve } from 'node:path';

// Own SQLite file and port, so the e2e run never touches the dev database or a server on :8000.
const db = resolve('database/e2e.sqlite');
export const env = {
    ...process.env,
    APP_ENV: 'testing',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: db,
    SESSION_DRIVER: 'file',
    // No form rate limit here: every test posts from 127.0.0.1. The limit itself is covered by phpunit.
    CACHE_STORE: 'array',
};

export default defineConfig({
    testDir: 'tests/e2e',
    globalSetup: './tests/e2e/global-setup.js',
    use: {
        baseURL: 'http://127.0.0.1:8001',
    },
    projects: [
        // Bundled Chromium by default; PW_CHANNEL=msedge (or chrome) reuses an installed browser.
        { name: 'desktop', use: { ...devices['Desktop Chrome'], channel: process.env.PW_CHANNEL } },
        { name: 'mobile', use: { ...devices['Pixel 7'], channel: process.env.PW_CHANNEL } },
    ],
    webServer: {
        // --no-reload keeps the env vars above in the worker (serve strips them otherwise).
        command: 'php artisan serve --host=127.0.0.1 --port=8001 --no-reload',
        url: 'http://127.0.0.1:8001/up',
        env,
        reuseExistingServer: false,
    },
});
