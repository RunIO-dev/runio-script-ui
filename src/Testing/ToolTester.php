<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Testing;

use Runio\ScriptUi\Config;
use Runio\ScriptUi\Http\Request;
use Runio\ScriptUi\Http\Response;
use Runio\ScriptUi\Kernel;
use Runio\ScriptUi\Session\ArraySession;
use Runio\ScriptUi\ToolFinder;
use Runio\ScriptUi\UploadFolder;

/**
 * Tries a tool in a unit test, without a browser and without a web server.
 *
 *     $tool = ToolTester::open(__DIR__ . '/../tools/refund.php', 'ava@example.com')
 *         ->fill('Customer email', 'ava@example.com')
 *         ->tick('#1042')
 *         ->press('Refund selected')
 *         ->press('Yes');
 *
 *     $this->assertSame(['Refunded 1 order.'], $tool->messages('success'));
 *
 * The tool runs the way serve() runs it, through the same checks, and the
 * tester reads the page that comes back the way a user reads it: fields by
 * their labels, buttons by their texts, tables by their headers. Each change
 * runs the tool again, as it does in the browser.
 *
 * Every tester has a session of its own, which lives as long as the tester.
 *
 * For tests only. It shows error details and takes files from any path, so it
 * has no place in the code that answers a request.
 */
final class ToolTester
{
    private const KINDS = ['success', 'info', 'warning', 'error'];

    /** A page that sends the browser on more often than this goes round in circles. */
    private const MAX_REDIRECTS = 5;

    private \DOMXPath $xpath;

    /** The page as it came from the server. */
    private string $html = '';

    /** @var array{name: string, type: string, content: string}|null */
    private ?array $file = null;

    private function __construct(
        private readonly Kernel $kernel,
        private readonly ToolFinder $finder,
        private readonly string $id,
    ) {
    }

    /**
     * Opens a tool, as a user who opens its address in a browser.
     *
     * @param string      $file the tool, a file such as "tools/refund.php"
     * @param string|null $user who uses it: what user() gives the tool. null: nobody is logged in
     */
    public static function open(string $file, ?string $user = null): self
    {
        if (!class_exists(\DOMDocument::class)) {
            throw new \LogicException('ToolTester reads the page with the dom extension of PHP. Switch it on to try a tool.');
        }
        if (!is_file($file)) {
            throw new \InvalidArgumentException(sprintf('There is no tool file "%s".', $file));
        }

        $id = ToolFinder::idOf(basename($file));
        if ($id === null) {
            throw new \InvalidArgumentException(sprintf(
                '"%s" is not the name of a tool. A tool is a file such as "refund.php": lower-case letters, digits, "-" and "_", '
                . 'and it does not start with "_".',
                basename($file),
            ));
        }

        $kernel = new Kernel(
            new Config(auth: $user === null ? null : static fn (): string => $user, debug: true),
            new ArraySession(),
            new UploadFolder(
                // The file of a test is copied and stays where it is. It is not moved away, as an upload would be.
                move: static fn (string $from, string $to): bool => copy($from, $to),
                // What PHP takes is set up on the web server and not here. The limits of the tool still count.
                fileLimit: 0,
                bodyLimit: 0,
                switchedOn: true,
            ),
        );

        $tester = new self($kernel, new ToolFinder(dirname($file)), $id);
        $tester->send('GET', '/' . $id);

        return $tester;
    }

