<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Runio\ScriptUi\Tests\Support\ToolTestCase;
use Runio\ScriptUi\Upload;

/**
 * docs/on-one-page.md is what an AI assistant reads before it writes a tool, and what a person
 * reads who wants the whole library at a glance. An assistant copies from it. So the page must
 * not say anything that the code does not do, and these tests hold it against the code: every
 * function with the signature it has today, no function that is not there, and examples that run:
 * the two whole tools, and every short example as a part of a tool.
 */
final class OnOnePageTest extends ToolTestCase
{
    private const ROOT = __DIR__ . '/..';

    private const PAGE = 'docs/on-one-page.md';

    /** The page is read in full before every tool that an assistant writes. This is its budget in bytes. */
    private const LARGEST = 16000;

    /** The heading of the part that lists what the library does not have. */
    private const NOT_THERE = '## What is not there';

    /** @var list<string> files that a test wrote */
    private array $written = [];

    protected function tearDown(): void
    {
        foreach ($this->written as $file) {
            @unlink($file);
        }
        $this->written = [];

        parent::tearDown();
    }

    // ------------------------------------------------------------------ the functions

    /** @return array<string,array{string,string}> */
    public static function functions(): array
    {
        $cases = [];
        foreach (self::signatures() as $name => $signature) {
            $cases[$name . '()'] = [$name, $signature];
        }

        return $cases;
    }

    #[DataProvider('functions')]
    public function testThePageHasTheFunctionAsTheCodeHasIt(string $name, string $signature): void
    {
        $listed = self::oneLine(implode("\n", array_map(self::withoutComments(...), self::blocks(self::page()))));

        self::assertMatchesRegularExpression(
            '/(?<![\w$>:\\\\])' . preg_quote($signature, '/') . '/',
            $listed,
            self::PAGE . ' does not have ' . $name . '() as src/functions.php has it. Its line has to read:' . "\n\n    " . $signature . "\n",
        );
    }

    public function testEveryBlockOfCodeIsAListOfSignaturesOrPhpThatParses(): void
    {
        $examples = 0;
        foreach (self::blocks(self::page()) as $number => $block) {
            if (self::isListOfSignatures($block)) {
                continue;
            }

            try {
                token_get_all(self::asFile($block), TOKEN_PARSE);
            } catch (\ParseError $error) {
                self::fail('Block ' . ($number + 1) . ' of ' . self::PAGE . ' is neither a list of signatures as the code has them nor PHP that parses: '
                    . $error->getMessage() . ' in line ' . $error->getLine() . ".\n\n" . $block);
            }
            $examples++;
        }

        self::assertGreaterThan(3, $examples, 'the page shows examples');
    }

    public function testTheExamplesCallOnlyWhatIsThereAndNameArgumentsAsTheCodeDoes(): void
    {
        $parameters = self::parameters();
        $checked = 0;

        foreach (self::blocks(self::page()) as $block) {
            if (self::isListOfSignatures($block)) {
                continue;
            }

            foreach (self::calls(self::asFile($block)) as [$name, $named]) {
                if (!isset($parameters[$name])) {
                    self::assertTrue(function_exists($name), self::PAGE . ' calls ' . $name . '(), and neither the library nor PHP has such a function.');

                    continue;
                }
                foreach ($named as $argument) {
                    self::assertContains($argument, $parameters[$name], self::PAGE . ' passes "' . $argument . ':" to ' . $name . '(), which has no such argument.');
                    $checked++;
                }
            }
        }

        self::assertGreaterThan(10, $checked, 'the examples pass arguments by name');
    }

