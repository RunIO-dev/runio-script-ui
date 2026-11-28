import { delimiter, join } from 'node:path';
import { defineConfig, devices } from '@playwright/test';
import { PHP_SETTINGS_DIR } from '../tests/support.mjs';
import { ADDRESS, PORT, PROJECT } from './folders.mjs';

// The checks of the trial with AI assistants: one spec for each task. They are a suite of their
// own, because they look at another application than the other suites do.
//
//     npx playwright test -c assistants
//
// That run checks the hand-written tools in solutions/, which shows that every check can be met.
// run.mjs starts the same specs for a project that an assistant worked in, one task at a time,
// and names that project in ASSISTANTS_PROJECT.

// PHP reads the settings in php/ after its own, as it does for the other suites.
const PHP_INI_SCAN_DIR = `${process.env.PHP_INI_SCAN_DIR ?? ''}${delimiter}${PHP_SETTINGS_DIR}`;

export default defineConfig({
    testDir: './checks',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 60_000,
    expect: { timeout: 5_000 },
    forbidOnly: !!process.env.CI,
    reporter: [['list']],
    use: {
        baseURL: ADDRESS,
        colorScheme: 'light',
        trace: 'off',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        // The application as a web server would run it: public/ is the web root, and its one
        // script serves the tools. Sessions go to the system temp folder. The command runs in this folder.
        command: `node prepare.mjs && php -d session.save_path= -S 127.0.0.1:${PORT} -t ${JSON.stringify(join(PROJECT, 'public'))}`,
        env: { PHP_INI_SCAN_DIR },
        url: ADDRESS,
        reuseExistingServer: false,
        timeout: 30_000,
    },
});
