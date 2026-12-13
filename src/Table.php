<?php

declare(strict_types=1);

namespace Runio\ScriptUi;

/**
 * One table of a page: which rows it shows, in which order, on which page,
 * which of them are ticked, and the HTML for all of it.
 *
 * The browser only says how the table is sorted and searched, which page it
 * shows and which rows are ticked. The rows themselves always come from the
 * script, so a forged form can never add one.
 *
 * What the form says about rows is made with a secret that stays in the
 * session. So the form holds nothing that a row, its id or a column that is
 * not shown could be read from.
 *
 * @internal Tools call table().
 */
final class Table
{
    /** A longer page is slow to draw, and every tick box on it is one field of the form. */
    public const MAX_PAGE_SIZE = 200;

    /** How many rows of one table can be ticked at the same time. */
    public const MAX_SELECTED = 1000;

    /** The ticks of the rows that are not on the page travel as one field. A longer one is not read. */
    public const MAX_KEPT_BYTES = 24000;

    /** The rows of the page travel as one field too, for the box in the header. */
    private const MAX_ROWS_BYTES = 5000;

    /** What a row is sorted by: numbers come first, then words, and rows without a value last. */
    private const SORT_NUMBER = 0;
    private const SORT_WORD = 1;
    private const SORT_EMPTY = 2;

    /** What the tick box of a row sends: a fingerprint of the row. See rowIds(). */
    private const WIRE = '/^[0-9a-f]{20}$/D';

    /** How many tables of one form are kept between page views. No page has more. */
    private const MAX_TABLES = 50;

    /** How many characters of a search are read. */
    private const MAX_QUERY_LENGTH = 200;

    /** How many words of a search are looked for. */
    private const MAX_WORDS = 8;

    /**
     * @param list<mixed>                       $picked the ticked rows, exactly as they were passed in
     * @param list<string>|null                 $named  what the ticked rows are called in the log; null when there is nothing to tick
     * @param array<string,string|list<string>> $keep   what the next page view starts from: the internal field => its value for this table
     * @param array{button: int, row: mixed, name: string}|null $pressed the row button that started this run: its place in
     *                                                                   the list of buttons, its row exactly as it was passed
     *                                                                   in, and what the row is called in the log
     */
    private function __construct(
        public readonly string $html,
        public readonly array $picked = [],
        public readonly ?array $named = null,
        public readonly array $keep = [],
        public readonly ?array $pressed = null,
    ) {
    }