    /**
     * Changes a field and runs the tool again, as the page does when a user
     * changes it. A field inside form() only changes on the page: press() the
     * button of the form to send it. Until then value() gives what the page shows.
     *
     * A list, a group of round buttons: the text of the option. A group of tick
     * boxes: a list of the texts of the options that are ticked, and no others.
     * A tick box: true or false. A date: "2026-12-24" or a DateTimeInterface.
     * Everything else: the text, or a number.
     *
     * @param string $label the label of the field, exactly as the tool wrote it, or its key
     */
    public function fill(string $label, mixed $value): self
    {
        $field = $this->field($label);

        if ($field->tagName === 'fieldset') {
            $boxes = $this->nodes('.//input[@type="radio" or @type="checkbox"]', $field);
            $isRadio = $boxes !== [] && $boxes[0]->getAttribute('type') === 'radio';
            $wanted = $isRadio ? [self::option($label, $value)] : array_map(static fn (mixed $one): string => self::option($label, $one), is_array($value) ? array_values($value) : [$value]);
            $offered = array_map(fn (\DOMElement $box): string => $this->text($box->parentNode ?? $box), $boxes);
            foreach ($wanted as $one) {
                self::assertOneOption($label, $one, $offered);
            }
            foreach ($boxes as $index => $box) {
                self::tickIf($box, in_array($offered[$index], $wanted, true));
            }
        } elseif ($field->tagName === 'select') {
            $wanted = self::option($label, $value);
            $options = $this->nodes('.//option', $field);
            $offered = array_map(fn (\DOMElement $option): string => $this->text($option), $options);
            self::assertOneOption($label, $wanted, $offered);
            foreach ($options as $index => $option) {
                $offered[$index] === $wanted ? $option->setAttribute('selected', 'selected') : $option->removeAttribute('selected');
            }
        } elseif ($field->tagName === 'textarea') {
            // The page writes a line break after the opening tag, which a browser drops. So does submit().
            $field->textContent = "\n" . self::plain($label, $value);
        } else {
            $type = strtolower($field->getAttribute('type'));
            if ($type === 'file') {
                throw new \LogicException(sprintf('"%s" takes files. Hand them over with upload().', $label));
            }
            if ($type === 'date' && !is_string($value) && !$value instanceof \DateTimeInterface) {
                throw new \InvalidArgumentException(sprintf('"%s" is a date: fill it with a text such as "2026-12-24" or a DateTimeInterface, not %s.', $label, get_debug_type($value)));
            }
            if ($type === 'checkbox') {
                if (!is_bool($value)) {
                    throw new \InvalidArgumentException(sprintf('"%s" is a tick box: fill it with true or false, not %s.', $label, get_debug_type($value)));
                }
                self::tickIf($field, $value);
            } else {
                $field->setAttribute('value', $value instanceof \DateTimeInterface && $type === 'date' ? $value->format('Y-m-d') : self::plain($label, $value));
            }
        }

        // A field of a form() is sent with the button of the form.
        if ($this->nodes('ancestor::*[@data-sui-form]', $field) !== []) {
            return $this;
        }

        return $this->submit();
    }

    /**
     * Chooses one file or several for a file field. They are sent at once, as
     * the page sends a file as soon as it is chosen. The files are copied, and
     * stay where they are.
     *
     * @param string              $label the label of the field, or its key
     * @param string|list<string> $file  the path of the file, or of each file
     */
    public function upload(string $label, string|array $file): self
    {
        $field = $this->field($label);
        if ($field->tagName !== 'input' || strtolower($field->getAttribute('type')) !== 'file') {
            throw new \LogicException(sprintf('"%s" takes no files. Change it with fill().', $label));
        }

        $paths = is_array($file) ? array_values($file) : [$file];
        $multiple = $field->hasAttribute('multiple');
        if (!$multiple && count($paths) !== 1) {
            throw new \LogicException(sprintf('"%s" takes one file, and got %d.', $label, count($paths)));
        }

        $sent = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
        foreach ($paths as $path) {
            if (!is_string($path) || !is_file($path)) {
                throw new \InvalidArgumentException(sprintf('There is no file "%s" to upload.', is_string($path) ? $path : get_debug_type($path)));
            }
            $sent['name'][] = basename($path);
            $sent['type'][] = 'application/octet-stream';
            $sent['tmp_name'][] = $path;
            $sent['error'][] = UPLOAD_ERR_OK;
            $sent['size'][] = (int) filesize($path);
        }

        $name = $field->getAttribute('name');
        $files = $multiple
            ? [substr($name, 0, -2) => $sent]
            : [$name => array_map(static fn (array $part): mixed => $part[0], $sent)];

        return $this->submit(files: $files);
    }