    public function testTheTextNamesOnlyFunctionsThatAreThereAndListsOnlyMissingOnesAsMissing(): void
    {
        $page = self::page();
        $at = strpos($page, "\n" . self::NOT_THERE . "\n");
        self::assertNotFalse($at, 'the page has the part "' . self::NOT_THERE . '"');
        $end = strpos($page, "\n## ", $at + 1);
        $missing = substr($page, $at, ($end === false ? strlen($page) : $end) - $at);
        $rest = substr($page, 0, $at) . ($end === false ? '' : substr($page, $end));

        $library = array_keys(self::signatures());
        $methods = array_map(static fn (\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass(Upload::class))->getMethods());

        foreach (self::namedInText($rest) as $name) {
            self::assertTrue(
                in_array($name, $library, true) || in_array($name, $methods, true) || function_exists($name),
                self::PAGE . ' names ' . $name . '() in its text, and there is no such function.',
            );
        }

        $listed = self::namedInText($missing);
        self::assertNotSame([], $listed, 'the part "' . self::NOT_THERE . '" names what people look for');
        foreach ($listed as $name) {
            self::assertNotContains($name, $library, self::PAGE . ' lists ' . $name . '() under "' . self::NOT_THERE . '", and the library has it now. Move it to the functions.');
        }
    }

    // ------------------------------------------------------------------ the examples run

    public function testTheFirstExampleGreets(): void
    {
        $tool = $this->wholeTool('// Hello');

        $page = $this->get($tool);
        self::assertSame(200, $page->status);
        self::assertSame(1, $this->hits($page, '//input[@name="your-name"]'));
        self::assertStringNotContainsString('Hello, ', implode(' ', $this->texts($page, '//*[contains(@class,"sui-success")]')));

        $greeted = $this->post($tool, ['your-name' => 'Ava', '_click' => 'greet']);
        self::assertSame(['Hello, Ava.'], $this->texts($greeted, '//*[contains(@class,"sui-success")]'));

        // The button comes first in the condition, so it is drawn while the name is empty too.
        $silent = $this->post($tool, ['your-name' => '', '_click' => 'greet']);
        self::assertSame(1, $this->hits($silent, '//button[@value="greet"]'));
        self::assertSame([], $this->texts($silent, '//*[contains(@class,"sui-success")]'));
    }

    public function testTheWholeToolRefundsTheTickedOrdersAfterAYes(): void
    {
        $shop = new class {
            /** @var list<int> */
            public array $refunded = [];

            /** @return list<array{id: int, total: float, created_at: string}> */
            public function orders(string $email, string $status): array
            {
                $orders = [
                    ['id' => 1001, 'total' => 24.5, 'created_at' => '2026-11-02'],
                    ['id' => 1002, 'total' => 9.0, 'created_at' => '2026-11-05'],
                    ['id' => 1003, 'total' => 120.0, 'created_at' => '2026-11-09'],
                ];

                return $email === 'ava@example.com' && $status === 'paid'
                    ? array_values(array_filter($orders, fn (array $order): bool => !in_array($order['id'], $this->refunded, true)))
                    : [];
            }

            public function refund(int $id): void
            {
                $this->refunded[] = $id;
            }
        };
        $tool = $this->wholeTool('// Refund orders', ['shop' => $shop]);

        // Nothing to show yet, and nothing to press.
        $empty = $this->get($tool);
        self::assertSame(200, $empty->status);
        self::assertSame(0, $this->hits($empty, '//table'));

        // A link fills the field in.
        $found = $this->get($tool, query: ['customer-email' => 'ava@example.com']);
        self::assertSame(['Order', 'Total', 'Placed on'], array_values(array_filter($this->texts($found, '//table//th'))));
        self::assertSame(3, $this->hits($found, '//table//tbody/tr'));
        self::assertSame(0, $this->hits($found, '//button[@value="refund-selected"]'), 'no row is ticked, so no button is drawn');

        // Two rows are ticked: the page runs again and draws the button.
        $ticks = ['_sel' => ['table' => [$this->tickBox($found, 1001), $this->tickBox($found, 1003)]]];
        $ticked = $this->post($tool, $ticks + $this->form($found));
        self::assertSame(1, $this->hits($ticked, '//button[@value="refund-selected"]'));

        // The button asks first, and does nothing yet.
        $asked = $this->post($tool, ['_click' => 'refund-selected'] + $this->form($ticked));
        self::assertSame(['Refund 2 orders?'], $this->texts($asked, '//*[@data-confirm]//p'));
        self::assertSame([], $shop->refunded);

        // Yes: the work is done once, and the page loads again with what is left and with the message.
        $yes = $this->attr($asked, '//button[@id="b-refund-selected:yes"]', 'value');
        self::assertNotNull($yes);
        $this->post($tool, ['_click' => $yes] + $this->form($asked));
        self::assertSame([1001, 1003], $shop->refunded);

        $after = $this->get($tool);
        self::assertSame(['Refunded 2 orders.'], $this->texts($after, '//*[contains(@class,"sui-success")]'));
        self::assertSame(1, $this->hits($after, '//table//tbody/tr'));
    }

