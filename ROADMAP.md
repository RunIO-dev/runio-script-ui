# Roadmap

What comes next in Script UI. What is done already is in the [changelog](CHANGELOG.md).

An item starts under "Proposed". It moves to "Ready" when the maintainer has approved it. The order under "Ready" is the order of the work: one item at a time, each on a branch of its own, each as a pull request.

Each item under "Ready" ends with the public names that it may bring. The maintainer has approved them. `f(a, b)` is a new function with its arguments in their order. `f(+x)` is a new argument at the end of a function that exists. A name with a backslash is a class below `Runio\ScriptUi`. "None" says that the item brings no public name. A pull request that brings another public name, leaves one of these out, or changes a name that exists, waits for the maintainer.

## Ready

Approved on 2026-11-28, in this order. The reasons for the order:

- Then what makes every later item safer to build: tools that can be tried in a unit test.
- Then what people ask for first when they start to use the library.
- Proof on real servers and stricter uploads come before the long tail of new inputs, because they decide whether a team may use the library at all.

1. **R4: A button in every row of a table.** Today the user ticks a row and presses a button under the table. For one row that is a step too many. Names: `table(+rowButtons)`.
2. **R3: Several inputs sent together.** Every changed choice runs the script again. A long form with a slow query behind it wants one run, when its button is pressed. Names: `form(content, button, key)`.
3. **R14: Recipes for php-fpm with nginx and Apache**, tried in CI. So far the library was tried on PHP's own server only. Names: none.
4. **R1: Choices that search in your data.** `select()` and `multiselect()` get all their options from the script. A customer out of 50,000 cannot be chosen that way. A function would get what was typed and return the options that match. Names: none.
5. **R9: Stricter uploads.** Judge a file by what is in it and not by its name, and limit the bytes a session may hold. Names: `configure(+uploadLimit)`, `serve(+uploadLimit)`, `respond(+uploadLimit)`.
6. **R7: More inputs.** A time, a range of dates, a slider, a switch, a password. Names: `time_input(label, default, min, max, step, help, key)`, `date_range(label, default, min, max, help, key)`, `slider(label, default, min, max, step, help, key)`, `toggle(label, default, help, key)`, `password(label, placeholder, help, key)`.
7. **R5: Tabs that run only when they are open.** Every tab runs on every run. A link cannot open a tab or an expander yet. Names: `tabs(+onlyOpen)`.
8. **R8: Pictures and formatted text.** `image()` and `markdown()`. Names: `image(source, alt, caption, width)`, `markdown(text)`.
9. **R15: More for screen readers.** Say the note under a field while the user types, and give the signs in front of messages words. Names: none.
10. **R13: Browser tests on Firefox and WebKit.** Names: none.
11. **R12: The table example on MySQL and PostgreSQL**, in CI. Names: none.
12. **R6: A refresh for one part of a page.** `refresh()` runs the whole script and swaps the whole content. Names: `refresh(+content)`.
13. **R10: More kinds of charts.** Stacked bars and areas. Names: `chart(+stacked)`.
14. **R11: More built-in languages.** French, Spanish and Turkish next to English, German and Arabic. Names: none.

## In review

- **R2: Try a tool in a unit test.** Fill inputs, press a button and read the messages from PHPUnit. Today a tool can only be tried in a browser test. Names: `Testing\ToolTester`, `Testing\ToolTester::open(file, user)`, `Testing\ToolTester::fill(label, value)`, `Testing\ToolTester::upload(label, file)`, `Testing\ToolTester::tick(rows, table)`, `Testing\ToolTester::press(label)`, `Testing\ToolTester::messages(kind)`, `Testing\ToolTester::value(label)`, `Testing\ToolTester::rows(table)`, `Testing\ToolTester::download()`, `Testing\ToolTester::html()`. Pull request: #PR.

## Proposed

Not approved yet. Each of these needs a decision that only the maintainer can make.

- **R16: The website published by CI** with every release, with fresh pictures. CI builds and checks it already, and publishing is done by hand. It needs a key for the server in the settings of the repository. Later a public demo with data of its own for every visitor.
- **R20: A hint when a tool calls a function that it did not import.** A tool that calls `table()` without `use function Runio\ScriptUi\table;` ends in "Call to undefined function". The trial with AI assistants found this mistake in all three tools that failed. Where error details are shown, the page could say which line is missing.
- **R17: Packages for Laravel and Symfony.** A route, the session and the rights wired up around `respond()`, in place of the lines of the manual. Each would be a package and a repository of its own.

## Not planned

- **A queue or a worker inside the library.** A tool starts your job and shows its numbers. The job stays yours.
- **Pages for the public.** A tool is for people inside, behind a login.