    /**
     * @param iterable<mixed>|\Closure    $rows          all rows, or a function that hands over one page of them: see paged()
     * @param array<array-key,mixed>|null $columns
     * @param array<array-key,mixed>      $in            the bag of this run
     * @param string                      $click         the button the user pressed, or ''
     * @param bool                        $inputsChanged the user changed an input of the tool since the page was drawn
     * @param string                      $secret        a secret of the session that no page and no form ever holds
     * @param array<array-key,mixed>|null $sortable      with a function: the columns whose headers sort
     * @param \Closure|null               $count         with a function: says how many rows there are for a search
     * @param list<array{label: string, slug: string}> $buttons the buttons in every row, in their order
     */
    public static function draw(
        string $key,
        iterable|\Closure $rows,
        bool $selectable,
        ?array $columns,
        string $rowKey,
        int $pageSize,
        bool $search,
        ?string $empty,
        array $in,
        string $click,
        bool $inputsChanged,
        string $secret,
        Texts $texts,
        ?array $sortable = null,
        ?\Closure $count = null,
        array $buttons = [],
    ): self {
        if ($pageSize < 1 || $pageSize > self::MAX_PAGE_SIZE) {
            throw new \InvalidArgumentException(sprintf('table(): pageSize has to be between 1 and %d.', self::MAX_PAGE_SIZE));
        }
        if ($secret === '') {
            // Without it, what the form carries could be made from the rows alone.
            throw new \LogicException('A table cannot be drawn without the secret of the session.');
        }

        if ($rows instanceof \Closure) {
            return self::paged($key, $rows, $count, self::sortable($sortable), $selectable, $columns, $rowKey, $pageSize, $search, $empty, $in, $click, $inputsChanged, $secret, $texts, $buttons);
        }
        if ($sortable !== null || $count !== null) {
            throw new \InvalidArgumentException('table(): sortable: and count: go with a function that returns one page of rows. A table that gets all its rows sorts every column and counts them itself.');
        }
        if (is_array($rows) && array_is_list($rows) && count($rows) === 2 && is_object($rows[0]) && is_string($rows[1]) && is_callable($rows)) {
            // The older way to name a method. PHP would call it. As rows it is an object and a word.
            throw new \InvalidArgumentException(sprintf(
                'table(): a method named as [$object, \'%1$s\'] is not run: the table would show it as two rows. Pass the method itself: $object->%1$s(...).',
                $rows[1],
            ));
        }

        $originals = [];
        $records = [];
        foreach ($rows as $row) {
            $originals[] = $row;
            $records[] = Rows::record($row);
        }

        $keep = [];
        $hidden = '';
        $query = $search ? self::query($key, $in) : '';
        if ($query !== '') {
            $keep['_find'] = $query;
        }

        if ($records === []) {
            // A filter of the tool may leave nothing for a moment. The table still
            // remembers how it was sorted and searched for when the rows are back.
            $sorted = self::savedSort($key, $in);
            if ($sorted !== null) {
                $keep['_sort'] = $sorted;
            }
            foreach ($keep as $name => $value) {
                $hidden .= self::hidden($name, $key, $value);
            }

            // The ticks wait as well. Without rows there is nothing to check them
            // against. That is done when the rows are back.
            $waiting = $selectable && $click !== $key . ':none' ? array_slice(self::wanted($key, $in), 0, self::MAX_SELECTED) : [];
            if ($waiting !== []) {
                $keep['_sel'] = $waiting;
                $hidden .= self::hidden('_kept', $key, Text::json($waiting, false));
            }

            // A row button of a row that is not there any more.
            $hidden .= self::goneNote(self::press($key, $click, $buttons, [], [])[1], $texts);

            return new self('<p class="sui-empty" dir="auto">' . Text::e($empty ?? $texts->get('table.empty')) . '</p>' . $hidden, keep: $keep);
        }

        $fields = Rows::columns($records, $columns, 'table()');
        $box = $search ? self::searchBox($key, $query, $texts) : '';

        $sort = self::sort($key, count($fields), $in, $click);
        if ($sort !== null) {
            $keep['_sort'] = $sort[0] . ':' . $sort[1];
            $hidden .= self::hidden('_sort', $key, $keep['_sort']);
        }

        // The list: the rows that the search leaves, in the order the table shows them.
        $words = self::words($query);
        $order = self::order(self::matching($records, $fields, $words, $texts), $records, $fields, $sort);
        $given = count($records);
        $total = count($order);

        $ids = [];
        $positions = [];
        $listed = [];
        $chosen = [];
        $parked = [];
        $tooMany = false;
        if ($selectable) {
            $ids = self::rowIds($records, $rowKey, $fields, $secret);
            foreach ($ids as $index => $id) {
                $positions[$id['wire']] = $index;
            }
            $listed = array_fill_keys($order, true);
            [$chosen, $parked, $tooMany] = $click === $key . ':none'
                // "Clear selection": every tick goes, also the ones the search hides.
                ? [[], [], false]
                : self::ticked(self::wanted($key, $in), $ids, $positions, $listed);
        }

        // A press of a row button counts for a row of the list: one that the search leaves.
        $wires = $buttons === [] ? [] : self::buttonWires($key, $records, $rowKey, $secret, 0);
        [$press, $gone] = self::press($key, $click, $buttons, $wires, array_fill_keys($order, true));

        if ($total === 0) {
            $hidden .= self::goneNote($gone, $texts);
            if ($parked !== []) {
                $keep['_sel'] = $parked;
                $hidden .= self::hidden('_kept', $key, Text::json($parked, false));
            }

            return new self(
                '<div class="sui-table-block">' . $box
                    . '<p class="sui-empty" data-sui-status dir="auto">' . Text::e($texts->get('table.no_match')) . '</p>'
                    . $hidden . '</div>',
                named: $selectable ? [] : null,
                keep: $keep,
            );
        }

        // A page number belongs to one list: these rows, searched and sorted like this, cut into pages of this size.
        $pages = (int) ceil($total / $pageSize);
        $view = self::fingerprint('view', ($keep['_sort'] ?? '') . "\0" . $pageSize . "\0" . implode(' ', $words), $secret);
        $list = self::fingerprint('list', $given . "\0" . Text::json($records[0], false) . "\0" . Text::json($records[$given - 1], false), $secret);
        $seen = self::seenPage($key, $in, $view, $list, $inputsChanged);
        $page = 1;
        if ($seen !== null) {
            // A click on "Next" is a click on a page of the list the user saw.
            $asked = preg_match('/^' . preg_quote($key, '/') . ':page:([1-9]\d{0,6})$/D', $click, $match) === 1 ? (int) $match[1] : $seen;
            // Rows were deleted and the page is gone: show the last one that is left.
            $page = min($asked, $pages);
        }
        $keep['_page'] = $page . '.' . $view . '.' . $list;
        $hidden .= self::hidden('_page', $key, $keep['_page']);
        $first = ($page - 1) * $pageSize;
        $visible = array_slice($order, $first, $pageSize);

        if ($selectable) {
            if ($seen !== null && $click === $key . ':all') {
                [$chosen, $stopped] = self::tickPage($chosen, self::shownRows($key, $in, $positions, $listed), count($parked));
                $tooMany = $tooMany || $stopped;
            }
            // The page says which rows it shows. The next click on the box in the header is about these.
            $hidden .= self::hidden('_rows', $key, Text::json(array_map(static fn (int $index): string => $ids[$index]['wire'], $visible), false));
        }

        $named = null;
        $elsewhere = 0;
        if ($selectable) {
            // The page draws a box for each of its rows. The ticks of all other rows
            // travel in one field, so they come back with whatever the user does next.
            $onPage = array_fill_keys($visible, true);
            $all = [];
            $kept = [];
            $named = [];
            foreach (array_keys($chosen) as $index) {
                $all[] = $ids[$index]['wire'];
                $named[] = $ids[$index]['name'];
                if (!isset($onPage[$index])) {
                    $kept[] = $ids[$index]['wire'];
                }
            }
            $elsewhere = count($kept);
            if ($all !== [] || $parked !== []) {
                $keep['_sel'] = [...$all, ...$parked];
            }
            if ($kept !== [] || $parked !== []) {
                $hidden .= self::hidden('_kept', $key, Text::json([...$kept, ...$parked], false));
            }
        }

        $picked = [];
        foreach (array_keys($chosen) as $index) {
            $picked[] = $originals[$index];
        }
        $pressed = $press === null ? null : ['button' => $press['button'], 'row' => $originals[$press['index']], 'name' => $wires[$press['index']]['name']];

        $status = $pages > 1
            ? $texts->get('table.range', [
                'from' => $texts->number($first + 1),
                'to' => $texts->number($first + count($visible)),
                'count' => $texts->number($total),
            ])
            : ($total === 1 ? $texts->get('table.rows_one') : $texts->get('table.rows', ['count' => $texts->number($total)]));
        if ($total < $given) {
            $status = $texts->get('table.filtered', ['rows' => $status, 'count' => $texts->number($given)]);
        }
        if ($selectable) {
            $status .= ' · ' . ($elsewhere === 0
                ? $texts->get('table.selected', ['count' => $texts->number(count($chosen))])
                : $texts->get('table.selected_elsewhere', ['count' => $texts->number(count($chosen)), 'hidden' => $texts->number($elsewhere)]));
            if ($parked !== []) {
                $status .= ' · ' . $texts->get('table.selected_hidden', ['count' => $texts->number(count($parked))]);
            }
        }

        $html = '<div class="sui-table-block">'
            . $box
            // Every column sorts, and its header says so with its own number.
            . self::grid($key, $fields, $records, $visible, $first, $ids, $chosen, array_keys($fields), $sort, $selectable, $rowKey, $texts, $buttons, $wires)
            . '<div class="sui-table-bar">'
            // The page script reads this line to people who use a screen reader.
            . '<p class="sui-table-foot" data-sui-status>' . Text::e($status) . '</p>'
            . self::goneNote($gone, $texts)
            // Ticks on other pages and behind the search cannot be unticked one by one.
            . ($chosen === [] && $parked === [] ? '' : self::clearButton($key, $texts))
            . ($tooMany ? '<p class="sui-table-limit" data-sui-status>' . Text::e($texts->get('table.selected_max', ['count' => $texts->number(self::MAX_SELECTED)])) . '</p>' : '')
            . ($pages > 1 ? self::pager($key, $page, $pages, $page < $pages, $texts) : '')
            . '</div>'
            . $hidden
            . '</div>';

        return new self($html, $picked, $named, $keep, $pressed);
    }