    // ------------------------------------------------------------------ the short examples run

    /** @return array<string,array{string}> every example that is a part of a tool, by its first line */
    public static function shortExamples(): array
    {
        $cases = [];
        foreach (self::blocks(self::page()) as $block) {
            // Not a list of signatures, not a whole tool, and not the script that serves the tools.
            if (self::isListOfSignatures($block) || str_starts_with($block, '<?php') || str_contains($block, 'serve(')) {
                continue;
            }
            $cases[trim((string) strtok($block, "\n"))] = [$block];
        }

        return $cases;
    }

    #[DataProvider('shortExamples')]
    public function testAShortExampleDrawsItsPageWithoutAnError(string $block): void
    {
        $page = $this->get($this->partOfATool($block, [
            'shop' => self::shop(),
            'orders' => self::someOrders(),
            'revenue' => 1234.5,
            'perDay' => [['day' => 'Mon', 'revenue' => 10.0], ['day' => 'Tue', 'revenue' => 30.0]],
        ]));

        self::assertSame(200, $page->status, 'an example of ' . self::PAGE . ' ends in an error');
    }

    public function testTheExampleOfFieldErrorsTurnsAWrongCouponDownAndTakesARightOne(): void
    {
        $shop = self::shop();
        $tool = $this->partOfATool(self::shortExample("field_error('Code'"), ['shop' => $shop]);

        $wrong = $this->post($tool, ['code' => 'no', 'percent' => '', '_click' => 'create-coupon']);
        self::assertSame(200, $wrong->status);
        $notes = implode(' ', $this->texts($wrong, '//*[contains(@class,"sui-field-error")]'));
        self::assertStringContainsString('Use 4 to 10 capital letters or digits.', $notes);
        self::assertStringContainsString('Enter a percent from 1 to 50.', $notes);
        self::assertSame([], $this->texts($wrong, '//*[contains(@class,"sui-success")]'));
        self::assertSame([], $shop->coupons, 'valid() keeps the work back');

        $right = $this->post($tool, ['code' => 'SPRING', 'percent' => '20', '_click' => 'create-coupon']);
        self::assertSame(200, $right->status);
        self::assertSame(['Coupon SPRING created.'], $this->texts($right, '//*[contains(@class,"sui-success")]'));
        self::assertSame(0, $this->hits($right, '//*[contains(@class,"sui-field-error")]'));
        self::assertEquals([['SPRING', 20]], $shop->coupons);
    }

    public function testTheExampleOfFilesShowsAnUploadImportsItOnceAndOffersADownload(): void
    {
        $shop = self::shop();
        $tool = $this->partOfATool(self::shortExample('file_input('), ['shop' => $shop]);

        // No file yet: nothing to import, and the download is there.
        $empty = $this->get($tool);
        self::assertSame(0, $this->hits($empty, '//table'));
        self::assertSame(1, $this->hits($empty, '//button[@value="export-all"]'));

        $shown = $this->post($tool, files: ['orders-as-csv' => $this->arrived('orders.csv', "id,total\n7,12.50\n8,3.00\n")]);
        self::assertSame(200, $shown->status);
        self::assertSame(2, $this->hits($shown, '//table//tbody/tr'));
        self::assertSame(1, $this->hits($shown, '//button[@value="import-2-orders"]'));
        self::assertSame([], $shop->imported, 'nothing is imported before the click');

        $this->post($tool, ['_click' => 'import-2-orders'] + $this->form($shown));
        self::assertCount(1, $shop->imported);
        self::assertSame(['7', '8'], array_column($shop->imported[0], 'id'), 'every cell is text, under the name of its column');

        // forget() took the file away, and rerun() loaded the page again: there is nothing left to import twice.
        $after = $this->get($tool);
        self::assertSame(['Imported 2 orders.'], $this->texts($after, '//*[contains(@class,"sui-success")]'));
        self::assertSame(0, $this->hits($after, '//table'));
        self::assertSame(0, $this->hits($after, '//button[@value="import-2-orders"]'));
    }

