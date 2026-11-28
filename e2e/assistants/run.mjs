import { spawn, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { APPLICATION, REPOSITORY, TASKS, TASKS_DIR } from './folders.mjs';

// The trial: what an AI assistant writes when it is asked for a tool, with the help for
// assistants and without it. README.md in this folder says what is compared, and how to read
// the result.
//
//     node assistants/run.mjs ask       asks the assistants. This costs money
//     node assistants/run.mjs check     runs the checks on what they wrote
//     node assistants/run.mjs report    prints the counts and writes results.json
//
// "ask" goes on where it stopped: a task that has an answer is not asked again. To start a new
// trial, delete the work folder.
//
// It needs Claude Code (the command "claude", logged in), Composer, git and tar. It was written
// for Claude Code 2.1.332; the options that keep a run apart from the person who starts it
// are the ones below.

const E2E = fileURLToPath(new URL('../', import.meta.url));
const RESULTS = fileURLToPath(new URL('./results.json', import.meta.url));

/** Where the projects of the runs are made. Not in the repository: an assistant reads what lies around it. */
const WORK = process.env.ASSISTANTS_WORK ?? join(tmpdir(), 'script-ui-assistants');
const ONLY = process.env.ASSISTANTS_ONLY ? process.env.ASSISTANTS_ONLY.split(',') : TASKS;
/** How many assistants work at the same time. */
const AT_ONCE = Number(process.env.ASSISTANTS_AT_ONCE ?? 3);
const MINUTES = 15;

/** The last commit before the help for assistants: the same library, without the page and the lines. */
const BEFORE = 'c7b22eb2be17c5232542f1d6ca8010c88f8e1985';
const PAGE = 'vendor/runio/script-ui/docs/on-one-page.md';

// What is compared. The code of the library is the same in all three.
const SETUPS = [
    { id: 'before', ref: BEFORE, lines: false },
    // The page is in the package, and the README names it at its top. Nothing is set up.
    { id: 'page', ref: 'HEAD', lines: false },
    // The page, and the lines that the README gives for AGENTS.md or CLAUDE.md.
    { id: 'lines', ref: 'HEAD', lines: true },
];

const read = (file) => JSON.parse(readFileSync(file, 'utf8'));
const write = (file, value) => writeFileSync(file, `${JSON.stringify(value, null, 2)}\n`);

function command(name, args, options = {}) {
    const done = spawnSync(name, args, { encoding: 'utf8', maxBuffer: 512 * 1024 * 1024, ...options });

    if (0 !== done.status) {
        throw new Error(`"${name} ${args.join(' ')}" failed.\n${done.stderr || done.stdout || done.error}`);
    }

    return done.stdout;
}

/**
 * What the trial started with: the commit, the models, the tasks and the most a run may cost.
 * It is written once. A later "ask", "check" or "report" reads it, so a setting that changed
 * in between cannot give an answer to another run than the one that was asked.
 */
function trial() {
    const file = join(WORK, 'trial.json');

    if (!existsSync(file)) {
        // The folder is for whoever starts the trial only: code that an assistant wrote runs from it.
        mkdirSync(WORK, { recursive: true, mode: 0o700 });
        // The tasks, the checks and the application are read from the folder, and the library
        // from the commit. Only a clean checkout makes the commit say what ran.
        if ('' !== command('git', ['-C', REPOSITORY, 'status', '--porcelain']).trim()) {
            throw new Error('The repository has changes that are not committed. Commit them first: the trial names the commit it ran with.');
        }
        write(file, {
            started: new Date().toISOString().slice(0, 10),
            commit: command('git', ['-C', REPOSITORY, 'rev-parse', 'HEAD']).trim(),
            before: BEFORE,
            claudeCode: command('claude', ['--version']).trim(),
            models: (process.env.ASSISTANTS_MODELS ?? 'claude-sonnet-5-5,claude-haiku-5-5').split(','),
            tasks: TASKS,
            budget: process.env.ASSISTANTS_BUDGET ?? '1.00',
        });
    }

    if (process.getuid && statSync(WORK).uid !== process.getuid()) {
        throw new Error(`${WORK} belongs to another user. Choose a folder of your own with ASSISTANTS_WORK.`);
    }

    const started = read(file);
    for (const [name, value] of [['ASSISTANTS_MODELS', started.models.join(',')], ['ASSISTANTS_BUDGET', started.budget]]) {
        if (name in process.env && process.env[name] !== value) {
            throw new Error(`This trial was started with ${name}=${value}. Delete ${WORK} to start another one.`);
        }
    }

    return started;
}

/**
 * Every run of the trial: one for each task, each setup and each model. The number is all an
 * assistant sees of it, in the name of its folder.
 */
function runsOf({ tasks = TASKS, models }) {
    return tasks.flatMap((task) => SETUPS.flatMap((setup) => models.map((model) => ({ task, setup: setup.id, model }))))
        .map((run, index) => ({ number: String(index + 1).padStart(3, '0'), ...run }));
}

const folderOf = (run) => join(WORK, 'runs', run.number);

/**
 * The application with the library installed, as a run starts with it. The library is what
 * Composer would download: "git archive" leaves out tests, examples and the website.
 */
function template(setup) {
    const folder = join(WORK, 'templates', setup.id);
    const project = join(folder, 'project');

    if (existsSync(join(project, 'vendor/autoload.php'))) {
        return project;
    }

    rmSync(folder, { recursive: true, force: true });
    mkdirSync(join(folder, 'package'), { recursive: true });
    const archive = spawnSync('git', ['-C', REPOSITORY, 'archive', '--format=tar', setup.ref], { maxBuffer: 512 * 1024 * 1024 });
    if (0 !== archive.status) {
        throw new Error(`git archive ${setup.ref} failed.\n${archive.stderr}`);
    }
    command('tar', ['-x', '-C', join(folder, 'package')], { input: archive.stdout, encoding: 'buffer' });

    // Composer installs it from the folder beside the project, as a copy. Afterwards the
    // project says what any project says: that it requires the library.
    cpSync(APPLICATION, project, { recursive: true });
    const own = readFileSync(join(project, 'composer.json'), 'utf8');
    write(join(project, 'composer.json'), {
        ...JSON.parse(own),
        repositories: [{ type: 'path', url: '../package', options: { symlink: false, versions: { 'runio/script-ui': '0.2.0' } } }],
    });
    command('composer', ['install', '--no-interaction', '--no-progress', '--quiet'], { cwd: project });
    writeFileSync(join(project, 'composer.json'), own);

    return project;
}

/** The lines that the README of the library gives for AGENTS.md or CLAUDE.md. */
function linesOfTheReadme() {
    const readme = readFileSync(join(template(SETUPS[1]), 'vendor/runio/script-ui/README.md'), 'utf8');
    const block = /```markdown\n([\s\S]*?)```/.exec(readme);

    if (!block || !block[1].includes(PAGE)) {
        throw new Error('The README has no block of lines for AGENTS.md that names the page.');
    }

    return block[1].trim();
}

/** Every file under a folder with a fingerprint of what is in it. */
function files(folder, under = '') {
    return readdirSync(join(folder, under), { withFileTypes: true }).flatMap((entry) => {
        const name = join(under, entry.name);

        if (entry.isDirectory()) {
            return files(folder, name);
        }

        return entry.isFile() ? [[name, createHash('sha256').update(readFileSync(join(folder, name))).digest('hex')]] : [];
    });
}

/** How a run ended, when it ended in a way that counts. An answer that never came is asked for again. */
function ending(run) {
    const file = join(folderOf(run), 'run.json');

    return existsSync(file) ? read(file).ended : null;
}

/** One line of what Claude Code printed, or nothing when the line was cut off. */
function eventOf(line) {
    try {
        return [JSON.parse(line)];
    } catch {
        return [];
    }
}

/** The assistants that are at work. They are stopped when this script ends before they do. */
const atWork = new Set();
process.on('exit', () => atWork.forEach((child) => child.kill('SIGKILL')));

/** Asks one assistant for one tool, in a project of its own. */
async function ask(run, lines, budget) {
    const setup = SETUPS.find(({ id }) => id === run.setup);
    const folder = folderOf(run);
    const project = join(folder, 'project');

    rmSync(folder, { recursive: true, force: true });
    cpSync(template(setup), project, { recursive: true });

    const task = `${readFileSync(join(TASKS_DIR, '_every-task.md'), 'utf8').trim()}\n\n${readFileSync(join(TASKS_DIR, `${run.task}.md`), 'utf8').trim()}\n`;
    const args = [
        '-p', task,
        '--model', run.model,
        // Nothing of the person who starts the trial reaches the assistant: no instructions, no
        // memory, no skills, no plugins and no other tools. Restricted mode keeps its file tools
        // inside its project, so it sees no other run and no other setup, and it can run nothing.
        '--restricted', '--safe-mode', '--strict-mcp-config',
        '--tools', 'Read,Glob,Grep,Write,Edit',
        '--permission-mode', 'acceptEdits', '--permission-prompts', 'none',
        '--no-session-persistence',
        '--max-budget-usd', budget,
        '--output-format', 'stream-json', '--verbose',
        // Safe mode reads no AGENTS.md and no CLAUDE.md, so the lines go where such a file would
        // put them: into the instructions of the session.
        ...(setup.lines ? ['--append-system-prompt', lines] : []),
    ];
    // The settings of the session that starts the trial stay behind as well. Claude Code needs
    // the home folder for its login, or the key.
    const env = Object.fromEntries(
        ['HOME', 'PATH', 'USER', 'XDG_RUNTIME_DIR', 'ANTHROPIC_API_KEY'].filter((name) => name in process.env).map((name) => [name, process.env[name]]),
    );

    const started = Date.now();
    const child = spawn('claude', args, { cwd: project, env: { ...env, LANG: 'C.UTF-8' }, stdio: ['ignore', 'pipe', 'pipe'] });
    let said = '';
    let complained = '';
    atWork.add(child);
    child.stdout.setEncoding('utf8').on('data', (part) => { said += part; });
    child.stderr.setEncoding('utf8').on('data', (part) => { complained += part; });
    const tooLong = setTimeout(() => child.kill('SIGKILL'), MINUTES * 60_000);
    const exit = await new Promise((done) => {
        child.on('error', (error) => done(error.message));
        child.on('close', done);
    });
    clearTimeout(tooLong);
    atWork.delete(child);

    // What the assistant said and did stays in the work folder. It is not part of the result.
    writeFileSync(join(folder, 'transcript.jsonl'), said);

    const events = said.split('\n').filter((line) => line.startsWith('{')).flatMap(eventOf);
    const result = events.findLast(({ type }) => 'result' === type);
    const uses = events.filter(({ type }) => 'assistant' === type)
        .flatMap(({ message }) => message.content.filter((part) => 'tool_use' === part.type));
    const opened = [...new Set(
        uses.filter(({ name, input }) => 'Read' === name && input.file_path).map(({ input }) => relative(project, resolve(project, input.file_path))),
    )];

    // An answer counts when the assistant came to an end by itself, or ran out of budget.
    // Anything else is a call that failed, and it is made again.
    const counts = Boolean(result && ((false === result.is_error && 'success' === result.subtype) || 'error_max_budget_usd' === result.subtype));

    write(join(folder, 'run.json'), {
        ...run,
        ended: counts ? result.subtype : null,
        failure: counts ? null : (result?.result || complained.trim().slice(0, 500) || `exit ${exit}`),
        seconds: Math.round((Date.now() - started) / 1000),
        cost: result?.total_cost_usd ?? null,
        turns: result?.num_turns ?? null,
        tokensIn: result ? ['input_tokens', 'cache_read_input_tokens', 'cache_creation_input_tokens'].reduce((sum, key) => sum + (result.usage?.[key] ?? 0), 0) : null,
        tokensOut: result?.usage?.output_tokens ?? null,
        // The files it read with the Read tool. A search that showed lines of a file is not in here.
        opened,
        searched: uses.filter(({ name }) => 'Grep' === name || 'Glob' === name).length,
    });

    return counts;
}

async function askAll() {
    if (!Number.isInteger(AT_ONCE) || AT_ONCE < 1) {
        throw new Error('ASSISTANTS_AT_ONCE has to be a whole number, 1 or more.');
    }

    const started = trial();
    SETUPS.forEach((setup) => template(setup));
    const lines = linesOfTheReadme();
    const waiting = runsOf(started).filter((run) => ONLY.includes(run.task) && null === ending(run));
    let failed = 0;

    process.stdout.write(`${waiting.length} runs to make, ${AT_ONCE} at a time, in ${WORK}\n`);

    await Promise.all(Array.from({ length: AT_ONCE }, async () => {
        for (let run = waiting.shift(); run; run = waiting.shift()) {
            const name = `${run.number} ${run.task} ${run.setup} ${run.model}`;

            // One run that goes wrong must not stop the others.
            try {
                if (await ask(run, lines, started.budget)) {
                    const { seconds, cost, turns } = read(join(folderOf(run), 'run.json'));
                    process.stdout.write(`${name}: ${turns} turns, ${seconds} s, $${cost?.toFixed(2) ?? '?'}\n`);
                    continue;
                }
                process.stdout.write(`${name}: no answer (${read(join(folderOf(run), 'run.json')).failure})\n`);
            } catch (error) {
                process.stdout.write(`${name}: no answer (${error.message})\n`);
            }
            failed += 1;
        }
    }));

    if (failed > 0) {
        process.stdout.write(`${failed} calls failed. Run "ask" again to make them again.\n`);
        process.exitCode = 1;
    }
}

/** The tests of one Playwright report, each with its name and whether it passed. */
const testsOf = (suite) => [
    ...(suite.specs ?? []).map(({ title, ok }) => ({ title, ok })),
    ...(suite.suites ?? []).flatMap(testsOf),
];

/**
 * Runs the check of the task on what the assistant wrote. Only its tools/ folder is taken, and
 * put into a fresh copy of the application: the task was to write one tool and change nothing else.
 *
 * This runs code that nobody has read. playwright.config.mjs fences the server in, and the
 * environment that is handed on here holds no key and no setting of whoever starts the trial.
 */
function check(run) {
    const setup = SETUPS.find(({ id }) => id === run.setup);
    const folder = folderOf(run);
    const project = join(WORK, 'check/project');
    const report = join(WORK, 'check/report.json');

    rmSync(join(WORK, 'check'), { recursive: true, force: true });
    cpSync(template(setup), project, { recursive: true });
    rmSync(join(project, 'tools'), { recursive: true, force: true });
    mkdirSync(join(project, 'tools'));
    if (existsSync(join(folder, 'project/tools'))) {
        cpSync(join(folder, 'project/tools'), join(project, 'tools'), { recursive: true });
    }

    // What the assistant changed, added or removed outside tools/. None of it reaches the check.
    const before = new Map(files(template(setup)));
    const after = new Map(files(join(folder, 'project')));
    const outside = [
        ...[...after].filter(([name, print]) => before.get(name) !== print).map(([name]) => name),
        ...[...before.keys()].filter((name) => !after.has(name)),
    ].filter((name) => !name.startsWith('tools/'));

    spawnSync('npx', ['playwright', 'test', '-c', 'assistants', `checks/${run.task}.spec.mjs`, '--reporter=json'], {
        cwd: E2E,
        env: {
            ...Object.fromEntries(['HOME', 'PATH', 'PLAYWRIGHT_BROWSERS_PATH', 'PHP_INI_SCAN_DIR'].filter((name) => name in process.env).map((name) => [name, process.env[name]])),
            ASSISTANTS_PROJECT: project,
            PLAYWRIGHT_JSON_OUTPUT_NAME: report,
        },
        encoding: 'utf8',
    });
    const tests = existsSync(report) ? read(report).suites.flatMap(testsOf) : [];

    if (0 === tests.length) {
        throw new Error(`The check did not run. Try: ASSISTANTS_PROJECT=${project} npx playwright test -c assistants checks/${run.task}.spec.mjs`);
    }

    const verdict = {
        written: existsSync(join(project, 'tools', `${run.task}.php`)),
        passed: tests.every(({ ok }) => ok),
        failed: tests.filter(({ ok }) => !ok).map(({ title }) => title),
        tests: tests.length,
        outside,
    };
    write(join(folder, 'check.json'), verdict);

    return verdict;
}

function checkAll() {
    let stuck = 0;

    for (const run of runsOf(trial()).filter((one) => null !== ending(one))) {
        const name = `${run.number} ${run.task} ${run.setup} ${run.model}`;

        // A check that does not run says nothing about the tool. The others go on.
        try {
            const { passed, failed, tests } = check(run);
            process.stdout.write(`${name}: ${passed ? 'works' : `${failed.length} of ${tests} tests failed`}\n`);
        } catch (error) {
            rmSync(join(folderOf(run), 'check.json'), { force: true });
            process.stdout.write(`${name}: ${error.message}\n`);
            stuck += 1;
        }
    }

    if (stuck > 0) {
        process.stdout.write(`${stuck} checks did not run. Run "check" again.\n`);
        process.exitCode = 1;
    }
}

function median(numbers) {
    const sorted = numbers.filter((number) => null !== number).sort((a, b) => a - b);
    const middle = sorted.length / 2;

    if (0 === sorted.length) {
        return null;
    }

    return Number.isInteger(middle) ? (sorted[middle - 1] + sorted[middle]) / 2 : sorted[Math.floor(middle)];
}

/** Writes what the trial found, without a path and without a word of what an assistant said. */
function report() {
    const started = trial();
    const all = runsOf(started);
    const page = readFileSync(join(template(SETUPS[1]), PAGE));
    const runs = all.filter((run) => null !== ending(run) && existsSync(join(folderOf(run), 'check.json'))).map((run) => {
        const { ended, seconds, cost, turns, tokensIn, tokensOut, opened } = read(join(folderOf(run), 'run.json'));
        const { written, passed, failed, tests, outside } = read(join(folderOf(run), 'check.json'));

        return {
            task: run.task,
            setup: run.setup,
            model: run.model,
            works: passed,
            failed,
            tests,
            written,
            ended,
            openedThePage: opened.includes(PAGE),
            openedTheReadme: opened.includes('vendor/runio/script-ui/README.md'),
            openedTheSource: opened.some((name) => name.startsWith('vendor/runio/script-ui/src/')),
            changedOtherFiles: outside.length,
            turns,
            seconds,
            cost,
            tokensIn,
            tokensOut,
        };
    });

    write(RESULTS, {
        ran: started.started,
        claudeCode: started.claudeCode,
        commit: started.commit,
        before: BEFORE,
        page: { bytes: page.length, sha256: createHash('sha256').update(page).digest('hex') },
        budgetForOneRun: started.budget,
        asked: all.length,
        answered: all.filter((run) => null !== ending(run)).length,
        runs,
    });

    for (const model of started.models) {
        process.stdout.write(`\n${model}\n`);
        for (const { id } of SETUPS) {
            const asked = all.filter((run) => run.model === model && run.setup === id).length;
            const mine = runs.filter((run) => run.model === model && run.setup === id);
            const broken = mine.filter(({ works }) => !works).map(({ task }) => task);
            const cost = median(mine.map((run) => run.cost));

            process.stdout.write(
                `  ${id.padEnd(7)} ${mine.filter(({ works }) => works).length} of ${mine.length} tools work`
                + `${mine.length < asked ? ` (${asked - mine.length} of ${asked} runs have no answer or no check yet)` : ''}`
                + `, ${mine.filter(({ openedThePage }) => openedThePage).length} opened the page`
                + `, median ${median(mine.map(({ turns }) => turns)) ?? '?'} turns, ${median(mine.map(({ seconds }) => seconds)) ?? '?'} s, ${null === cost ? '?' : `$${cost.toFixed(2)}`}`
                + `${broken.length > 0 ? `. Not working: ${broken.join(', ')}` : ''}\n`,
            );
        }
    }
    process.stdout.write(`\n${runs.length} of ${all.length} runs, written to ${relative(process.cwd(), RESULTS)}\n`);
}

const steps = { ask: askAll, check: checkAll, report };
const step = steps[process.argv[2]];

if (!step) {
    process.stderr.write('Usage: node assistants/run.mjs ask|check|report\n');
    process.exit(2);
}

await step();
