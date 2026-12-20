<?php

declare(strict_types=1);

/**
 * The whole public interface: plain functions.
 *
 * A tool is a PHP script that calls them from top to bottom. Every time the
 * user changes an input or presses a button, the script runs again and each
 * input function returns the current value.
 *
 *     use function Runio\ScriptUi\{title, text, table, button, success};
 *
 *     title('Find orders');
 *     $email = text('Customer email');
 *     if ($email !== '') {
 *         table($orders->byEmail($email));
 *     }
 */

namespace Runio\ScriptUi;

// ------------------------------------------------------------------ display

/** The big heading of the page. The first one also names the browser tab. */
function title(string $text): void
{
    Runtime::page()->title($text);
}

/** A section heading. */
function heading(string $text): void
{
    Runtime::page()->heading($text);
}

/** A paragraph of plain text. Line breaks are kept. */
function note(string $text): void
{
    Runtime::page()->note($text);
}

/** Text in a fixed-width block, for code, SQL or log lines. */
function code(string $text): void
{
    Runtime::page()->code($text);
}

/** Any value as readable JSON. */
function json(mixed $value): void
{
    Runtime::page()->json($value);
}

/** A link. Only http, https and mailto addresses and paths on this site are accepted. */
function link(string $label, string $url, bool $newTab = false): void
{
    Runtime::page()->link($label, $url, $newTab);
}

/** A thin line between two parts of the page. */
function divider(): void
{
    Runtime::page()->divider();
}

/**
 * One number that matters, with an optional change such as "+4.2%".
 *
 * @param bool $inverse set it when going up is bad news (refunds, errors, churn)
 */
function metric(string $label, string|int|float $value, string|int|float|null $delta = null, bool $inverse = false): void
{
    Runtime::page()->metric($label, $value, $delta, $inverse);
}

/**
 * A bar that shows how far a task is: progress('Importing orders', $done, $total).
 *
 * It draws what the two numbers say in this run, and nothing moves by itself. For a task
 * that runs somewhere else, call refresh() on the same page: every run reads the numbers anew.
 *
 * @param string         $label what is counted. It names the bar, also for a screen reader,
 *                              so it must not be empty
 * @param int|float|null $value how much is done. Leave it out while nobody knows: the bar then
 *                              only says that work is going on
 * @param int|float      $max   how much there is to do. A value beyond it counts as all of it,
 *                              and one below 0 as nothing. While $max is 0 or less, or one of
 *                              the two is no number that can be counted with (NAN, INF), nobody
 *                              knows how far the task is, and the bar says that
 * @param string|null    $text  your own words beside the bar, in place of the percentage:
 *                              "1,200 of 3,000 orders". '' leaves the place empty
 */
function progress(string $label, int|float|null $value = null, int|float $max = 100, ?string $text = null): void
{
    Runtime::page()->progress($label, $value, $max, $text);
}

/** A message that something worked. Line breaks are kept. */
function success(string $text): void
{
    Runtime::page()->callout('success', $text);
}

/** A message that tells the user something they should know. Line breaks are kept. */
function info(string $text): void
{
    Runtime::page()->callout('info', $text);
}

/** A message that something needs care. Software that reads the page out says it at once. */
function warning(string $text): void
{
    Runtime::page()->callout('warning', $text);
}

/** A message that something went wrong. Software that reads the page out says it at once. What is wrong with one input belongs to field_error(). */
function error(string $text): void
{
    Runtime::page()->callout('error', $text);
}

// ------------------------------------------------------------------- inputs
//
// Every input takes an optional key. It names the form field and the saved
// value. By default it is made from the label. Two inputs or buttons with the
// same label on one page are an error until each has its own key, and so is a
// label that changes from run to run ("Amount (USD)", "Amount (EUR)"): give
// such an input a fixed key.

/** A single line of text. Returns what the user typed, trimmed. */
function text(string $label, string $default = '', ?string $placeholder = null, ?string $help = null, ?string $key = null): string
{
    return Runtime::page()->text($label, $default, $placeholder, $help, $key);
}