    public function testTheExampleOfLayoutDrawsTwoMetricsAnExpanderAndTwoTabs(): void
    {
        $page = $this->get($this->partOfATool(self::shortExample('columns('), [
            'orders' => self::someOrders(),
            'revenue' => 1234.5,
            'perDay' => [['day' => 'Mon', 'revenue' => 10.0], ['day' => 'Tue', 'revenue' => 30.0]],
        ]));

        self::assertSame(['Orders', 'Revenue'], $this->texts($page, '//*[contains(@class,"sui-metric-label")]'));
        self::assertSame(1, $this->hits($page, '//details[contains(@class,"sui-expander")]//input[@name="limit"]'), 'the number field is inside the expander');
        self::assertSame(['Orders', 'Per day'], $this->texts($page, '//*[@role="tab"]'));
        self::assertSame(10, $this->hits($page, '(//*[@role="tabpanel"])[1]//table//tbody/tr'), 'pageSize: 10 shows ten of the twelve orders');
        self::assertSame(1, $this->hits($page, '(//*[@role="tabpanel"])[2]//figure[contains(@class,"sui-chart")]'));
    }

    public function testTheExampleOfALongTaskStartsItAndThenFollowsItWithABar(): void
    {
        $shop = self::shop();
        $tool = $this->partOfATool(self::shortExample('latestExport()'), ['shop' => $shop]);

        $idle = $this->get($tool);
        self::assertSame(1, $this->hits($idle, '//button[@value="start-the-export"]'));
        self::assertSame(0, $this->hits($idle, '//progress'));

        $this->post($tool, ['_click' => 'start-the-export']);
        self::assertSame(1, $shop->exportsStarted);

        // The worker is at it: a bar in place of the button, and a page that asks again by itself.
        $shop->export = ['done' => 1200, 'total' => 3000];
        $running = $this->get($tool);
        self::assertSame(200, $running->status);
        self::assertSame('1200', $this->attr($running, '//progress', 'value'));
        self::assertSame('3000', $this->attr($running, '//progress', 'max'));
        self::assertSame(['1200 of 3000 orders'], $this->texts($running, '//*[contains(@class,"sui-progress-text")]'));
        self::assertSame('2', $this->attr($running, '//p[contains(@class,"sui-refresh")]', 'data-sui-refresh'));
        self::assertSame(0, $this->hits($running, '//button[@value="start-the-export"]'));

        // Done: the button is back, and the page stands still.
        $shop->export = ['done' => 3000, 'total' => 3000];
        $done = $this->get($tool);
        self::assertSame(1, $this->hits($done, '//button[@value="start-the-export"]'));
        self::assertSame(0, $this->hits($done, '//p[contains(@class,"sui-refresh")]'));
    }

    // ------------------------------------------------------------------ the page reaches its reader

    public function testThePageIsShortEnoughToBeReadInFull(): void
    {
        self::assertLessThanOrEqual(
            self::LARGEST,
            strlen(self::page()),
            self::PAGE . ' is read in full before every tool that an assistant writes. Say less, or point to the README.',
        );
    }

    public function testThePageShipsWithThePackageAndTheReadmeLinksToItAtItsTop(): void
    {
        // "composer require" installs what no line of .gitattributes leaves out.
        foreach (file(self::ROOT . '/.gitattributes', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('~^(/\S+)\s+export-ignore~', $line, $left) === 1) {
                self::assertStringStartsNotWith($left[1] . '/', '/' . self::PAGE . '/', '.gitattributes leaves ' . self::PAGE . ' out of the package');
            }
        }

        // An assistant that opens the README of an installed package should not have to read all of it first.
        $top = implode("\n", array_slice(explode("\n", self::read('README.md')), 0, 12));
        self::assertStringContainsString('(' . self::PAGE . ')', $top, 'the README links to the page in its first lines');
    }

