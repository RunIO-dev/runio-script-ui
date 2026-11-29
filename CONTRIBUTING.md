# Development and tests

This file is for people who work on the library itself: how to run its tests and how to build its website. To use the library in an application, read the [README](README.md).

This repository holds the library at its root, plus example tools in `examples/`, browser tests in `e2e/` and the website in `site/`. None of those ships with the Composer package.

## Unit tests

```bash
composer install
php vendor/bin/phpunit
```

The suite runs every function through the same kernel a real request uses. It needs no web server. The tests that read a table from SQLite are left out where PHP has no `pdo_sqlite`.

## Browser tests

They are written with [Playwright](https://playwright.dev). They need PHP 8.2 or newer and Node.js 20 or newer:

```bash
composer install    # once, for the autoloader
cd e2e
npm install
npx playwright install chromium
npx playwright test
```

They drive the example tools in a real browser: the refund flow from the first key press to the audit log, downloads, uploads up to a file that is dragged onto the page, the charts, a bar that follows a task of half a minute, the Arabic page, a dark theme, a phone-sized window and the page without JavaScript. They start their own servers on ports 8775 to 8780 and work on a copy of the example tools, so a demo that is running keeps its data.

## Inside Laravel and Symfony

The same kind of tools run inside a real Laravel and a real Symfony in a suite of its own. It downloads the two applications with Composer first, into a folder outside this repository, which takes a minute or two:

```bash
cd e2e
node frameworks/setup.mjs
npx playwright test -c frameworks
```

`LARAVEL='^12.0' SYMFONY='7.4.*' node frameworks/setup.mjs` chooses other versions. The two servers use the ports 8781 and 8782.

## The trial with AI assistants

The trial with AI assistants has checks of its own: one for each of its ten tasks. Run like this, they look at the ten hand-written tools in `e2e/assistants/solutions`, which shows that every check can be met. Their server uses the port 8785:

```bash
cd e2e
npx playwright test -c assistants
```

[`e2e/assistants/README.md`](e2e/assistants/README.md) says what the trial is, and how to run it with an assistant.

## The website

The website reads parts of the README, the doc comments of `src/functions.php` and the example tools in, so a change to one of them can break a page. Its build finds that out. It needs Node.js only:

```bash
cd site
npm install
npm run build
```

[`site/README.md`](site/README.md) says where each text of the website lives.

## The review gate

Every pull request from a branch of this repository is reviewed by the [review gate](https://github.com/RunIO-dev/review-gate): a script with fixed rules sorts it by risk, and two reviewers check it. The answer goes into the pull request. When the risk is not red, both approve and CI is green, the pull request merges without the maintainer, but only while the repository variable `AUTO_MERGE` is `on`. A draft gets its answer when it is marked ready for review. A pull request from a fork gets no such answer, and the maintainer reviews it.

The rules of this repository are in [`.github/review-rules.php`](.github/review-rules.php), and the texts for the reviewers in [`.github/review-briefs/`](.github/review-briefs/).