/** Several lines of text. */
function textarea(string $label, string $default = '', int $rows = 4, ?string $placeholder = null, ?string $help = null, ?string $key = null): string
{
    return Runtime::page()->textarea($label, $default, $rows, $placeholder, $help, $key);
}

/**
 * A number, kept between $min and $max. Returns null while the field is empty.
 * A whole number comes back as an int, anything else as a float.
 * With a whole-number $step the result is always a whole number.
 */
function number(
    string $label,
    int|float|null $default = null,
    int|float|null $min = null,
    int|float|null $max = null,
    int|float|null $step = null,
    ?string $help = null,
    ?string $key = null,
): int|float|null {
    return Runtime::page()->number($label, $default, $min, $max, $step, $help, $key);
}

/**
 * A choice from a list. Returns one of the options, never anything else.
 *
 * @param array<array-key,mixed> $options ['paid', 'shipped'] offers those values;
 *                                        [7 => 'Last 7 days', 30 => 'Last 30 days'] shows the texts and returns 7 or 30
 * @param bool|null              $byKey   PHP cannot tell [0 => 'No', 1 => 'Yes'] from the list ['No', 'Yes'].
 *                                        When the keys count up from 0 and are the values, say so with byKey: true
 */
function select(string $label, array $options, mixed $default = null, ?string $help = null, ?string $key = null, ?bool $byKey = null): mixed
{
    return Runtime::page()->select($label, $options, $default, $help, $key, $byKey);
}

/**
 * A choice from a short list, with every option in view. Returns one of the
 * options, never anything else: the first one until the user chooses another.
 *
 * It takes the options the way select() does. With more than a handful of
 * options, select() needs less room.
 *
 * @param array<array-key,mixed> $options    see select()
 * @param bool                   $horizontal the options stand side by side instead of one under the other
 * @param bool|null              $byKey      see select()
 */
function radio(
    string $label,
    array $options,
    mixed $default = null,
    bool $horizontal = false,
    ?string $help = null,
    ?string $key = null,
    ?bool $byKey = null,
): mixed {
    return Runtime::page()->radio($label, $options, $default, $horizontal, $help, $key, $byKey);
}

/**
 * Several choices from a list: a tick box for every option. Returns the ticked
 * options as a list, in the order of the options. Nothing ticked is an empty list.
 *
 * @param array<array-key,mixed> $options    see select()
 * @param array<array-key,mixed> $default    the options that are ticked until the user says otherwise
 * @param bool                   $horizontal the options stand side by side instead of one under the other
 * @param bool|null              $byKey      see select()
 *
 * @return list<mixed>
 */
function multiselect(
    string $label,
    array $options,
    array $default = [],
    bool $horizontal = false,
    ?string $help = null,
    ?string $key = null,
    ?bool $byKey = null,
): array {
    return Runtime::page()->multiselect($label, $options, $default, $horizontal, $help, $key, $byKey);
}

/** A tick box. */
function checkbox(string $label, bool $default = false, ?string $help = null, ?string $key = null): bool
{
    return Runtime::page()->checkbox($label, $default, $help, $key);
}

/** A date. Returns it as "YYYY-MM-DD", or null while the field is empty. */
function date_input(
    string $label,
    string|\DateTimeInterface|null $default = null,
    string|\DateTimeInterface|null $min = null,
    string|\DateTimeInterface|null $max = null,
    ?string $help = null,
    ?string $key = null,
): ?string {
    return Runtime::page()->date($label, $default, $min, $max, $help, $key);
}