    // ------------------------------------------------------------------ helpers

    private static function read(string $path): string
    {
        $text = @file_get_contents(self::ROOT . '/' . $path);
        self::assertIsString($text, $path . ' is missing');

        return $text;
    }

    private static function page(): string
    {
        return self::read(self::PAGE);
    }

    /**
     * Every function of the library, with its signature on one line as the source has it:
     * "text(string $label, string $default = '', ...): string".
     *
     * @return array<string,string>
     */
    private static function signatures(): array
    {
        $source = (string) file_get_contents(self::ROOT . '/src/functions.php');
        preg_match_all('/^function (\w+)\((.*?)\)(: [^\n{]+?)?\s*\{/ms', $source, $found, PREG_SET_ORDER);

        // A function that this pattern misses would be missing from every check below.
        self::assertSame(preg_match_all('/^function /m', $source), count($found), 'every function of src/functions.php was read');

        $signatures = [];
        foreach ($found as $function) {
            $signatures[$function[1]] = self::oneLine($function[1] . '(' . $function[2] . ')' . ($function[3] ?? ''));
        }

        return $signatures;
    }

    /**
     * The names of the arguments of every function.
     *
     * @return array<string,list<string>>
     */
    private static function parameters(): array
    {
        $parameters = [];
        foreach (self::signatures() as $name => $signature) {
            preg_match_all('/\$(\w+)/', $signature, $names);
            $parameters[$name] = $names[1];
        }

        return $parameters;
    }

    /** Code on one line: any run of blanks and line breaks is one blank, and a list of arguments ends without a comma. */
    private static function oneLine(string $code): string
    {
        $code = trim((string) preg_replace('/\s+/', ' ', $code));

        return str_replace(['( ', ', )', ' )'], ['(', ')', ')'], $code);
    }

    private static function withoutComments(string $code): string
    {
        return (string) preg_replace('~//[^\n]*~', '', $code);
    }

    /** @return list<string> what stands in the php blocks of a markdown text */
    private static function blocks(string $markdown): array
    {
        preg_match_all('/^```php\n(.*?)^```$/ms', $markdown, $found);

        return $found[1];
    }

