import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

// Where the parts of the trial lie, for the checks and for the scripts around them.

export const PORT = Number(process.env.ASSISTANTS_PORT ?? 8785);
export const ADDRESS = `http://127.0.0.1:${PORT}`;

/** The small application that every task works in, without tools and without the library. */
export const APPLICATION = fileURLToPath(new URL('./project/', import.meta.url));
/** One hand-written tool for every task. They show that each check can be met. */
export const SOLUTIONS = fileURLToPath(new URL('./solutions/', import.meta.url));
/** What an assistant is asked: one text for every task, and the lines that stand before each of them. */
export const TASKS_DIR = fileURLToPath(new URL('./tasks/', import.meta.url));
export const REPOSITORY = fileURLToPath(new URL('../../', import.meta.url));

/** The application with the hand-written tools in it. prepare.mjs builds it for a run of the checks. */
export const OWN_PROJECT = resolve(fileURLToPath(new URL('../.assistants/project/', import.meta.url)));
/** The project that the checks look at: the one above, or the one that an assistant worked in. */
export const PROJECT = resolve(process.env.ASSISTANTS_PROJECT ?? OWN_PROJECT);
/** Where the server of the checks keeps sessions and uploaded files: a folder of its own, beside the project. */
export const TEMP = resolve(PROJECT, '..', 'temp');

/** The tasks in the order of the report. A task is named after the tool that it asks for. */
export const TASKS = ['welcome', 'bookings', 'cancel', 'voucher', 'import', 'export', 'overview', 'guest', 'cleaning', 'notice'];