/**
 * A field that takes a file from the user's computer.
 *
 * It returns the file once it is there, on every run, until the user removes
 * it or the tool forgets it:
 *
 *     $file = file_input('Orders', types: ['csv']);
 *     if ($file && button('Import')) {
 *         import($file->path);
 *         $file->forget();
 *     }
 *
 * The file lies in a folder that only PHP reads, for a day at most. Nothing
 * about it is trusted: its name is made safe, its content is whatever the user
 * sent, and its ending says nothing about what is in it.
 *
 * A field that is not drawn in a run gives its file up, as a text field loses
 * its text. That includes a run that ends above the field with stop() or an
 * early return.
 *
 * @param list<string>|null $types    the endings a file may have, such as ['csv', 'xlsx']. null takes every kind of file
 * @param bool              $multiple take several files, up to 20 and never more than PHP takes in one
 *                                    request (max_file_uploads in php.ini). The function then returns a list
 * @param int|null          $maxSize  the largest file in bytes. PHP's own limits (upload_max_filesize and
 *                                    post_max_size in php.ini) count as well, and the smaller one wins
 *
 * @return ($multiple is true ? list<Upload> : Upload|null) the file, or null while there is none.
 *                                                          With $multiple the files, in the order they arrived
 */
function file_input(
    string $label,
    ?array $types = null,
    bool $multiple = false,
    ?int $maxSize = null,
    ?string $help = null,
    ?string $key = null,
): Upload|array|null {
    return Runtime::page()->fileInput($label, $types, $multiple, $maxSize, $help, $key);
}

/**
 * Says what is wrong with what an input holds, right under that input. The
 * input is marked, and software that reads the page out says so too.
 *
 *     $amount = number('Amount');
 *     $email = text('Customer email');
 *
 *     if (button('Refund')) {
 *         if ($amount === null || $amount <= 0) {
 *             field_error('Amount', 'Enter an amount above 0.');
 *         }
 *         if (!str_contains($email, '@')) {
 *             field_error('Customer email', 'Enter an email address.');
 *         }
 *         if (valid()) {
 *             // do the work
 *         }
 *     }
 *
 * Call it below the input, in the same run: the input has to be on the page
 * already. After a pressed button the first input that is wrong gets the
 * keyboard focus, and an expander or a tab that hides it comes into sight.
 *
 * Nothing is kept of a message. It is there in the run that says it: checked
 * behind a button, it is gone with the next change on the page, and checked on
 * every run, it stays until the input is right. It does not stop the script
 * either: ask valid() before the work is done.
 *
 * @param string $field   the label of the input, exactly as it was written, or its key. Two inputs with
 *                        the same label are told apart by their keys. A name that is the key of one
 *                        input and the label of another means the one with that key
 * @param string $message what the user has to change. It is shown as text, and cut after 500 characters.
 *                        One input shows up to ten messages
 */
function field_error(string $field, string $message): void
{
    Runtime::page()->fieldError($field, $message);
}

/**
 * True as long as nothing was found wrong with an input in this run: no input
 * that was drawn so far shows a note that says what is wrong with it.
 *
 * Such a note comes from field_error(), or from file_input() when it turned a
 * file down in this run: one that is too large, or of the wrong kind. That
 * file did not arrive, and the user may believe that it is attached.
 */
function valid(): bool
{
    return Runtime::page()->valid();
}

// --------------------------------------------------------------------- data