    /** True when a block holds signatures of the library, as the source has them, and nothing else. */
    private static function isListOfSignatures(string $block): bool
    {
        $rest = self::oneLine(self::withoutComments($block));
        $signatures = self::signatures();
        // The longest first: one signature may be the end of another.
        uasort($signatures, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $taken = 0;
        foreach ($signatures as $signature) {
            $rest = str_replace($signature, '', $rest, $count);
            $taken += $count;
        }

        return $taken > 0 && trim($rest) === '';
    }

    private static function asFile(string $block): string
    {
        return str_starts_with($block, '<?php') ? $block : "<?php\n" . $block;
    }

    /**
     * The functions that a piece of PHP calls by their plain name, each with the arguments it passes by name.
     * Methods, "new" and the declarations of functions are left out.
     *
     * @return list<array{string, list<string>}>
     */
    private static function calls(string $php): array
    {
        $tokens = array_values(array_filter(
            token_get_all($php),
            static fn (array|string $token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
        $names = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
        $members = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW];

        $calls = [];
        // For every bracket that is open: the call it belongs to, as an index into $calls, or null for any other bracket.
        $open = [];
        // The call whose bracket comes next.
        $next = null;

        foreach ($tokens as $i => $token) {
            $before = $tokens[$i - 1] ?? null;
            $after = $tokens[$i + 1] ?? null;

            if ($token === '(') {
                $open[] = $next;
                $next = null;
            } elseif ($token === ')') {
                array_pop($open);
            } elseif (is_array($token) && in_array($token[0], $names, true)) {
                if ($after === '(' && !(is_array($before) && in_array($before[0], $members, true))) {
                    $name = ltrim($token[1], '\\');
                    $calls[] = [str_starts_with($name, 'Runio\\ScriptUi\\') ? substr($name, strlen('Runio\\ScriptUi\\')) : $name, []];
                    $next = count($calls) - 1;
                } elseif ($token[0] === T_STRING && $after === ':' && in_array($before, ['(', ','], true) && is_int(end($open))) {
                    // "name:" right after "(" or "," is an argument passed by name.
                    $calls[end($open)][1][] = $token[1];
                }
            }
        }

        return $calls;
    }

    /**
     * The functions that a markdown text names outside of its blocks of code: "`button()`",
     * "`text('Your name')`", "`if (button(...))`".
     *
     * @return list<string>
     */
    private static function namedInText(string $markdown): array
    {
        $prose = (string) preg_replace('/^```.*?^```$/ms', '', $markdown);
        preg_match_all('/`([^`\n]+)`/', $prose, $spans);

        $names = [];
        foreach ($spans[1] as $span) {
            preg_match_all('/(?<![\w>:$\\\\])([a-z_][a-z0-9_]*)\(/', $span, $found);
            foreach ($found[1] as $name) {
                if (!in_array($name, ['if', 'fn', 'function', 'array', 'isset', 'foreach', 'while', 'use'], true)) {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The whole tool of the page that has this line in it, as something the kernel can run.
     * A whole tool is a block that starts with "<?php".
     *
     * @param array<string,mixed> $variables what the application hands to its tools
     */
    private function wholeTool(string $line, array $variables = []): \Closure
    {
        foreach (self::blocks(self::page()) as $block) {
            if (str_starts_with($block, '<?php') && str_contains($block, $line . "\n")) {
                $file = sys_get_temp_dir() . '/script-ui-page-' . bin2hex(random_bytes(6)) . '.php';
                file_put_contents($file, $block);
                $this->written[] = $file;

                return static function () use ($file, $variables): void {
                    extract($variables);

                    require $file;
                };
            }
        }

        self::fail(self::PAGE . ' has no whole tool with the line "' . $line . '".');
    }

    /** The short example that holds this piece of code. */
    private static function shortExample(string $piece): string
    {
        foreach (self::shortExamples() as [$block]) {
            if (str_contains($block, $piece)) {
                return $block;
            }
        }

        self::fail(self::PAGE . ' has no short example with "' . $piece . '".');
    }

    /**
     * A short example of the page as a tool: the lines as they stand there, under the imports
     * that a tool begins with.
     *
     * @param array<string,mixed> $variables what the application hands to its tools
     */
    private function partOfATool(string $block, array $variables): \Closure
    {
        $file = sys_get_temp_dir() . '/script-ui-page-' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($file, "<?php\n\nuse function Runio\\ScriptUi\\{" . implode(', ', array_keys(self::signatures())) . "};\n\n" . $block);
        $this->written[] = $file;

        return static function () use ($file, $variables): void {
            extract($variables);

            require $file;
        };
    }

    /** A stand-in for the code of an application, with the methods that the short examples call. */
    private static function shop(): object
    {
        return new class {
            /** @var list<array{string, int|float|null}> */
            public array $coupons = [];

            /** @var list<list<array<string,string>>> */
            public array $imported = [];

            /** @var array{done: int, total: int}|null */
            public ?array $export = null;

            public int $exportsStarted = 0;

            // It takes what it is given, so a test sees a coupon that should not have been added.
            public function addCoupon(string $code, int|float|null $percent): void
            {
                $this->coupons[] = [$code, $percent];
            }

            /** @param iterable<array<string,string>> $rows */
            public function import(iterable $rows): void
            {
                $this->imported[] = [...$rows];
            }

            /** @return list<array{id: int, total: float}> */
            public function allOrders(): array
            {
                return [['id' => 1, 'total' => 9.5]];
            }

            /** @return array{done: int, total: int}|null */
            public function latestExport(): ?array
            {
                return $this->export;
            }

            public function startExport(): void
            {
                ++$this->exportsStarted;
            }
        };
    }

    /** @return list<array{id: int, total: float}> twelve orders: more than one page of ten */
    private static function someOrders(): array
    {
        return array_map(static fn (int $n): array => ['id' => 1000 + $n, 'total' => $n * 2.5], range(1, 12));
    }
}