    /**
     * Ticks rows of a table and runs the tool again. A row is named by a text
     * that one of its cells holds, exactly, and only one row on the page may hold
     * it: its id, for example. Rows that are ticked already stay ticked.
     *
     * @param int|string|list<int|string> $rows  the row, or the rows
     * @param string                      $table the key of the table: "table" for the first one, "table-2" for the second
     */
    public function tick(int|string|array $rows, string $table = 'table'): self
    {
        $lines = $this->nodes('//*[@data-sui-scroll=' . self::quote($table) . ']//tbody/tr[td[contains(concat(" ", @class, " "), " sui-pick ")]]');
        if ($lines === []) {
            throw new \LogicException(sprintf('The page has no table "%s" with tick boxes, or it shows no rows.', $table));
        }

        foreach (is_array($rows) ? $rows : [$rows] as $wanted) {
            $wanted = (string) $wanted;
            $found = array_values(array_filter($lines, fn (\DOMElement $line): bool => in_array($wanted, $this->cells($line), true)));
            if ($found === []) {
                throw new \LogicException(sprintf('No row on this page of the table "%s" holds "%s". A cell counts with the text it shows, such as "1,042" for 1042.', $table, $wanted));
            }
            if (count($found) > 1) {
                throw new \LogicException(sprintf('%d rows of the table "%s" hold "%s". Name a text that only one row holds, such as its id.', count($found), $table, $wanted));
            }
            $box = $this->nodes('.//input[@type="checkbox"]', $found[0])[0] ?? null;
            if ($box === null || $box->hasAttribute('disabled')) {
                throw new \LogicException(sprintf('The row that holds "%s" cannot be ticked now: the page shows its box switched off.', $wanted));
            }
            $box->setAttribute('checked', 'checked');
        }

        return $this->submit();
    }

    /**
     * Presses a button: one of the tool, an answer to its question, a tab, a
     * page of a table, a header that sorts.
     *
     * @param string $label the text of the button, or what it says to a screen reader, or the key of a button()
     */
    public function press(string $label): self
    {
        $buttons = $this->nodes('//form[@id="sui-form"]//button[not(@type) or @type="submit"]');

        $found = array_values(array_filter($buttons, fn (\DOMElement $button): bool => $this->text($button) === $label));
        $found = $found !== [] ? $found : array_values(array_filter($buttons, static fn (\DOMElement $button): bool => $button->getAttribute('aria-label') === $label));
        $found = $found !== [] ? $found : array_values(array_filter($buttons, static fn (\DOMElement $button): bool => $button->getAttribute('id') === 'b-' . $label));

        if ($found === []) {
            $named = array_values(array_unique(array_filter(array_map(fn (\DOMElement $button): string => $this->text($button), $buttons))));
            throw new \LogicException(sprintf('No button on the page is called "%s". The buttons are: %s.', $label, self::listed($named)));
        }
        if (count($found) > 1) {
            // The buttons in the rows of a table share their text. A screen reader tells them apart by the row.
            $rows = array_values(array_unique(array_filter(array_map(static fn (\DOMElement $button): string => $button->getAttribute('aria-label'), $found))));
            if (count($rows) === count($found)) {
                throw new \LogicException(sprintf('%d buttons on the page are called "%s", one in each row of a table. Press one by what it is called for its row: %s.', count($found), $label, self::listed($rows)));
            }

            throw new \LogicException(sprintf('%d buttons on the page are called "%s". Give each button() a key: of its own, and press it by that key.', count($found), $label));
        }

        if ($found[0]->hasAttribute('disabled')) {
            throw new \LogicException(sprintf('"%s" cannot be pressed now: the page shows it switched off.', $label));
        }

        $click = $found[0]->hasAttribute('name') ? [$found[0]->getAttribute('name') => $found[0]->getAttribute('value')] : [];

        return $this->submit($click);
    }

    /**
     * What the page says in its boxes: what the tool said with success(),
     * info(), warning() and error(). Lines stay apart with "\n".
     *
     * @param string|null $kind "success", "info", "warning" or "error". null: all of them, in the order of the page
     *
     * @return list<string>
     */
    public function messages(?string $kind = null): array
    {
        if ($kind !== null && !in_array($kind, self::KINDS, true)) {
            throw new \LogicException(sprintf('A message is "success", "info", "warning" or "error", not "%s".', $kind));
        }

        $boxes = $this->nodes('//form[@id="sui-form"]//div[contains(concat(" ", @class, " "), " sui-callout ")]');
        $texts = [];
        foreach ($boxes as $box) {
            $classes = explode(' ', $box->getAttribute('class'));
            if ($kind === null ? array_intersect($classes, array_map(static fn (string $one): string => 'sui-' . $one, self::KINDS)) !== [] : in_array('sui-' . $kind, $classes, true)) {
                $texts[] = $this->text($box, true);
            }
        }

        return $texts;
    }