/**
 * A table of rows. Click a column header to sort. A long table is shown one page at a time.
 *
 * Pass all rows: the table sorts all of them and cuts them into pages itself.
 *
 * Or pass a function, for a table that is too long for that. The table asks it for one page
 * at a time and hands it a TableQuery: the search, the order, a limit and an offset. The
 * function reads those rows from the database and returns them, and the table never holds
 * more than a page. Such a table sorts by the columns that $sortable names, searches when
 * the function does, and its ticks count for the page on the screen.
 *
 * @param iterable<mixed>|\Closure    $rows       arrays or objects, for example what a database query returned.
 *                                                Or a function that gets a TableQuery and returns the rows of one page
 * @param bool                        $selectable adds a tick box to every row. A tick stays when the page of the table changes,
 *                                                unless the rows come from a function
 * @param array<array-key,mixed>|null $columns    ['id', 'total'] to choose columns, ['id' => 'Order'] to also rename them
 * @param string                      $rowKey     the column that identifies a row. A row without it is known by what is in it:
 *                                                its tick is dropped when the row changes
 * @param int                         $pageSize   how many rows one page shows, from 1 to 200
 * @param bool                        $search     adds a search box. It filters the rows while the user types and reads
 *                                                the columns that are shown. A ticked row that it hides is not returned.
 *                                                With a function it only hands over what was typed: the function searches
 * @param string|null                 $empty      what to say when there are no rows. By default "No rows." in the language of the page
 * @param array<array-key,mixed>|null $sortable   with a function only: the columns whose headers sort, ['id', 'total'].
 *                                                ['customer' => 'c.name'] also says what the function gets for a column.
 *                                                The function only ever gets a value of this list, or null
 * @param \Closure|null               $count      with a function only: gets the search and returns how many rows there are.
 *                                                Without it the table shows no page count, only "Previous" and "Next"
 * @param array<array-key,mixed>|null $rowButtons a button in every row: the label => the function it calls with the row,
 *                                                exactly as it was passed in. ['Refund' => fn ($order) => $shop->refund($order['id'])].
 *                                                The function runs in the run that the click started, right after the table is
 *                                                drawn: call rerun() in it when it changes the rows. A row that the search
 *                                                hides, or that is gone since the page was drawn, is not acted on. A press can come twice (a double
 *                                                click): a function that changes the rows takes the row out of the list, so the
 *                                                second press finds it gone
 *
 * @return list<mixed> the rows the user ticked on all pages of the list, exactly as they were passed in (always empty unless $selectable).
 *                     With a function: the ticked rows of the page on the screen, as the function returned them
 */
function table(
    iterable|\Closure $rows,
    bool $selectable = false,
    ?array $columns = null,
    ?string $key = null,
    string $rowKey = 'id',
    int $pageSize = 25,
    bool $search = false,
    ?string $empty = null,
    ?array $sortable = null,
    ?\Closure $count = null,
    ?array $rowButtons = null,
): array {
    return Runtime::page()->table($rows, $selectable, $columns, $key, $rowKey, $pageSize, $search, $empty, $sortable, $count, $rowButtons);
}

/**
 * A bar or line chart of the rows.
 *
 * @param iterable<mixed>               $rows
 * @param string                        $x    the column with the labels along the bottom
 * @param string|array<array-key,mixed> $y    the column with the numbers; a list of columns draws several series,
 *                                            ['revenue' => 'Revenue (USD)'] also names them
 * @param string                        $type "bar" or "line"
 * @param bool                          $data also offer the numbers as a table under the chart
 */
function chart(
    iterable $rows,
    string $x,
    string|array $y,
    string $type = 'bar',
    ?string $title = null,
    int $height = 240,
    bool $data = true,
): void {
    Runtime::page()->chart($rows, $x, $y, $type, $title, $height, $data);
}

// ------------------------------------------------------------------ actions

/**
 * A button. Returns true only in the run that its click started, so
 * "if (button('Save')) { ... }" does the work exactly once per click.
 *
 * In a loop every button needs its own key, made from the row it belongs to:
 * button('Refund', key: 'refund-' . $order['id']).
 *
 * @param string      $style   "default", "primary" or "danger"
 * @param string|null $confirm a question to ask first. The button then returns true only after the user answered yes
 *                             to exactly this text. Keep it the same from run to run: with the time of day in it,
 *                             the answer would never fit the question
 * @param string|null $yes     the text of the answer that goes ahead. By default "Yes" in the language of the page
 * @param string|null $no      the text of the answer that does nothing. By default "Cancel" in the language of the page
 */
function button(
    string $label,
    string $style = 'default',
    ?string $confirm = null,
    ?string $yes = null,
    ?string $no = null,
    ?string $key = null,
): bool {
    return Runtime::page()->button($label, $style, $confirm, $yes, $no, $key);
}