    /**
     * A table whose rows stay where they are. A function hands over one page of
     * them at a time, searched and sorted by whoever keeps them: a database, as
     * a rule. The table works out its question from the same fields of the form
     * as a table that holds all its rows.
     *
     * The ticks count for the page on the screen. The table never holds a row
     * of another page, so it could not hand one to the script. What it returns
     * is always a row that the function gave in this run. A tick of a row that
     * is not on the page is dropped. When the user turned the page, searched or
     * sorted, the page says how many were.
     *
     * @param \Closure                               $rows     gets a TableQuery, returns the rows of one page
     * @param \Closure|null                          $count    gets the search, returns how many rows there are
     * @param list<array{field: string, by: string}> $sortable see sortable()
     * @param array<array-key,mixed>|null            $columns
     * @param array<array-key,mixed>                 $in
     * @param list<array{label: string, slug: string}> $buttons
     */
    private static function paged(
        string $key,
        \Closure $rows,
        ?\Closure $count,
        array $sortable,
        bool $selectable,
        ?array $columns,
        string $rowKey,
        int $pageSize,
        bool $search,
        ?string $empty,
        array $in,
        string $click,
        bool $inputsChanged,
        string $secret,
        Texts $texts,
        array $buttons = [],
    ): self {
        $keep = [];
        $hidden = '';
        $query = $search ? self::query($key, $in) : '';
        if ($query !== '') {
            $keep['_find'] = $query;
        }

        // The form names the sorted column by its place in sortable:. A column
        // that is not in that list cannot be asked for.
        $sort = self::sort($key, count($sortable), $in, $click);
        if ($sort !== null) {
            $keep['_sort'] = $sort[0] . ':' . $sort[1];
            $hidden .= self::hidden('_sort', $key, $keep['_sort']);
        }

        $counted = $count === null ? null : self::counted($count, $query);
        $pages = $counted === null ? null : max(1, (int) ceil($counted / $pageSize));

        // A page number belongs to one list: searched and sorted like this, cut
        // into pages of this size. Of the rows the table knows only how many
        // there are. When an input of the tool changed and that number with it,
        // the list is another one. Without a count nothing says whether it is.
        $view = self::fingerprint('view', ($keep['_sort'] ?? '') . "\0" . $pageSize . "\0" . $query, $secret);
        $list = self::fingerprint('list', "function\0" . $counted, $secret);
        $seen = $counted === null && $inputsChanged ? null : self::seenPage($key, $in, $view, $list, $inputsChanged);
        $page = 1;
        // Whether the user went somewhere else in this run: to another list, or
        // to another page of this one. A page that the table itself moves to,
        // because rows are gone, is not their doing.
        $turned = $seen === null;
        if ($seen !== null) {
            // A click on "Next" is a click on a page of the list the user saw.
            $page = preg_match('/^' . preg_quote($key, '/') . ':page:([1-9]\d{0,6})$/D', $click, $match) === 1 ? (int) $match[1] : $seen;
            $turned = $page !== $seen;
        }
        if ($pages !== null) {
            // Rows were deleted and the page is gone: show the last one that is left.
            $page = min($page, $pages);
        }

        $ask = static fn (int $page): array => self::asked($rows, new TableQuery(
            $query,
            $sort === null ? null : $sortable[$sort[0]]['by'],
            $sort !== null && $sort[1] === 'desc',
            // Nobody counted the rows: one row more than a page holds says whether another page follows.
            $pageSize + ($counted === null ? 1 : 0),
            ($page - 1) * $pageSize,
        ));

        $originals = $counted === 0 ? [] : $ask($page);
        if ($originals === [] && $page > 1) {
            // Nothing is there any more, or the form named a page that never was. The list starts again.
            $page = 1;
            $originals = $ask(1);
        }
        $more = $pages === null ? count($originals) > $pageSize : $page < $pages;
        $originals = array_slice($originals, 0, $pageSize);
        $records = array_map(Rows::record(...), $originals);
        $box = $search ? self::searchBox($key, $query, $texts) : '';

        // The rows the form says are ticked. "Clear selection" unticks them all.
        $wanted = $selectable && $click !== $key . ':none' ? self::wanted($key, $in) : [];

        if ($records === []) {
            // No row is left to be ticked: see $left further down.
            $note = self::unselected($turned ? count($wanted) : 0, $texts) . self::goneNote(self::press($key, $click, $buttons, [], [])[1], $texts);
            if ($query === '') {
                $none = '<p class="sui-empty" dir="auto">' . Text::e($empty ?? $texts->get('table.empty')) . '</p>';

                return new self(($note === '' ? $none : '<div class="sui-table-block">' . $none . $note . '</div>') . $hidden, keep: $keep);
            }

            return new self(
                '<div class="sui-table-block">' . $box
                    . '<p class="sui-empty" data-sui-status dir="auto">' . Text::e($texts->get('table.no_match')) . '</p>'
                    . $note . $hidden . '</div>',
                named: $selectable ? [] : null,
                keep: $keep,
            );
        }

        $fields = Rows::columns($records, $columns, 'table()');

        // Which headers sort: the column => the place of its entry in sortable:.
        $sends = [];
        foreach ($sortable as $number => $entry) {
            foreach ($fields as $column => $field) {
                if ((string) $field['field'] === $entry['field']) {
                    $sends[$column] ??= $number;
                    continue 2;
                }
            }

            // Without columns: the table shows the columns that the rows of the page have.
            throw new \InvalidArgumentException(sprintf(
                'table(): sortable: names "%s", and the table shows no such column. Where not every row has every column, say with columns: which ones the table shows.',
                $entry['field'],
            ));
        }

        $keep['_page'] = $page . '.' . $view . '.' . $list;
        $hidden .= self::hidden('_page', $key, $keep['_page']);
        $first = ($page - 1) * $pageSize;
        $visible = array_keys($records);

        $ids = [];
        $chosen = [];
        $named = null;
        $left = 0;
        if ($selectable) {
            $ids = self::rowIds($records, $rowKey, $fields, $secret);
            $positions = [];
            foreach ($ids as $index => $id) {
                $positions[$id['wire']] = $index;
            }
            // Every row of the page can be ticked, and the table knows no other row.
            $listed = array_fill_keys($visible, true);
            [$chosen] = self::ticked($wanted, $ids, $positions, $listed);
            if ($seen !== null && $click === $key . ':all') {
                [$chosen] = self::tickPage($chosen, self::shownRows($key, $in, $positions, $listed), 0);
            }
            // A tick of a row that is not on this page cannot be kept. Where the
            // user went somewhere else, the page says how many were left behind:
            // they may believe these rows are still ticked. Where they stayed, the
            // row is gone. The tool deleted it, as a rule, on their own request.
            $left = $turned ? count(array_diff_key(array_flip($wanted), $positions)) : 0;
            // The page says which rows it shows. The next click on the box in the header is about these.
            $hidden .= self::hidden('_rows', $key, Text::json(array_column($ids, 'wire'), false));

            $named = [];
            foreach (array_keys($chosen) as $index) {
                $keep['_sel'][] = $ids[$index]['wire'];
                $named[] = $ids[$index]['name'];
            }
        }

        $picked = [];
        foreach (array_keys($chosen) as $index) {
            $picked[] = $originals[$index];
        }

        // The table knows the rows of this page and no other. A row button counts for one of them.
        $wires = $buttons === [] ? [] : self::buttonWires($key, $records, $rowKey, $secret, $first);
        [$press, $gone] = self::press($key, $click, $buttons, $wires, array_fill_keys($visible, true));
        $pressed = $press === null ? null : ['button' => $press['button'], 'row' => $originals[$press['index']], 'name' => $wires[$press['index']]['name']];

        $range = ['from' => $texts->number($first + 1), 'to' => $texts->number($first + count($records))];
        $status = match (true) {
            $pages !== null && $pages > 1 => $texts->get('table.range', $range + ['count' => $texts->number((int) $counted)]),
            $pages === null && ($page > 1 || $more) => $texts->get('table.range_open', $range),
            // One page holds them all, so the table has counted them itself.
            ($counted ?? count($records)) === 1 => $texts->get('table.rows_one'),
            default => $texts->get('table.rows', ['count' => $texts->number($counted ?? count($records))]),
        };
        if ($selectable) {
            // Where the list has more pages than this one, the line says whose ticks it counts.
            $status .= ' · ' . $texts->get($page > 1 || $more ? 'table.selected_page' : 'table.selected', ['count' => $texts->number(count($chosen))]);
        }

        return new self(
            '<div class="sui-table-block">'
                . $box
                . self::grid($key, $fields, $records, $visible, $first, $ids, $chosen, $sends, $sort, $selectable, $rowKey, $texts, $buttons, $wires)
                . '<div class="sui-table-bar">'
                . '<p class="sui-table-foot" data-sui-status>' . Text::e($status) . '</p>'
                . self::goneNote($gone, $texts)
                . ($chosen === [] ? '' : self::clearButton($key, $texts))
                . self::unselected($left, $texts)
                . ($page > 1 || $more ? self::pager($key, $page, $pages, $more, $texts) : '')
                . '</div>'
                . $hidden
                . '</div>',
            $picked,
            $named,
            $keep,
            $pressed,
        );
    }