    /**
     * What a field shows now. A list or a group of round buttons: the text of
     * the chosen option, or null. A group of tick boxes: the texts of the ticked
     * options. A tick box: true or false. A file field: the names of its files.
     * Everything else: the text.
     *
     * @param string $label the label of the field, or its key
     *
     * @return string|bool|list<string>|null
     */
    public function value(string $label): string|bool|array|null
    {
        $field = $this->field($label);

        if ($field->tagName === 'fieldset') {
            $ticked = [];
            $isRadio = false;
            foreach ($this->nodes('.//input[@type="radio" or @type="checkbox"]', $field) as $box) {
                $isRadio = $box->getAttribute('type') === 'radio';
                if ($box->hasAttribute('checked')) {
                    $ticked[] = $this->text($box->parentNode ?? $box);
                }
            }

            return $isRadio ? ($ticked[0] ?? null) : $ticked;
        }
        if ($field->tagName === 'select') {
            $options = $this->nodes('.//option', $field);
            $chosen = array_values(array_filter($options, static fn (\DOMElement $option): bool => $option->hasAttribute('selected')))[0] ?? $options[0] ?? null;

            return $chosen === null ? null : $this->text($chosen);
        }
        if ($field->tagName === 'textarea') {
            return self::fromBrowser((string) preg_replace('/^\r?\n/', '', $field->textContent));
        }

        $type = strtolower($field->getAttribute('type'));
        if ($type === 'checkbox') {
            return $field->hasAttribute('checked');
        }
        if ($type === 'file') {
            $box = $field->parentNode;

            return array_map(fn (\DOMElement $name): string => $this->text($name), $box === null ? [] : $this->nodes('.//*[contains(concat(" ", @class, " "), " sui-file-name ")]', $box));
        }

        return $field->getAttribute('value');
    }

    /**
     * The rows that a table shows on its page now: the text of each cell by the
     * header of its column. Empty when the table shows no rows, or when the page
     * has no table of that key.
     *
     * @param string $table the key of the table: "table" for the first one, "table-2" for the second
     *
     * @return list<array<string,string>>
     */
    public function rows(string $table = 'table'): array
    {
        $grid = $this->nodes('//*[@data-sui-scroll=' . self::quote($table) . ']//table')[0] ?? null;
        if ($grid === null) {
            return [];
        }

        $headers = array_map(fn (\DOMElement $cell): string => $this->text($cell), $this->nodes('./thead/tr/th[not(contains(concat(" ", @class, " "), " sui-pick "))]', $grid));
        $rows = [];
        foreach ($this->nodes('./tbody/tr', $grid) as $line) {
            $rows[] = array_combine($headers, $this->cells($line));
        }

        return $rows;
    }

    /**
     * The file that the last action brought: a download that was pressed. null
     * when it brought none.
     *
     * @return array{name: string, type: string, content: string}|null
     */
    public function download(): ?array
    {
        return $this->file;
    }

    /** The page as the server sent it last. */
    public function html(): string
    {
        return $this->html;
    }

    // ---------------------------------------------------------------- sending

    /**
     * Sends the form as it stands on the page, as the browser would.
     *
     * @param array<string,string>   $click the button that was pressed
     * @param array<string,mixed>    $files files as PHP hands them over in $_FILES
     */
    private function submit(array $click = [], array $files = []): self
    {
        $form = $this->nodes('//form[@id="sui-form"]')[0] ?? null;
        if ($form === null) {
            throw new \LogicException('The page has no form to send.');
        }

        $pairs = [];
        foreach ($this->nodes('.//input[@name] | .//select[@name] | .//textarea[@name]', $form) as $field) {
            if ($field->hasAttribute('disabled')) {
                continue;
            }

            $type = strtolower($field->getAttribute('type'));
            if ($field->tagName === 'select') {
                $options = $this->nodes('.//option', $field);
                $chosen = array_values(array_filter($options, static fn (\DOMElement $option): bool => $option->hasAttribute('selected')))[0] ?? $options[0] ?? null;
                if ($chosen === null) {
                    continue;
                }
                $value = $chosen->getAttribute('value');
            } elseif ($field->tagName === 'textarea') {
                // A browser drops a line break right after the opening tag, and sends every line break as "\r\n".
                $value = (string) preg_replace('/\r\n|\r|\n/', "\r\n", (string) preg_replace('/^\r?\n/', '', $field->textContent));
            } elseif (in_array($type, ['checkbox', 'radio'], true)) {
                if (!$field->hasAttribute('checked')) {
                    continue;
                }
                $value = $field->getAttribute('value');
            } elseif (in_array($type, ['submit', 'button', 'reset', 'file', 'image'], true)) {
                continue;
            } else {
                $value = $field->getAttribute('value');
            }

            $pairs[] = rawurlencode($field->getAttribute('name')) . '=' . rawurlencode($value);
        }
        foreach ($click as $name => $value) {
            $pairs[] = rawurlencode($name) . '=' . rawurlencode($value);
        }
        parse_str(implode('&', $pairs), $fields);

        $action = $form->getAttribute('action');
        $path = (string) parse_url($action, PHP_URL_PATH);
        parse_str((string) parse_url($action, PHP_URL_QUERY), $query);

        $this->send('POST', $path === '' ? '/' . $this->id : $path, $query, $fields, $files);

        return $this;
    }