/**
 * A button that hands the user a file.
 *
 *     download('Download CSV', $orders, 'orders.csv');
 *
 * Rows become a CSV file, or JSON when the name ends in ".json". Text is sent as
 * it is. A function is called only when the user asks for the file, so a slow
 * query does not run on every page view:
 *
 *     download('Export all', fn () => $db->fetchAll('SELECT * FROM orders'), 'orders.csv');
 *
 * The run ends where the file is made, as after stop(). A download is written to
 * the log like a pressed button, with the name and the size of the file. When the
 * log cannot be written (the callback throws or returns false), the file is not sent.
 *
 * The file is made in memory. No rows give an empty file: to still write the names
 * of the columns, pass csv($rows, columns: [...]).
 *
 * @param iterable<mixed>|string|\Closure $content rows, text, or a function that returns one of the two. A generator
 *                                                 can be read only once: when the page shows the same rows, pass
 *                                                 an array or a function
 * @param string                          $file    the name of the file, such as "orders.csv". It may contain what a
 *                                                 user typed: it is made safe. Its ending should come from you,
 *                                                 because the ending decides what a computer does with the file
 * @param string                          $style   "default", "primary" or "danger"
 */
function download(string $label, iterable|string|\Closure $content, string $file, string $style = 'default', ?string $key = null): void
{
    Runtime::page()->download($label, $content, $file, $style, $key);
}

/**
 * Rows as CSV text, for download() when the defaults do not fit:
 *
 *     download('Export', fn () => csv($orders, separator: ';'), 'orders.csv');
 *
 * @param iterable<mixed>             $rows
 * @param array<array-key,mixed>|null $columns       ['id', 'total'] to choose columns, ['id' => 'Order'] to also rename them.
 *                                                   By default every column, under its own name. For a very long export
 *                                                   name the columns: the rows are then written one by one and not kept
 * @param string                      $separator     what stands between two cells: ",", ";", "|", ":" or a tab.
 *                                                   Excel expects ";" where people write 1,5 for one and a half
 * @param bool                        $allowFormulas a spreadsheet runs a cell that starts with "=", "+", "-" or "@" as a
 *                                                   formula. By default such a cell gets a "'" in front, and numbers
 *                                                   are left alone. Pass true only when every cell comes from you
 * @param bool                        $bom           start the file with the mark that tells Excel the text is UTF-8
 */
function csv(iterable $rows, ?array $columns = null, string $separator = ',', bool $allowFormulas = false, bool $bom = true): string
{
    return Csv::write($rows, $columns, $separator, $allowFormulas, $bom);
}

// ------------------------------------------------------------- flow, layout

/**
 * Puts things side by side. Each argument is a function that draws one column:
 * fn () => ..., a method, or name(...). The name of a function in quotes is not run.
 */
function columns(callable ...$columns): void
{
    Runtime::page()->columns(...$columns);
}

/**
 * A part of the page under a line that opens and closes it. For what is not
 * needed every time: advanced options, the details of a row, a long explanation.
 *
 * The content always runs, and the inputs inside keep working and keep their
 * values while the part is closed. Closed only means out of sight. It does not
 * mean private: what is inside is in the page, for everybody who can open the tool.
 *
 * stop() inside ends this part and not the page.
 *
 * @param callable():mixed $content draws what is inside: fn () => ..., a method, or name(...).
 *                                  The name of a function in quotes is not run
 * @param bool             $open    how it starts. From then on it stays the way the user left it
 */
function expander(string $label, callable $content, bool $open = false, ?string $key = null): void
{
    Runtime::page()->expander($label, $content, $open, $key);
}

