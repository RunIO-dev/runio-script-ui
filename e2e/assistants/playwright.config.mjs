import { delimiter, join } from 'node:path';
import { defineConfig, devices } from '@playwright/test';
import { PHP_SETTINGS_DIR } from '../tests/support.mjs';
import { ADDRESS, OWN_PROJECT, PORT, PROJECT, REPOSITORY, TEMP } from './folders.mjs';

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

// In a trial the tools were written by an assistant, and nobody has read them when they run
// here. So the server gets a fence: PHP may open files in the project and in a temp folder of
// its own only, it can start no program, and it can open no connection. The hand-written tools
// run inside the same fence, with the repository added, because they load the library from it.
// It is a fence and not a sandbox: PHP was not built to hold code back that wants out.
const MAY_OPEN = [PROJECT, TEMP, ...(PROJECT === OWN_PROJECT ? [REPOSITORY] : [])].join(delimiter);
const SWITCHED_OFF = [
    'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'mail', 'dl', 'putenv',
    'fsockopen', 'pfsockopen', 'stream_socket_client', 'stream_socket_server', 'stream_socket_pair', 'socket_create',
    'curl_init', 'curl_exec', 'curl_multi_exec',
].join(',');
const FENCE = [
    `open_basedir=${MAY_OPEN}`,
    `sys_temp_dir=${TEMP}`,
    `upload_tmp_dir=${TEMP}`,
    `session.save_path=${TEMP}`,
    `disable_functions=${SWITCHED_OFF}`,
    'allow_url_fopen=0',
    'allow_url_include=0',
].map((setting) => `-d ${JSON.stringify(setting)}`).join(' ');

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
        // script serves the tools. The command runs in this folder.
        command: `node prepare.mjs && php ${FENCE} -S 127.0.0.1:${PORT} -t ${JSON.stringify(join(PROJECT, 'public'))}`,
        env: { PHP_INI_SCAN_DIR },
        url: ADDRESS,
        reuseExistingServer: false,
        timeout: 30_000,
    },
});