    /**
     * @param array<array-key,mixed> $query
     * @param array<array-key,mixed> $fields
     * @param array<array-key,mixed> $files
     */
    private function send(string $method, string $path, array $query = [], array $fields = [], array $files = []): void
    {
        $this->file = null;
        $request = new Request($method, $path, $query, $fields, ['Host' => 'localhost'], files: $files);
        $response = $this->kernel->serve($request, $this->finder, '');

        for ($redirects = 0; $response->status === 303 && $redirects < self::MAX_REDIRECTS; $redirects++) {
            // rerun() and the link that clears the form: the browser loads the address it is sent to.
            $location = (string) $response->header('Location');
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
            $response = $this->kernel->serve(new Request('GET', (string) parse_url($location, PHP_URL_PATH), $query, [], ['Host' => 'localhost']), $this->finder, '');
        }
        if ($response->status === 303) {
            throw new \LogicException(sprintf('The tool "%s" sent the browser on more than %d times in a row.', $this->id, self::MAX_REDIRECTS));
        }

        $this->take($response);
    }

    private function take(Response $response): void
    {
        if ($response->alreadySent) {
            throw new \LogicException(sprintf('The tool "%s" sent an answer of its own, past the page. ToolTester cannot read it.', $this->id));
        }

        $name = $response->header('X-Script-Ui-Download');
        if ($name !== null && $response->status === 200) {
            // The browser saves the file, and the page stays as it is.
            $this->file = ['name' => rawurldecode($name), 'type' => (string) $response->header('Content-Type'), 'content' => $response->body];

            return;
        }

        $this->read($response->body);

        if ($response->status === 500) {
            $failure = $this->nodes('//div[contains(concat(" ", @class, " "), " sui-callout ")][strong]')[0] ?? null;
            $trace = $failure === null ? [] : $this->nodes('.//details', $failure);
            foreach ($trace as $details) {
                $details->parentNode?->removeChild($details);
            }

            throw new \RuntimeException(sprintf(
                'The tool "%s" failed: %s',
                $this->id,
                $failure === null ? 'the server answered with the status 500.' : str_replace("\n", ' ', $this->text($failure, true)),
            ));
        }
        if ($response->status !== 200) {
            // Refused or not found: the page says why in its heading and the text under it.
            $said = array_map(fn (\DOMElement $part): string => $this->text($part), $this->nodes('//main//h1 | //main//p'));

            throw new \RuntimeException(sprintf('The tool "%s" was not shown. The server answered with the status %d: %s', $this->id, $response->status, implode(' ', $said)));
        }
    }

    private function read(string $html): void
    {
        $this->html = $html;

        $page = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $page->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->xpath = new \DOMXPath($page);
    }

    // ---------------------------------------------------------------- reading

