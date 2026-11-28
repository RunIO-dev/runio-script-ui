## Script UI

This application has internal tools made with runio/script-ui. A tool is one PHP script in the folder of tools. It calls functions such as `text()`, `table()` and `button()` from top to bottom, the library draws the page, and the script runs again from the top on every interaction.

- Before you write or change a tool, read `vendor/runio/script-ui/docs/on-one-page.md`. It has the rules and every function with its arguments. A function that is not on that page does not exist.
- An input returns its value, and `button()` returns `true` only in the run that its click started. Work that changes data stands inside `if (button(...))`.
- A tool has no HTML, no `echo`, no route and no form handling of its own, and it never reads `$_GET`, `$_POST` or `$_SESSION`.
- One route of the application serves all tools. `vendor/runio/script-ui/README.md` says how, under "Use it in your application".