/**
 * Parts of the page behind headers, one of them in view at a time. For a page
 * that holds more than one screen should show at once: the orders, the
 * customers and the settings of a shop.
 *
 * Every tab runs on every run, whichever is in view. The inputs behind the
 * others keep working and keep their values, and changing the tab needs no
 * run of the tool. Work that takes long belongs behind a button.
 *
 * A tab that is not open is out of sight, not private: it is in the page, for
 * everybody who can open the tool. stop() inside a tab ends that tab and not the page.
 *
 * @param array<array-key,callable():mixed> $tabs the label of each tab and the function that draws it:
 *                                                ['Orders' => fn () => table($orders), 'Settings' => $settings].
 *                                                The name of a function in quotes is not run
 */
function tabs(array $tabs, ?string $key = null): void
{
    Runtime::page()->tabs($tabs, $key);
}

/**
 * Several inputs that are sent together, with one button. A change inside the
 * form runs nothing: the tool runs once, when the button is pressed. For a long
 * form with a slow query behind it.
 *
 *     $status = [];
 *     $from = null;
 *     form(function () use (&$status, &$from): void {
 *         $status = multiselect('Status', ['paid', 'shipped', 'refunded']);
 *         $from = date_input('Placed from');
 *     }, 'Show orders');
 *
 *     table($shop->orders($status, $from));
 *
 * Every input inside returns what the form sent when its button was last
 * pressed, on every run, until it is pressed again. Before the first press that
 * is its default, or what a link filled in. A run that starts somewhere else
 * (another input, a button, a page of a table, refresh()) does not send the
 * form: the script goes on with what it sent last, and the page still shows
 * what the user changed, for the next press. A reload forgets those changes.
 *
 * Enter in a line of text presses the button of its form. A press is written to
 * the log like a pressed button, and it sends what the form holds, also when
 * field_error() then finds something wrong with it: ask valid() before the work.
 *
 * A form holds inputs, text, columns(), expander() and tabs(). It does not hold
 * a button(), a download(), a table(), a file_input(), refresh() or another form:
 * each of those runs the tool by itself. stop() inside ends the form, and its
 * button is still drawn. A form carries up to 500 fields and 16 MiB, a
 * multiselect() inside it takes up to 500 options, and a page holds up to 50 forms.
 *
 * @param callable():mixed $content draws the inputs: a function (), a method, or name(...).
 *                                  The name of a function in quotes is not run
 * @param string           $button  the label of the button that sends the form. The key of the form
 *                                  is made from it, as a button's is from its label
 *
 * @return bool true only in the run that the button started, as button() does
 */
function form(callable $content, string $button, ?string $key = null): bool
{
    return Runtime::page()->form($content, $button, $key);
}

/**
 * Lets the page run again by itself, so that a dashboard or the state of a queue
 * stays up to date while somebody looks at it. Where it is called, a small line
 * says when the page was made, with a button that pauses it.
 *
 * Every refresh is a whole run of the script, so the rate should fit the work:
 * the next run starts $seconds after the answer to the last one, never before.
 * Call it near the top, and not inside expander() or tabs(): its line must be in
 * sight. A page that ends before it reaches the call stops refreshing.
 *
 * A refresh waits while the user is in the middle of something: typing, choosing
 * from a list, answering the question of a button, or moving the mouse. It
 * presses no button, writes nothing to the log and changes nothing that the
 * tool remembers. Without JavaScript nothing refreshes.
 *
 * It is a whole run all the same: what the script does on every run, it now does
 * every few seconds with nobody at the page. Work that changes something belongs
 * behind a button. And the login check runs for it like for any request: one that
 * counts the time without a request should leave out those with the header
 * "X-Script-Ui: refresh".
 *
 * @param int      $seconds   the wait between an answer and the next run: 2 or more
 * @param int|null $stopAfter the page stops by itself when nobody touched it for this many seconds,
 *                            and says so. An hour by default: a page that keeps asking keeps its
 *                            session alive. It has to be longer than $seconds. null: never, for a
 *                            screen on a wall
 */
function refresh(int $seconds, ?int $stopAfter = 3600): void
{
    Runtime::page()->refresh($seconds, $stopAfter);
}

