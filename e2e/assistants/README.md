# A trial with AI assistants

The library has help for AI assistants: [one page](../../docs/on-one-page.md) with the rules and every function, and a few lines that tell an assistant that the page is there. This folder holds a trial that counts what the help is worth. Ten small tasks go to an assistant that has never seen the library, with the help and without it, and a browser checks every tool that comes back.

## What is compared

Every run starts with a fresh copy of a small application: the back office of a hotel, in [`project/`](project). It has code of its own (`src/Hotel.php`), one script that serves the tools, and an empty folder `tools/`. The library is installed with Composer, as it would come from Packagist: without its tests, its examples and its website.

Three setups differ in the help, and in nothing else. The code of the library is the same in all three.

| Setup | The library | What the assistant is told about it |
|---|---|---|
| `before` | the last commit before the help | nothing |
| `page` | with `docs/on-one-page.md`, which the README names at its top | nothing |
| `lines` | the same | the lines that the README gives for `AGENTS.md` or `CLAUDE.md` |

## The tasks

[`tasks/`](tasks) has ten tools to write, each described the way a colleague would ask for it, with the labels and the messages that the tool has to show:

| Task | What the tool needs |
|---|---|
| `welcome` | a field, a button that is always there, two kinds of message |
| `bookings` | a select field and a table with renamed columns |
| `cancel` | rows to tick, a question before the work, and a table that shows what is left |
| `voucher` | a form that says under each field what is wrong |
| `import` | an uploaded CSV file, shown first and imported once |
| `export` | a CSV file to download, with a tick box that changes it |
| `overview` | three numbers side by side and a bar chart |
| `guest` | tabs, a part that opens and closes, and a tick box |
| `cleaning` | a task that takes long, with a bar and a page that follows it by itself |
| `notice` | radio buttons, tick boxes and a text area, and a table under the form |

[`tasks/_every-task.md`](tasks/_every-task.md) stands before each of them. It says what the project is, and that the assistant can run nothing.

## What counts as working

For every task, [`checks/`](checks) has a spec that uses the tool in a browser: it types, ticks, clicks, uploads and downloads, and it reads what the application stored afterwards. A tool works when every test of its spec passes. Nobody reads the code of a tool to decide.

[`solutions/`](solutions) has one hand-written tool for each task. The checks run against them in CI, so a check that no tool can pass is found before a trial, not after it:

```bash
cd e2e
npx playwright test -c assistants
```

## How a run goes

[`run.mjs`](run.mjs) makes one call of Claude Code for each task, each setup and each model. With two models that is 60 runs.

- The assistant may read and write files in its project. It can run nothing, so it cannot try its tool.
- Nothing of the person who starts the trial reaches it: no instructions, no memory, no skills and no plugins. For that the runs use the safe mode of Claude Code. Safe mode reads no `AGENTS.md` and no `CLAUDE.md` either, so in the setup `lines` the lines are added to the instructions of the session, which is where such a file would put them.
- From the project that the assistant leaves, only the folder `tools/` is taken. It goes into a fresh copy of the application, and the check of the task runs there.
- A run that ends by itself counts, whatever it wrote. A call that fails on the way, such as a lost connection, is made again.

```bash
cd e2e
node assistants/run.mjs ask       # asks the assistants. This costs money
node assistants/run.mjs check     # runs the checks on what they wrote
node assistants/run.mjs report    # prints the counts and writes results.json
```

`ASSISTANTS_MODELS`, `ASSISTANTS_WORK`, `ASSISTANTS_AT_ONCE`, `ASSISTANTS_BUDGET` and `ASSISTANTS_ONLY` change the models, the work folder, how many runs go at the same time, the most one run may cost, and the tasks.

## What the trial cannot say

- **One author.** The same hand wrote the page, the tasks and the checks. The tasks use other names and other data than the examples of the page, but they ask for what the library is good at.
- **One run for each cell.** Ask the same assistant twice and it writes two different tools. A difference of one or two tools between two setups can be chance.
- **One family of models, one harness.** Only Claude models were asked, through Claude Code. Other assistants read other files and may behave differently.
- **No second try.** An assistant that can run PHP notices some of its mistakes and repairs them. Here it could not.
- **A first tool.** The folder `tools/` is empty. In a project that has tools already, an assistant copies from them, and the help matters less.
