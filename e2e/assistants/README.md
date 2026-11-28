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

A check asks for what the task says, and for nothing that the task leaves open. Some tests change the data of the application before they open the tool, so a tool that carries a copy of the start data in its own code does not pass.

[`solutions/`](solutions) has one hand-written tool for each task. The checks run against them in CI, so a check that no tool can pass is found before a trial, not after it:

```bash
cd e2e
npx playwright test -c assistants
```

## How a run goes

[`run.mjs`](run.mjs) makes one call of Claude Code for each task, each setup and each model. With two models that is 60 runs.

- The assistant may read and write files in its project. It can run nothing, so it cannot try its tool.
- Nothing of the person who starts the trial reaches it: none of their instructions, their memory, their skills or their plugins. For that the runs use the safe mode of Claude Code, which leaves what Claude Code brings by itself. Safe mode reads no `AGENTS.md` and no `CLAUDE.md` either, so in the setup `lines` the lines are added to the instructions of the session, which is where such a file would put them.
- From the project that the assistant leaves, only the folder `tools/` is taken. It goes into a fresh copy of the application, and the check of the task runs there.
- The check runs code that nobody has read. So the server of the checks is fenced in: PHP may open files in that one project and in a temp folder of its own, it can start no program and open no connection, and it gets no key from the environment. That is a fence and not a sandbox. Run a trial where you would let an assistant work.
- A run that ends by itself counts, whatever it wrote. A call that fails on the way, such as a lost connection, is made again.

```bash
cd e2e
node assistants/run.mjs ask       # asks the assistants. This costs money
node assistants/run.mjs check     # runs the checks on what they wrote
node assistants/run.mjs report    # prints the counts and writes results.json
```

`ASSISTANTS_MODELS`, `ASSISTANTS_WORK`, `ASSISTANTS_AT_ONCE`, `ASSISTANTS_BUDGET` and `ASSISTANTS_ONLY` change the models, the work folder, how many runs go at the same time, the most one run may cost, and the tasks.

## What the trial found

Run on 2026-11-28 with Claude Code 2.1.332: 60 runs. Every run ended by itself, wrote its one tool and changed no other file. No run tried to read outside its project. All 60 together cost 4.01 US dollars, as Claude Code counts it.

| Model | Setup | Tools that work | Opened the page | Turns | Seconds | Tokens read | Cost |
|---|---|---|---|---|---|---|---|
| Sonnet 5.5 | `before` | 10 of 10 | 0 | 9 | 17.5 | 146,000 | $0.19 |
| Sonnet 5.5 | `page` | 10 of 10 | 10 | 8 | 16 | 82,000 | $0.10 |
| Sonnet 5.5 | `lines` | 10 of 10 | 10 | 5.5 | 14.5 | 48,000 | $0.07 |
| Haiku 5.5 | `before` | 8 of 10 | 0 | 10 | 21 | 157,000 | $0.012 |
| Haiku 5.5 | `page` | 10 of 10 | 8 | 9.5 | 20.5 | 142,000 | $0.012 |
| Haiku 5.5 | `lines` | 9 of 10 | 10 | 5 | 13 | 43,000 | $0.004 |

Turns, seconds, tokens and cost are the median of the ten runs. "Tokens read" is all that went into the model, counted again for every turn of a run. "Opened the page" counts the runs that read `docs/on-one-page.md` with the Read tool.

What this says:

- **With the help, 39 of 40 tools worked at the first try. Without it, 18 of 20.** That difference is small. With one run for each cell it can be chance.
- **The stronger model did not need the help to get a tool right.** It wrote ten working tools in every setup. Without the page it read the README in every run, and the source of the library in seven.
- **The help decides how much an assistant has to read.** With the lines, both models read the page and little else. That is a third of the tokens or less, and five or six turns where it was nine or ten. For the stronger model the cost of a tool fell from 19 cents to 7.
- **The page is found without the lines.** It lies in `docs/` of the package, and the README names it at its top. The stronger model opened it in ten of ten runs, the smaller one in eight of ten. But the smaller one still read the source of the library in six of those runs, and its cost stayed where it was. With the lines it read the source in none, and its cost fell to a third.
- **The three tools that failed have the same mistake:** a function of the library is called and not imported with `use function`. Two of them have no such line at all, and both were written without the help. The third left `csv` out of its list. It was written with the page and the lines.

[`results.json`](results.json) has every run: the task, the setup, the model, the tests that failed and what the run cost. It holds no path and no word of what an assistant said.

The assistants were asked at commit `e8ec3f0`. Two things changed after that:

- The checks became stricter, after a review of this folder. The answers were saved by then, and no result had been read. Some tests now change the data first, the form of the notice is tried with one thing wrong at a time, and two checks no longer ask for what their task leaves open. The counts above come from the checks as they are here, run on the saved answers.
- One sentence of the README of the library was corrected. It said that Laravel Boost brings the same lines as the block for `AGENTS.md`. Boost brings a few more.

The page is the one the assistants read, byte for byte: its SHA-256 starts with `cb1739c8`.

## What the trial cannot say

- **One author.** The same hand wrote the page, the tasks and the checks. The tasks use other names and other data than the examples of the page, but they ask for what the library is good at.
- **One run for each cell.** Ask the same assistant twice and it writes two different tools. A difference of one or two tools between two setups can be chance.
- **One family of models, one harness.** Only Claude models were asked, through Claude Code. Other assistants read other files and may behave differently.
- **One way to tell.** The lines of the setup `lines` are the block of the README. What Laravel Boost and Symfony AI Mate write says a little more, and it was not tried.
- **No second try.** An assistant that can run PHP notices some of its mistakes and repairs them. Here it could not.
- **A first tool.** The folder `tools/` is empty. In a project that has tools already, an assistant copies from them, and the help matters less.