/**
 * Ends the run here. Everything drawn so far is shown.
 *
 * Inside expander() and tabs() it ends that part only, and the rest of the page
 * still runs. So it is no permission check there. Decide who may see or do
 * something before the part is drawn, or right where the work is done.
 */
function stop(): never
{
    Runtime::page()->stop();
}

/**
 * Ends the run and loads the page again from the top. Call it after a button did
 * its work, so that tables above the button show the new data. Messages written
 * with success(), info(), warning() or error() after the click are kept.
 */
function rerun(): never
{
    Runtime::page()->rerun();
}

// ------------------------------------------------------------------ hosting

/** Who is using the tool: what the login check returned. Null when there is no login check. */
function user(): ?string
{
    return Runtime::page()->user;
}

/**
 * Settings for tools that are opened directly as scripts. Call it before anything is drawn,
 * typically in a file that every tool includes.
 *
 * @param callable|null $auth  the login check: receives the request, returns the user's name, or null to refuse
 * @param callable|null $log   called with an array for every button a user presses and every file a user downloads.
 *                             It should throw or return false when the entry could not be written: a download is then not sent
 * @param bool|null     $debug show error details in the page. By default they are shown only without a login check,
 *                             where nobody but this computer gets in. With a login check, pass true where you develop
 * @param string|null   $name  the name of the tool collection
 * @param string|null                 $language the language of the built-in texts ("Yes", "Reset", "No rows.") on every page:
 *                                              "en", "ar" or "de", or a language you pass the texts for.
 *                                              By default each page follows the language its title is written in
 * @param array<array-key,mixed>|null $texts    your own built-in texts, per language: ['de' => ['page.reset' => 'Leeren']].
 *                                              All texts and their ids are in resources/texts/en.php
 * @param string|null                 $uploads  the folder that keeps uploaded files until a tool is done with them.
 *                                              It must not be a folder the web server serves. By default a folder
 *                                              of its own inside PHP's temp folder
 * @param callable|null               $allow    who may open which script: receives what the login check returned, and
 *                                              the id of the script (its file name without ".php"), and returns true
 *                                              or false. See serve()
 */
function configure(
    ?callable $auth = null,
    ?callable $log = null,
    ?bool $debug = null,
    ?string $name = null,
    ?string $language = null,
    ?array $texts = null,
    ?string $uploads = null,
    ?callable $allow = null,
): void {
    Runtime::configure($auth, $log, $debug, $name, $language, $texts, $uploads, $allow);
}

/**
 * Deletes the uploaded files that are older than a day. The library does this
 * itself while files arrive. Call it from a scheduled job when the files of
 * users who left must not wait for the next upload to be cleaned away.
 *
 * The job has to run as the system user that runs PHP for the web server.
 * As another user it finds another folder, and nothing in it.
 *
 * @param string|null $folder the folder you passed as uploads:. null: the folder of this
 *                            system user inside PHP's temp folder
 *
 * @return int how many files were deleted
 */
function clean_uploads(?string $folder = null): int
{
    return (new UploadFolder($folder))->clean();
}