    /**
     * The control of a field: an input, a list, a text area, or the group of a
     * set of options. Found by its label, then by what it says to a screen
     * reader (the search box of a table), then by its key.
     */
    private function field(string $label): \DOMElement
    {
        $found = [];
        $labels = [];
        foreach ($this->nodes('//form[@id="sui-form"]//label | //form[@id="sui-form"]//legend') as $tag) {
            $control = match (true) {
                $tag->tagName === 'legend' => $tag->parentNode,
                $tag->hasAttribute('for') => $this->xpath->document->getElementById($tag->getAttribute('for')),
                default => $this->nodes('./input[@type="checkbox"]', $tag)[0] ?? null,
            };
            // A box of a group belongs to its group. A label of a bar belongs to no field.
            if (!$control instanceof \DOMElement || !in_array($control->tagName, ['input', 'select', 'textarea', 'fieldset'], true) || $this->nodes('ancestor::fieldset', $tag) !== [] && $tag->tagName === 'label') {
                continue;
            }

            $text = $this->text($tag);
            $labels[] = $text;
            if ($text === $label) {
                $found[] = $control;
            }
        }

        if ($found === []) {
            $found = array_values(array_filter(
                $this->nodes('//form[@id="sui-form"]//input[@aria-label] | //form[@id="sui-form"]//select[@aria-label] | //form[@id="sui-form"]//textarea[@aria-label]'),
                static fn (\DOMElement $control): bool => $control->getAttribute('aria-label') === $label,
            ));
        }
        if ($found === []) {
            $byKey = $this->xpath->document->getElementById('f-' . $label);
            if ($byKey instanceof \DOMElement && in_array($byKey->tagName, ['input', 'select', 'textarea', 'fieldset'], true)) {
                $found[] = $byKey;
            }
        }

        if ($found === []) {
            throw new \LogicException(sprintf('No field on the page is called "%s". The fields are: %s.', $label, self::listed(array_values(array_unique($labels)))));
        }
        if (count($found) > 1) {
            throw new \LogicException(sprintf('%d fields on the page are called "%s". Give each field a key: of its own, and name it by that key.', count($found), $label));
        }
        if ($found[0]->hasAttribute('disabled')) {
            throw new \LogicException(sprintf('"%s" cannot be changed now: the page shows it switched off.', $label));
        }

        return $found[0];
    }

    /** @return list<string> the text of each cell of a row, without its tick box */
    private function cells(\DOMElement $line): array
    {
        return array_map(fn (\DOMElement $cell): string => $this->text($cell), $this->nodes('./td[not(contains(concat(" ", @class, " "), " sui-pick "))]', $line));
    }

    /** @return list<\DOMElement> */
    private function nodes(string $query, ?\DOMNode $context = null): array
    {
        $found = $this->xpath->query($query, $context);

        return $found === false ? [] : array_values(array_filter(iterator_to_array($found), static fn (mixed $node): bool => $node instanceof \DOMElement));
    }

    /**
     * The text of a part of the page, as a user reads it. Spaces are folded
     * into one. With $lines a line break of the page stays a line break.
     */
    private function text(\DOMNode $node, bool $lines = false): string
    {
        if (!$lines) {
            return trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= match (true) {
                $child instanceof \DOMElement && $child->tagName === 'br' => "\n",
                $child instanceof \DOMElement => $this->text($child, true),
                default => (string) preg_replace('/[ \t\r\n]+/', ' ', $child->textContent),
            };
        }

        return trim((string) preg_replace('/ *\n */', "\n", $text));
    }

    // ---------------------------------------------------------------- values

    private static function option(string $label, mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException(sprintf('"%s" is chosen by the text of an option, not by %s.', $label, get_debug_type($value)));
        }

        return (string) $value;
    }

    private static function plain(string $label, mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value) && !$value instanceof \Stringable) {
            throw new \InvalidArgumentException(sprintf('"%s" takes a text or a number, not %s.', $label, get_debug_type($value)));
        }

        return (string) $value;
    }

    /** @param list<string> $offered */
    private static function assertOneOption(string $label, string $wanted, array $offered): void
    {
        $count = count(array_keys($offered, $wanted, true));
        if ($count === 0) {
            throw new \LogicException(sprintf('"%s" has no option "%s". It has: %s.', $label, $wanted, self::listed($offered)));
        }
        if ($count > 1) {
            throw new \LogicException(sprintf('%d options of "%s" are called "%s", so the test cannot tell them apart.', $count, $label, $wanted));
        }
    }

    private static function tickIf(\DOMElement $box, bool $ticked): void
    {
        $ticked ? $box->setAttribute('checked', 'checked') : $box->removeAttribute('checked');
    }

    /** Line breaks as PHP writes them, the way a test compares them. */
    private static function fromBrowser(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /** A text inside an XPath query, whatever quotes it holds. */
    private static function quote(string $text): string
    {
        if (!str_contains($text, '"')) {
            return '"' . $text . '"';
        }

        return 'concat("' . str_replace('"', '", \'"\', "', $text) . '")';
    }

    /** @param list<string> $texts */
    private static function listed(array $texts): string
    {
        return $texts === [] ? 'none' : '"' . implode('", "', $texts) . '"';
    }
}