    /**
     * The columns that a table with a function may be sorted by. ['id', 'total']
     * names them. ['customer' => 'c.name'] also says what the function gets
     * for a column, in place of its name.
     *
     * The function only ever gets a value of this list. So it may put that
     * value into a query as it is.
     *
     * @param array<array-key,mixed>|null $sortable
     *
     * @return list<array{field: string, by: string}> "by" is what the function gets
     */
    private static function sortable(?array $sortable): array
    {
        $list = [];
        foreach ($sortable ?? [] as $key => $value) {
            if (!is_string($value) || $value === '') {
                throw new \InvalidArgumentException("table(): sortable: needs column names as text: ['id', 'total'], or ['customer' => 'c.name'] to say what the function gets for a column.");
            }
            $list[] = ['field' => is_string($key) ? $key : $value, 'by' => $value];
        }

        return $list;
    }

    /**
     * Asks the function for a page. It has to answer with rows, and with no
     * more of them than it was asked for. A function that leaves out the limit
     * hands over the whole table. The page would show its first rows then,
     * whichever page the user turns to, and that is told before it is believed.
     *
     * @return list<mixed>
     */
    private static function asked(\Closure $rows, TableQuery $query): array
    {
        $answer = $rows($query);
        if (!is_iterable($answer)) {
            throw new \LogicException(sprintf('table(): the function has to return the rows of one page, as an array or another list. It returned %s.', get_debug_type($answer)));
        }

        $page = [];
        foreach ($answer as $row) {
            if (count($page) === $query->limit) {
                throw new \LogicException(sprintf(
                    'table(): the function returned more rows than it was asked for, which were %d. It hands over one page: put $query->limit and $query->offset into what it reads.',
                    $query->limit,
                ));
            }
            $page[] = $row;
        }

        return $page;
    }

    /**
     * Says that ticks were dropped: the form named rows that a table with a
     * function does not hold in this run. It is said in the run that drops
     * them, and the page script reads it to people who use a screen reader.
     */
    private static function unselected(int $rows, Texts $texts): string
    {
        if ($rows === 0) {
            return '';
        }

        return '<p class="sui-table-unselected" data-sui-status>'
            . Text::e($rows === 1 ? $texts->get('table.unselected_one') : $texts->get('table.unselected', ['count' => $texts->number($rows)]))
            . '</p>';
    }

    /** How many rows there are for this search, as count: says. */
    private static function counted(\Closure $count, string $query): int
    {
        $counted = $count($query);
        if (!is_int($counted) || $counted < 0) {
            throw new \LogicException(sprintf(
                'table(): count: has to return how many rows there are, as a whole number from 0 up. It returned %s.',
                is_int($counted) ? (string) $counted : get_debug_type($counted),
            ));
        }

        return $counted;
    }

    /**
     * The part of a submitted form that belongs to tables and may be kept in the
     * session: how each is sorted and searched, its page, and its ticks. All of it
     * is checked again when the next run reads it.
     *
     * @param array<array-key,mixed> $in
     *
     * @return array<string,array<array-key,string|list<string>>>
     */
    public static function keepable(array $in): array
    {
        // A table is named by its key. What is filed under another name belongs to no table.
        $tables = static function (mixed $field): array {
            $tables = [];
            foreach (is_array($field) ? $field : [] as $table => $state) {
                if (Keys::isValid((string) $table) && count($tables) < self::MAX_TABLES) {
                    $tables[$table] = $state;
                }
            }

            return $tables;
        };

        $keep = [];

        foreach (['_sort' => 16, '_page' => 32, '_find' => 4 * self::MAX_QUERY_LENGTH, '_kept' => self::MAX_KEPT_BYTES] as $name => $longest) {
            foreach ($tables($in[$name] ?? null) as $table => $state) {
                if (is_string($state) && strlen($state) <= $longest) {
                    $keep[$name][$table] = $state;
                }
            }
        }

        foreach ($tables($in['_sel'] ?? null) as $table => $boxes) {
            $kept = [];
            foreach (is_array($boxes) ? $boxes : [] as $wire) {
                if (is_string($wire) && preg_match(self::WIRE, $wire) === 1 && count($kept) < self::MAX_SELECTED) {
                    $kept[] = $wire;
                }
            }
            $keep['_sel'][$table] = $kept;
        }

        return $keep;
    }

    /**
     * A short fingerprint that only this session can make. Whoever holds the form
     * cannot make it from the rows, so it cannot be used to try out guesses about
     * what a row holds.
     */
    private static function fingerprint(string $kind, string $of, string $secret): string
    {
        return substr(hash_hmac('sha256', $kind . "\0" . $of, $secret), 0, 8);
    }

    private static function hidden(string $name, string $key, string $value): string
    {
        return '<input type="hidden" name="' . Text::e($name . '[' . $key . ']') . '" value="' . Text::e($value) . '">';
    }