/**
 * Serves every PHP file in a folder as a tool, with a page that lists them.
 *
 * Without $auth the tools only answer to a browser on the computer they run on.
 * That check cannot see through every proxy or tunnel: anything that can be
 * reached from outside needs $auth.
 *
 * @param callable|null $auth  the login check: receives the request, returns the user's name, or null to refuse
 * @param callable|null $log   called with an array for every button a user presses and every file a user downloads.
 *                             It should throw or return false when the entry could not be written: a download is then not sent
 * @param bool|null     $debug show error details in the page. By default only without $auth; with it, pass true where you develop
 * @param string|null   $base  null: one address, tools are chosen with "?_tool=id".
 *                          A path such as "/admin/tools": tools get the addresses "/admin/tools/{id}"
 *                          (the web server must send those addresses to the script that calls serve()).
 * @param string|null                 $language the language of the built-in texts ("Yes", "Reset", "No rows.") on every page:
 *                                              "en", "ar" or "de", or a language you pass the texts for.
 *                                              By default each page follows the language its title is written in
 * @param array<array-key,mixed>|null $texts    your own built-in texts, per language: ['de' => ['page.reset' => 'Leeren']].
 *                                              All texts and their ids are in resources/texts/en.php
 * @param string|null                 $uploads  the folder that keeps uploaded files until a tool is done with them.
 *                                              It must not be a folder the web server serves. By default a folder
 *                                              of its own inside PHP's temp folder
 * @param callable|null               $allow    who may open which tool: receives what the login check returned (a name,
 *                                              a number or your user object; null when it only said true, or when
 *                                              there is none), and the id of a tool (its file name without ".php"),
 *                                              and returns true or false. A tool that is not allowed is left out of
 *                                              the list, and answers "Not allowed" before anything of it runs. Without
 *                                              it everybody who gets past the login check may open every tool
 * @param array<array-key,mixed>|null $variables variables for every tool of the folder, by name: ['orders' => $orders]
 *                                              makes $orders in each tool. A tool is a script of its own and sees no
 *                                              variable of yours otherwise
 */
function serve(
    string $directory,
    ?callable $auth = null,
    ?callable $log = null,
    ?string $name = null,
    ?bool $debug = null,
    ?string $base = null,
    ?string $language = null,
    ?array $texts = null,
    ?string $uploads = null,
    ?callable $allow = null,
    ?array $variables = null,
): void {
    Runtime::serve($directory, $auth, $log, $name, $debug, $base, $language, $texts, $uploads, $allow, $variables);
}

/**
 * serve() for an application that sends its pages itself, as one built on
 * Symfony or Laravel does. It works out the same page, and hands it back
 * instead of sending it: the status, the headers and the body. A controller
 * makes the response of its framework from them:
 *
 *     $page = respond(__DIR__ . '/../../tools', base: '/admin/tools', session: $request->getSession());
 *
 *     return new Response($page->body, $page->status, $page->headers);
 *
 * The headers belong to the answer, and so does the status. Pass all of them
 * on: they say where a pressed button leads on to, what a file is called and
 * of which kind it is, that the page is not to be kept, and which script the
 * page may run.
 *
 * The request is the one PHP itself is working on ($_SERVER, $_GET, $_POST and
 * $_FILES). The test client of a framework does not fill those in, so a tool
 * cannot be tried with it.
 *
 * Every setting is the one of serve(), and there is one more:
 *
 * @param callable|null               $auth      see serve()
 * @param callable|null               $log       see serve()
 * @param string|null                 $name      see serve()
 * @param bool|null                   $debug     see serve()
 * @param string|null                 $base      see serve(). In an application it is the path of the route
 *                                               that leads to the controller, as the browser sees it
 * @param string|null                 $language  see serve()
 * @param array<array-key,mixed>|null $texts     see serve()
 * @param string|null                 $uploads   see serve()
 * @param callable|null               $allow     see serve()
 * @param array<array-key,mixed>|null $variables see serve()
 * @param object|null                 $session   the session of your application: the tools keep what they have to keep
 *                                               in it, under one key, and a logout of your application ends that too.
 *                                               An object with get() and set(), as in Symfony, or with get() and
 *                                               put(), as in Laravel. null: PHP's own session
 *
 * @return Http\Response the page: ->status, ->headers and ->body
 */
function respond(
    string $directory,
    ?callable $auth = null,
    ?callable $log = null,
    ?string $name = null,
    ?bool $debug = null,
    ?string $base = null,
    ?string $language = null,
    ?array $texts = null,
    ?string $uploads = null,
    ?callable $allow = null,
    ?array $variables = null,
    ?object $session = null,
): Http\Response {
    return Runtime::respond($directory, $auth, $log, $name, $debug, $base, $language, $texts, $uploads, $allow, $variables, $session);
}