    /**
     * What the search box of the table holds: one line of text of a sensible length.
     *
     * @param array<array-key,mixed> $in
     */
    private static function query(string $key, array $in): string
    {
        $typed = is_array($in['_find'] ?? null) ? ($in['_find'][$key] ?? null) : null;
        if (!is_string($typed)) {
            return '';
        }

        $line = trim((string) preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', mb_scrub($typed, 'UTF-8')));

        return trim(mb_substr($line, 0, self::MAX_QUERY_LENGTH, 'UTF-8'));
    }

    /**
     * The words a search looks for, the way a search compares text.
     *
     * @return list<string>
     */
    private static function words(string $query): array
    {
        $words = preg_split('/\s+/u', Text::fold($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * The rows in which every word of the search occurs, as positions in the data.
     *
     * The search reads what the table shows: the columns that are drawn, with
     * yes and no in the language of the page. It never reads a column that was
     * left out, so nobody finds out by typing what such a column holds.
     *
     * @param list<array<array-key,mixed>>                 $records
     * @param list<array{field: array-key, label: string}> $fields
     * @param list<string>                                 $words
     *
     * @return list<int>
     */
    private static function matching(array $records, array $fields, array $words, Texts $texts): array
    {
        if ($words === []) {
            return array_keys($records);
        }

        $yes = $texts->get('cell.yes');
        $no = $texts->get('cell.no');
        $found = [];

        foreach ($records as $index => $record) {
            // One line per cell: a word never reaches from one cell into the next.
            $shown = '';
            foreach ($fields as $field) {
                $value = $record[$field['field']] ?? null;
                if ($value !== null) {
                    $shown .= (is_bool($value) ? ($value ? $yes : $no) : self::cell($value)) . "\n";
                }
            }
            $shown = Text::fold($shown);

            foreach ($words as $word) {
                if (!str_contains($shown, $word)) {
                    continue 2;
                }
            }
            $found[] = $index;
        }

        return $found;
    }

    private static function searchBox(string $key, string $query, Texts $texts): string
    {
        // "data-sui-live": the page script reruns the page while the user types
        // here. Other text fields wait until the user leaves them.
        return '<div class="sui-table-tools"><input class="sui-input sui-find" type="search" id="' . Text::e('f-' . $key . ':find') . '"'
            . ' name="' . Text::e('_find[' . $key . ']') . '" value="' . Text::e($query) . '"'
            . ' placeholder="' . Text::e($texts->get('table.search')) . '" aria-label="' . Text::e($texts->get('table.search_label')) . '"'
            . ' maxlength="' . self::MAX_QUERY_LENGTH . '" enterkeyhint="search" data-sui-live dir="auto"></div>';
    }

    /**
     * How the table was sorted, as the form holds it. Used while there are no rows
     * and therefore no columns to check it against.
     *
     * @param array<array-key,mixed> $in
     */
    private static function savedSort(string $key, array $in): ?string
    {
        $saved = is_array($in['_sort'] ?? null) ? ($in['_sort'][$key] ?? null) : null;

        return is_string($saved) && preg_match('/^\d{1,3}:(asc|desc)$/D', $saved) === 1 ? $saved : null;
    }

    /**
     * The sort order of a table: the saved one, changed by a click on a header.
     * A header cycles through ascending, descending and unsorted.
     *
     * @param array<array-key,mixed> $in
     *
     * @return array{int, string}|null column index and "asc" or "desc"
     */
    private static function sort(string $key, int $columnCount, array $in, string $click): ?array
    {
        $sort = null;
        $saved = self::savedSort($key, $in);

        if ($saved !== null && (int) $saved < $columnCount) {
            [$column, $direction] = explode(':', $saved);
            $sort = [(int) $column, $direction];
        }

        if ($click !== ''
            && preg_match('/^' . preg_quote($key, '/') . ':sort:(\d{1,3})$/D', $click, $match) === 1
            && (int) $match[1] < $columnCount) {
            $index = (int) $match[1];
            $sort = match (true) {
                $sort === null || $sort[0] !== $index => [$index, 'asc'],
                $sort[1] === 'asc' => [$index, 'desc'],
                default => null,
            };
        }

        return $sort;
    }

    /**
     * Puts rows into the order they are shown in. Rows are positions in the data.
     *
     * Numbers come before words. Comparing a number with a word by another rule
     * than two numbers or two words would leave a mixed column in no order at all.
     * Empty values go last, whichever way the column is sorted.
     *
     * @param list<int>                                    $order
     * @param list<array<array-key,mixed>>                 $records
     * @param list<array{field: array-key, label: string}> $fields
     * @param array{int, string}|null                      $sort
     *
     * @return list<int>
     */
    private static function order(array $order, array $records, array $fields, ?array $sort): array
    {
        if ($sort === null) {
            return $order;
        }

        // What a row is sorted by is worked out once for each row. Sorting compares
        // every row many times, and making the text of a cell is the slow part.
        $field = $fields[$sort[0]]['field'];
        $kinds = [];
        $numbers = [];
        $texts = [];
        foreach ($order as $index) {
            $value = $records[$index][$field] ?? null;
            if ($value === null) {
                $kinds[$index] = self::SORT_EMPTY;
                continue;
            }

            $isNumber = is_int($value) || is_float($value) || (is_string($value) && is_numeric($value));
            $kinds[$index] = $isNumber ? self::SORT_NUMBER : self::SORT_WORD;
            $numbers[$index] = $isNumber ? (float) $value : 0.0;
            $texts[$index] = self::cell($value);
        }

        $descending = $sort[1] === 'desc';
        usort($order, static function (int $a, int $b) use ($kinds, $numbers, $texts, $descending): int {
            $left = $kinds[$a];
            $right = $kinds[$b];
            if ($left === self::SORT_EMPTY || $right === self::SORT_EMPTY) {
                return ($left === self::SORT_EMPTY) <=> ($right === self::SORT_EMPTY);
            }

            $result = match (true) {
                $left !== $right => $left <=> $right,
                // Two long numbers can be the same float and still differ: compare their digits then.
                $left === self::SORT_NUMBER => ($numbers[$a] <=> $numbers[$b]) ?: strnatcmp($texts[$a], $texts[$b]),
                default => strnatcasecmp($texts[$a], $texts[$b]) ?: strcmp($texts[$a], $texts[$b]),
            };

            return $descending ? -$result : $result;
        });

        return $order;
    }

    /**
     * The page the user was looking at, or null when the table no longer shows
     * the list they saw.
     *
     * The form says which page that was and of which list ("3.5d0f1a2b.9c8e7f60"):
     * how it was searched, sorted and cut into pages, and which rows it held.
     * A page number means nothing in another list. So the table starts again at
     * its first page when it is searched, sorted or cut differently, and when the
     * user changed an input of the tool and the rows are different ones now: a
     * filter. Rows that change on their own (a new order arrives) leave the page alone.
     *
     * A click in the table is a click on the list the user saw: "Next", or the
     * box that ticks all rows of the page. It only counts while this says that
     * the table still shows that list.
     *
     * @param array<array-key,mixed> $in
     */
    private static function seenPage(string $key, array $in, string $view, string $list, bool $inputsChanged): ?int
    {
        $saved = is_array($in['_page'] ?? null) ? ($in['_page'][$key] ?? null) : null;

        if (!is_string($saved)
            || preg_match('/^([1-9]\d{0,6})\.([0-9a-f]{8})\.([0-9a-f]{8})$/D', $saved, $match) !== 1
            || $match[2] !== $view
            || ($inputsChanged && $match[3] !== $list)) {
            return null;
        }

        return (int) $match[1];
    }

    /**
     * A click on the box in the header. It is about the rows the user saw when
     * they clicked. When every one of them is ticked, it unticks them. Otherwise
     * it ticks the ones that are not, as far as the limit allows.
     *
     * A row that arrived after the page was drawn may be on the page now. Nobody
     * has seen it yet, so it is left as it is.
     *
     * @param array<int,true> $chosen the ticked rows of the list
     * @param list<int>       $rows   the rows the user saw
     * @param int             $parked how many more rows are ticked behind the search
     *
     * @return array{array<int,true>, bool} the ticked rows now, and whether the limit stopped it
     */
    private static function tickPage(array $chosen, array $rows, int $parked): array
    {
        $missing = array_values(array_filter($rows, static fn (int $index): bool => !isset($chosen[$index])));

        if ($missing === []) {
            foreach ($rows as $index) {
                unset($chosen[$index]);
            }

            return [$chosen, false];
        }

        $room = self::MAX_SELECTED - count($chosen) - $parked;
        foreach (array_slice($missing, 0, max(0, $room)) as $index) {
            $chosen[$index] = true;
        }
        ksort($chosen);

        return [$chosen, count($missing) > $room];
    }

    /**
     * The rows that were on the page when the user clicked, as far as they are
     * still in the list. The form names them.
     *
     * The user could tick each of these rows by hand. So naming other rows here
     * gives a forged form nothing that ticking them would not give it as well.
     *
     * @param array<array-key,mixed> $in
     * @param array<string,int>      $positions what a tick box sends => the position of its row in the data
     * @param array<int,true>        $listed    the rows of the list
     *
     * @return list<int> positions in the data
     */
    private static function shownRows(string $key, array $in, array $positions, array $listed): array
    {
        $rows = [];
        foreach (self::wires(is_array($in['_rows'] ?? null) ? ($in['_rows'][$key] ?? null) : null, self::MAX_ROWS_BYTES) as $wire) {
            $index = $positions[$wire] ?? null;
            if ($index !== null && isset($listed[$index])) {
                $rows[$index] = true;
            }
        }

        return array_keys($rows);
    }

    /**
     * A field that names rows: a list of what their tick boxes send.
     *
     * @return list<string>
     */
    private static function wires(mixed $field, int $longest): array
    {
        if (!is_string($field) || strlen($field) > $longest) {
            return [];
        }

        $wires = [];
        // A flat list and nothing deeper.
        $list = json_decode($field, true, 2);
        foreach (is_array($list) ? $list : [] as $wire) {
            if (is_string($wire) && preg_match(self::WIRE, $wire) === 1) {
                $wires[] = $wire;
            }
        }

        return $wires;
    }

    /**
     * The rows the form says are ticked. It names them twice: one field with the
     * ticks of the rows that are not on the page, and the boxes of the page.
     *
     * @param array<array-key,mixed> $in
     *
     * @return list<string> what the tick boxes of these rows send, each once
     */
    private static function wanted(string $key, array $in): array
    {
        // The ticks of the other pages come first. When there are too many, the
        // boxes that come back unticked are on the page the user is looking at.
        $wanted = self::wires(is_array($in['_kept'] ?? null) ? ($in['_kept'][$key] ?? null) : null, self::MAX_KEPT_BYTES);

        $boxes = is_array($in['_sel'] ?? null) ? ($in['_sel'][$key] ?? null) : null;
        foreach (is_array($boxes) ? $boxes : [] as $wire) {
            if (is_string($wire) && preg_match(self::WIRE, $wire) === 1) {
                $wanted[] = $wire;
            }
        }

        return array_values(array_unique($wanted));
    }

    /**
     * Which rows are ticked.
     *
     * Only a row of the data can be ticked, whatever the form says. And only a
     * row of the list counts: one that the search leaves. So every row the script
     * gets is on some page of what the table shows, and a button never acts on a
     * row the user cannot get to see.
     *
     * A ticked row that the search hides is set aside. Its tick travels on in the
     * form and is back when the row is. A typing mistake in the search box does
     * not throw away what the user ticked.
     *
     * @param list<string>                                 $wanted    the rows the form says are ticked
     * @param array<int,array{wire: string, name: string}> $ids
     * @param array<string,int>                            $positions what a tick box sends => the position of its row in the data
     * @param array<int,true>                              $listed    the rows of the list
     *
     * @return array{array<int,true>, list<string>, bool} the ticked rows of the list by their position in the data,
     *                                                    what the boxes of the ticked rows outside the list send,
     *                                                    and whether some ticks were dropped
     */
    private static function ticked(array $wanted, array $ids, array $positions, array $listed): array
    {
        $ticked = [];
        $tooMany = false;
        foreach ($wanted as $wire) {
            $index = $positions[$wire] ?? null;
            if ($index === null) {
                continue;
            }
            if (count($ticked) >= self::MAX_SELECTED) {
                $tooMany = true;
                break;
            }
            $ticked[$index] = true;
        }
        ksort($ticked);

        $chosen = [];
        $parked = [];
        foreach (array_keys($ticked) as $index) {
            if (isset($listed[$index])) {
                $chosen[$index] = true;
            } else {
                $parked[] = $ids[$index]['wire'];
            }
        }

        return [$chosen, $parked, $tooMany];
    }

    /**
     * @param int|null $pages how many pages there are, or null when nobody counted the rows
     * @param bool     $more  another page follows this one
     */
    private static function pager(string $key, int $page, ?int $pages, bool $more, Texts $texts): string
    {
        // A button that cannot be pressed cannot hold the keyboard focus either.
        // Each of the two names the other, and the page script moves the focus there.
        $button = static fn (string $side, string $other, string $label, ?int $target): string
            => '<button type="submit" class="sui-btn sui-page" id="' . Text::e('p-' . $key . ':' . $side) . '"'
            . ' data-sui-return="' . Text::e('p-' . $key . ':' . $other) . '"'
            . ($target === null ? ' disabled' : ' name="_click" value="' . Text::e($key . ':page:' . $target) . '"')
            . '>' . Text::e($label) . '</button>';

        return '<div class="sui-pager" role="group" aria-label="' . Text::e($texts->get('table.pages')) . '">'
            . $button('prev', 'next', $texts->get('table.previous'), $page > 1 ? $page - 1 : null)
            . '<span class="sui-page-now">' . Text::e($pages === null
                ? $texts->get('table.page_open', ['page' => $texts->number($page)])
                : $texts->get('table.page', ['page' => $texts->number($page), 'pages' => $texts->number($pages)])) . '</span>'
            . $button('next', 'prev', $texts->get('table.next'), $more ? $page + 1 : null)
            . '</div>';
    }

    /** The button that unticks every row. When it is pressed it goes away, and the focus moves to the box in the header. */
    private static function clearButton(string $key, Texts $texts): string
    {
        return '<button type="submit" class="sui-link-btn" id="' . Text::e('b-' . $key . ':none') . '"'
            . ' data-sui-return="' . Text::e('b-' . $key . ':all') . '" name="_click" value="' . Text::e($key . ':none') . '">'
            . Text::e($texts->get('table.clear')) . '</button>';
    }

    /**
     * The table itself: the headers, which sort it, and the rows of the page.
     *
     * @param list<array{field: array-key, label: string}> $fields
     * @param list<array<array-key,mixed>>                 $records
     * @param list<int>                                    $visible
     * @param int                                          $first   how many rows of the list come before the page
     * @param array<int,array{wire: string, name: string}> $ids
     * @param array<int,true>                              $chosen
     * @param array<int,int>                               $sends   the columns whose headers sort: the column => the number its header sends
     * @param array{int, string}|null                      $sort    the number that the header of the sorted column sends, and "asc" or "desc"
     * @param string                                       $rowKey  the id column
     * @param list<array{label: string, slug: string}>     $buttons the buttons in every row
     * @param array<int,array{wire: string, name: string}> $wires   what the buttons of each row send: see buttonWires()
     */
    private static function grid(string $key, array $fields, array $records, array $visible, int $first, array $ids, array $chosen, array $sends, ?array $sort, bool $selectable, string $rowKey, Texts $texts, array $buttons = [], array $wires = []): string
    {
        // A column of numbers is set to the right so the digits line up. All rows
        // decide, not only those of the page: a column must not jump between pages.
        $numeric = [];
        foreach ($fields as $column => $field) {
            $found = false;
            $numeric[$column] = true;
            foreach ($records as $record) {
                $value = $record[$field['field']] ?? null;
                if ($value === null) {
                    continue;
                }
                $found = true;
                if (!is_int($value) && !is_float($value)) {
                    $numeric[$column] = false;
                    break;
                }
            }
            $numeric[$column] = $numeric[$column] && $found;
        }

        // Does the table show the id column? Only then may the id be named elsewhere on the page.
        $idShown = false;
        foreach ($fields as $field) {
            $idShown = $idShown || (string) $field['field'] === $rowKey;
        }

        // The frame is named, so that the page script can put a wide table back where
        // the user moved it when the page is drawn again.
        // A row button may take its row away. The focus then comes back to the frame of the table.
        $html = '<div class="sui-table-wrap" data-sui-scroll="' . Text::e($key) . '"'
            . ($buttons === [] ? '' : ' id="' . Text::e('w-' . $key) . '" tabindex="-1"')
            . '><table class="sui-table"><thead><tr>';
        if ($selectable) {
            // A button that looks and reads like a tick box. A real tick box sends
            // nothing when it is unticked, so the server could not tell a click from none.
            $ticked = count(array_intersect_key($chosen, array_fill_keys($visible, true)));
            $label = Text::e($texts->get('table.select_page'));
            $html .= '<th scope="col" class="sui-pick"><button type="submit" class="sui-all" id="' . Text::e('b-' . $key . ':all') . '"'
                . ' name="_click" value="' . Text::e($key . ':all') . '" role="checkbox"'
                . ' aria-checked="' . ($ticked === 0 ? 'false' : ($ticked === count($visible) ? 'true' : 'mixed')) . '"'
                . ' aria-label="' . $label . '" title="' . $label . '"></button></th>';
        }
        foreach ($fields as $column => $field) {
            $send = $sends[$column] ?? null;
            $direction = $sort !== null && $sort[0] === $send ? $sort[1] : null;
            $html .= '<th scope="col"' . ($numeric[$column] ? ' class="sui-num"' : '')
                . ($direction === null ? '' : ' aria-sort="' . ($direction === 'asc' ? 'ascending' : 'descending') . '"')
                . ($send === null
                    // A column that cannot be sorted has its name there, and nothing to press.
                    ? ' dir="auto">' . Text::e($field['label'])
                    : '><button type="submit" class="sui-sort" id="' . Text::e('s-' . $key . ':' . $column) . '" name="_click" value="' . Text::e($key . ':sort:' . $send) . '" dir="auto">'
                        . Text::e($field['label']) . '</button>')
                . '</th>';
        }
        if ($buttons !== []) {
            $html .= '<th scope="col" class="sui-row-actions"><span class="sui-sr">' . Text::e($texts->get('table.actions')) . '</span></th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($visible as $position => $index) {
            $html .= '<tr' . (isset($chosen[$index]) ? ' class="sui-picked"' : '') . '>';
            // A screen reader calls the box and the buttons of a row by the id of the row
            // when the table shows the id, and else by the number of the row in the list.
            $id = $idShown ? ($records[$index][$rowKey] ?? null) : null;
            $called = !$selectable && $buttons === [] ? '' : (is_int($id) || is_float($id) || (is_string($id) && $id !== '')
                ? self::cell($id)
                : $texts->number($first + $position + 1));
            if ($selectable) {
                $html .= '<td class="sui-pick"><input type="checkbox" id="' . Text::e('f-' . $key . ':' . $position) . '" name="' . Text::e('_sel[' . $key . '][]') . '" value="' . Text::e($ids[$index]['wire']) . '"'
                    . ' aria-label="' . Text::e($texts->get('table.select_row', ['row' => $called])) . '"' . (isset($chosen[$index]) ? ' checked' : '') . '></td>';
            }
            foreach ($fields as $column => $field) {
                $value = $records[$index][$field['field']] ?? null;
                $text = is_bool($value) ? $texts->get($value ? 'cell.yes' : 'cell.no') : self::cell($value);
                $html .= '<td' . match (true) {
                    // A number reads left to right on every page, so "-5" never turns into "5-".
                    $numeric[$column] => ' class="sui-num" dir="ltr"',
                    // Short values stay on one line and the table scrolls sideways. Long text may wrap.
                    mb_strlen($text, 'UTF-8') > 40 => ' class="sui-long" dir="auto"',
                    default => ' dir="auto"',
                } . '>' . Text::e($text) . '</td>';
            }
            if ($buttons !== []) {
                $html .= '<td class="sui-row-actions">';
                foreach ($buttons as $button) {
                    $send = $key . ':row:' . $button['slug'] . ':' . $wires[$index]['wire'];
                    $html .= '<button type="submit" class="sui-btn sui-btn-default sui-btn-row" id="' . Text::e('b-' . $send) . '"'
                        . ' data-sui-return="' . Text::e('w-' . $key) . '" name="_click" value="' . Text::e($send) . '"'
                        . ' aria-label="' . Text::e($texts->get('table.row_button', ['button' => $button['label'], 'row' => $called])) . '" dir="auto">'
                        . Text::e($button['label']) . '</button>';
                }
                $html .= '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }

    /**
     * What the buttons of each row send, and what the row is called in the log.
     *
     * A row is known as for a tick (see rowIds()), but not by the columns that
     * are shown: a table whose function returns rows with other columns on
     * another page still knows the row. The fingerprint is made with the key
     * of the table. A button acts, so a press in one table never counts for the
     * same row in another table that is drawn in its place.
     *
     * @param list<array<array-key,mixed>> $records
     * @param int                          $first   how many rows of the list come before these: a row without an id is
     *                                              called by its place in the list
     *
     * @return array<int,array{wire: string, name: string}>
     */
    private static function buttonWires(string $key, array $records, string $rowKey, string $secret, int $first): array
    {
        $wires = [];
        foreach (self::rowIds($records, $rowKey, [], $secret) as $index => $id) {
            $value = $records[$index][$rowKey] ?? null;
            $wires[$index] = [
                'wire' => substr(hash_hmac('sha256', "button\0" . $key . "\0" . $id['wire'], $secret), 0, 20),
                'name' => (is_string($value) && $value !== '') || is_int($value) || is_float($value) ? $id['name'] : '#' . ($first + $index + 1),
            ];
        }

        return $wires;
    }

    /**
     * Which row button started this run, and for which row.
     *
     * Only a row of $listed can be pressed for, whatever the form says. A press
     * that names a button of this table and no such row is said on the page:
     * the row was taken away since the page was drawn, or the search hides it.
     *
     * @param list<array{label: string, slug: string}>     $buttons
     * @param array<int,array{wire: string, name: string}> $wires
     * @param array<int,true>                              $listed the rows a button may act on
     *
     * @return array{array{button: int, index: int}|null, bool} the press, and whether it named a row that is not there
     */
    private static function press(string $key, string $click, array $buttons, array $wires, array $listed): array
    {
        if ($buttons === [] || preg_match('/^' . preg_quote($key, '/') . ':row:([^:]+):([0-9a-f]{20})$/Du', $click, $match) !== 1) {
            return [null, false];
        }

        $button = null;
        foreach ($buttons as $number => $one) {
            if ($one['slug'] === $match[1]) {
                $button = $number;
            }
        }
        if ($button === null) {
            return [null, false];
        }

        foreach ($wires as $index => $wire) {
            if ($wire['wire'] === $match[2] && isset($listed[$index])) {
                return [['button' => $button, 'index' => $index], false];
            }
        }

        return [null, true];
    }

    private static function goneNote(bool $gone, Texts $texts): string
    {
        return $gone ? '<p class="sui-table-unselected sui-row-gone" data-sui-status dir="auto">' . Text::e($texts->get('table.row_gone')) . '</p>' : '';
    }

    /**
     * What the tick box of each row sends, and what the row is called.
     *
     * A row is known by the value in its id column. A row without one, and a row
     * whose id another row has too, is known by what is in it. Rows that are the
     * same in everything are numbered in the order they were passed in. So one
     * tick never selects two rows, and sorting the table or turning its page
     * changes nothing.
     *
     * A tick follows its row when the list is filtered or grows. A row that is
     * known by what is in it loses its tick when it changes. A tick never moves
     * to a row the user did not tick.
     *
     * The box does not send the id. It sends a fingerprint that is made with the
     * secret of the session and with the kind of table: its id column and the
     * columns it shows. The same row sends the same for as long as the session
     * lasts. In the browser it says nothing: not the id, and nothing about a
     * column that is not shown, because nobody can try out guesses against it.
     * And a tick made in a table of orders never counts in a table of customers
     * that is drawn in its place.
     *
     * In the log a row is called by its id, or by its place in the data ("#3")
     * when it has none.
     *
     * @param list<array<array-key,mixed>>                 $records
     * @param list<array{field: array-key, label: string}> $fields
     *
     * @return array<int,array{wire: string, name: string}>
     */
    private static function rowIds(array $records, string $rowKey, array $fields, string $secret): array
    {
        $shape = $rowKey;
        foreach ($fields as $field) {
            $shape .= "\0" . $field['field'];
        }
        $secretOfTable = hash_hmac('sha256', "rows\0" . $shape, $secret, true);

        $names = [];
        $times = [];
        foreach ($records as $index => $record) {
            $value = $record[$rowKey] ?? null;
            $name = match (true) {
                is_string($value) => $value,
                is_int($value) => (string) $value,
                is_float($value) => Text::exactNumber($value),
                default => '',
            };
            $names[$index] = $name;
            if ($name !== '') {
                $times[$name] = ($times[$name] ?? 0) + 1;
            }
        }

        $ids = [];
        $seen = [];
        foreach ($records as $index => $record) {
            $name = $names[$index];
            $wire = substr(hash_hmac(
                'sha256',
                $name !== '' && $times[$name] === 1 ? "id\0" . $name : "row\0" . Text::json($record, false),
                $secretOfTable,
            ), 0, 20);

            // The same in everything as a row before it: this one gets a number.
            $count = $seen[$wire] = ($seen[$wire] ?? 0) + 1;
            if ($count > 1) {
                $wire = substr(hash_hmac('sha256', "twin\0" . $count . "\0" . $wire, $secretOfTable), 0, 20);
            }

            $ids[$index] = [
                'wire' => $wire,
                'name' => match (true) {
                    $name === '' => '#' . ($index + 1),
                    // Bytes that are no text, a binary UUID for example.
                    !mb_check_encoding($name, 'UTF-8') => '0x' . bin2hex($name),
                    default => $name,
                },
            ];
        }

        return $ids;
    }

    /**
     * A value as text. Sorting compares these texts, so they are the same in
     * every language: the table writes yes and no in the language of the page itself.
     */
    private static function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'Yes' : 'No',
            is_string($value) => mb_scrub($value, 'UTF-8'),
            is_float($value) && !is_finite($value) => Text::exactNumber($value),
            is_int($value), is_float($value) => (string) $value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i'),
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \Stringable => mb_scrub((string) $value, 'UTF-8'),
            default => Text::json($value, false),
        };
    }
}
