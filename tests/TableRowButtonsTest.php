<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use Runio\ScriptUi\Http\Response;
use Runio\ScriptUi\TableQuery;
use Runio\ScriptUi\Tests\Support\ToolTestCase;

use function Runio\ScriptUi\button;
use function Runio\ScriptUi\rerun;
use function Runio\ScriptUi\success;
use function Runio\ScriptUi\table;
use function Runio\ScriptUi\text;

/**
 * table(rowButtons: ['Refund' => fn ($row) => ...]) puts a button into every
 * row. A press calls the function once, with the row of that button.
 */
final class TableRowButtonsTest extends ToolTestCase
{
    private const ORDERS = [
        ['id' => 1001, 'customer' => 'Ava', 'total' => 40.5],
        ['id' => 1002, 'customer' => 'Ben', 'total' => 9],
        ['id' => 1003, 'customer' => 'Cy', 'total' => 120],
    ];

    /** @var list<mixed> the rows that a row button was pressed for, in order */
    private array $pressed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pressed = [];
    }

    /** What the button with this text sends in the row in which a cell holds exactly $cell. */
    private function rowButton(Response $response, string $cell, string $label, string $table = 'table'): string
    {
        $value = $this->attr(
            $response,
            '//div[@data-sui-scroll="' . $table . '"]//tbody/tr[td[normalize-space()="' . $cell . '"]]//button[normalize-space()="' . $label . '"]',
            'value',
        );
        self::assertNotNull($value, 'no button "' . $label . '" in the row that shows "' . $cell . '"');

        return $value;
    }

    /** A tool with one table of the orders and a "Refund" button in every row. */
    private function refunds(array $rows = self::ORDERS, bool $search = false, bool $selectable = false): \Closure
    {
        return function () use ($rows, $search, $selectable): void {
            table($rows, selectable: $selectable, search: $search, rowButtons: [
                'Refund' => function (array $order): void {
                    $this->pressed[] = $order;
                    success('Refunded ' . $order['id'] . '.');
                },
            ]);
        };
    }

    public function testEveryRowGetsItsButtons(): void
    {
        $response = $this->get(function (): void {
            table(self::ORDERS, rowButtons: ['Refund' => fn () => null, 'Ship' => fn () => null]);
        });

        self::assertSame(3, $this->hits($response, '//tbody/tr/td[last()]/button[normalize-space()="Refund"]'));
        self::assertSame(3, $this->hits($response, '//tbody/tr/td[last()]/button[normalize-space()="Ship"]'));
        // The cells of the data stay where they were. The buttons come after them.
        self::assertSame(['1001', 'Ava', '40.5', 'RefundShip'], $this->texts($response, '//tbody/tr[1]/td'));
        // The header of the column of buttons is there for screen readers.
        self::assertSame(1, $this->hits($response, '//thead/tr/th[last()][contains(@class,"sui-row-actions")]'));
        self::assertSame('Actions', trim((string) $this->texts($response, '//thead/tr/th[last()]')[0]));
    }

    public function testATableWithoutRowButtonsHasNoSuchColumn(): void
    {
        $response = $this->get(function (): void {
            table(self::ORDERS);
        });

        self::assertSame(0, $this->hits($response, '//*[contains(@class,"sui-row-actions")]'));
        self::assertSame(0, $this->hits($response, '//table//button[starts-with(@value,"table:row:")]'));
    }

    public function testAPressCallsTheFunctionOnceWithItsRow(): void
    {
        $tool = $this->refunds();
        $button = $this->rowButton($this->get($tool), '1002', 'Refund');
        self::assertSame([], $this->pressed, 'drawing the page presses nothing');

        $response = $this->post($tool, ['_click' => $button]);

        self::assertSame([self::ORDERS[1]], $this->pressed);
        self::assertSame(['Refunded 1002.'], $this->texts($response, '//div[contains(@class,"sui-success")]'));

        // The next run that no button started presses nothing.
        $this->post($tool);
        self::assertCount(1, $this->pressed);
    }

    public function testTheFunctionGetsTheRowExactlyAsItWasPassedIn(): void
    {
        $rows = [(object) ['id' => 5, 'name' => 'Ava'], (object) ['id' => 6, 'name' => 'Ben']];
        $got = null;
        $tool = function () use ($rows, &$got): void {
            table($rows, rowButtons: ['Open' => function (object $row) use (&$got): void {
                $got = $row;
            }]);
        };

        $this->post($tool, ['_click' => $this->rowButton($this->get($tool), '6', 'Open')]);

        self::assertSame($rows[1], $got);
    }

    public function testEachButtonOfARowCallsItsOwnFunction(): void
    {
        $calls = [];
        $tool = function () use (&$calls): void {
            table(self::ORDERS, rowButtons: [
                'Refund' => function (array $row) use (&$calls): void {
                    $calls[] = 'refund ' . $row['id'];
                },
                'Ship' => function (array $row) use (&$calls): void {
                    $calls[] = 'ship ' . $row['id'];
                },
            ]);
        };

        $this->post($tool, ['_click' => $this->rowButton($this->get($tool), '1003', 'Ship')]);

        self::assertSame(['ship 1003'], $calls);
    }

    public function testWhatAButtonSendsSaysNothingAboutItsRow(): void
    {
        $response = $this->get($this->refunds());

        $values = $this->texts($response, '//tbody//button/@value');
        self::assertCount(count(self::ORDERS), $values);
        foreach ($values as $value) {
            // Twenty hex digits and nothing else: no id, no name, no total. Looking for "100" in them was
            // chance: a hex token holds those digits in about one run in a hundred.
            self::assertMatchesRegularExpression('/^table:row:refund:[0-9a-f]{20}$/D', $value);
        }
        self::assertSame($values, array_unique($values), 'each row has its own token');
    }

    public function testAForgedPressActsOnNoRow(): void
    {
        $tool = $this->refunds();
        $real = $this->rowButton($this->get($tool), '1001', 'Refund');
        $wire = substr($real, strlen('table:row:refund:'));

        foreach ([
            'table:row:refund:' . str_repeat('0', 20),
            'table:row:refund:1001',
            'table:row:refund:' . strtoupper($wire),
            'table:row:delete:' . $wire,
            'table:row:refund:' . $wire . ':x',
            'table:row:refund',
            'other:row:refund:' . $wire,
        ] as $forged) {
            $this->post($tool, ['_click' => $forged]);
        }

        self::assertSame([], $this->pressed);
        self::assertSame([], $this->logged);
    }

    public function testARowThatIsGoneIsNotActedOnAndThePageSaysSo(): void
    {
        $rows = self::ORDERS;
        $tool = function () use (&$rows): void {
            table($rows, rowButtons: ['Refund' => function (array $order): void {
                $this->pressed[] = $order;
            }]);
        };
        $button = $this->rowButton($this->get($tool), '1002', 'Refund');

        // Somebody else refunded it in the meantime: the row is not in the list any more.
        unset($rows[1]);
        $rows = array_values($rows);
        $response = $this->post($tool, ['_click' => $button]);

        self::assertSame([], $this->pressed);
        self::assertSame([], $this->logged, 'nothing was done, so nothing is logged');
        self::assertSame(
            ['The row of this button is not in the table any more. Nothing was done.'],
            $this->texts($response, '//div[@data-sui-scroll="table"]/following-sibling::*[contains(@class,"sui-table-bar")]//p[contains(@class,"sui-row-gone")]'),
        );
    }

    public function testASecondPressOfTheSameButtonFindsTheRowGoneWhenTheFunctionTookItOut(): void
    {
        // A double click sends the same press twice. The session lets one run at a time.
        $rows = self::ORDERS;
        $tool = function () use (&$rows): void {
            table($rows, rowButtons: ['Ship' => function (array $order) use (&$rows): void {
                $this->pressed[] = $order;
                $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] !== $order['id']));
            }]);
        };
        $button = $this->rowButton($this->get($tool), '1002', 'Ship');

        $this->post($tool, ['_click' => $button]);
        $second = $this->post($tool, ['_click' => $button]);

        self::assertSame([self::ORDERS[1]], $this->pressed);
        self::assertCount(1, $this->logged);
        self::assertSame(1, $this->hits($second, '//p[contains(@class,"sui-row-gone")]'));
    }

    public function testARowThatTheSearchHidesIsNotActedOn(): void
    {
        $tool = $this->refunds(search: true);
        $response = $this->get($tool);
        $button = $this->rowButton($response, '1003', 'Refund');

        $this->post($tool, ['_click' => $button, '_find' => ['table' => 'Ava']] + $this->form($response));

        self::assertSame([], $this->pressed);
    }

    public function testInATableOfAllRowsARowThatMovedToAnotherPageCanStillBePressed(): void
    {
        // The button was on the page when the user pressed it. A row that arrived
        // since may have pushed it to the next page: it is still the same row.
        $rows = self::ORDERS;
        $tool = function () use (&$rows): void {
            table($rows, pageSize: 3, rowButtons: ['Refund' => function (array $order): void {
                $this->pressed[] = $order;
            }]);
        };
        $response = $this->get($tool);
        $button = $this->rowButton($response, '1003', 'Refund');

        array_unshift($rows, ['id' => 1000, 'customer' => 'New', 'total' => 1]);
        $this->post($tool, ['_click' => $button] + $this->form($response));

        self::assertSame([self::ORDERS[2]], $this->pressed);
    }

    public function testRowsWithoutAnIdAndTwinRowsAreToldApart(): void
    {
        $rows = [['name' => 'Ava'], ['name' => 'Ava'], ['name' => 'Ben']];
        $got = [];
        $tool = function () use ($rows, &$got): void {
            table($rows, rowButtons: ['Pick' => function (array $row) use (&$got): void {
                $got[] = $row;
            }]);
        };

        $values = $this->texts($this->get($tool), '//tbody//button/@value');
        self::assertCount(3, array_unique($values));

        $this->post($tool, ['_click' => $values[1]]);
        $this->post($tool, ['_click' => $values[2]]);

        self::assertSame([['name' => 'Ava'], ['name' => 'Ben']], $got);
    }

    public function testThePressIsLoggedWithItsRow(): void
    {
        $tool = $this->refunds();
        $this->post($tool, ['_click' => $this->rowButton($this->get($tool), '1002', 'Refund')]);

        self::assertCount(1, $this->logged);
        self::assertSame('Refund', $this->logged[0]['action']);
        self::assertSame('table:refund', $this->logged[0]['key']);
        self::assertFalse($this->logged[0]['confirmed']);
        self::assertSame('1002', $this->logged[0]['row']);
    }

    public function testAnOrdinaryButtonIsLoggedWithoutARow(): void
    {
        $tool = function (): void {
            button('Save');
        };
        $this->post($tool, ['_click' => 'save']);

        self::assertArrayHasKey('row', $this->logged[0]);
        self::assertNull($this->logged[0]['row']);
    }

    public function testAFunctionThatFailsIsStillLoggedWithItsError(): void
    {
        $tool = function (): void {
            table(self::ORDERS, rowButtons: ['Refund' => function (): void {
                throw new \RuntimeException('The payment service is down.');
            }]);
        };
        $this->post($tool, ['_click' => $this->rowButton($this->get($tool), '1001', 'Refund')]);

        self::assertSame('Refund', $this->logged[0]['action']);
        self::assertSame('1001', $this->logged[0]['row']);
        self::assertSame('The payment service is down.', $this->logged[0]['error']);
    }

    public function testTicksStayWhenARowButtonIsPressed(): void
    {
        $picked = [];
        $tool = function () use (&$picked): void {
            $picked = table(self::ORDERS, selectable: true, rowButtons: ['Refund' => fn () => null]);
        };
        $response = $this->get($tool);
        $form = $this->form($response);
        $form['_sel']['table'] = [$this->tickBox($response, 1001)];

        $this->post($tool, ['_click' => $this->rowButton($response, '1003', 'Refund')] + $form);

        self::assertSame([self::ORDERS[0]], $picked);
    }

    public function testAMessageSurvivesARerunAfterThePress(): void
    {
        $rows = self::ORDERS;
        $tool = function () use (&$rows): void {
            table($rows, rowButtons: ['Refund' => function (array $order) use (&$rows): void {
                $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] !== $order['id']));
                success('Refunded ' . $order['id'] . '.');
                rerun();
            }]);
        };

        $response = $this->post($tool, ['_click' => $this->rowButton($this->get($tool), '1001', 'Refund')]);
        self::assertSame(303, $response->status);
        self::assertCount(1, $this->logged, 'the press is logged although the run ended in rerun()');

        $response = $this->get($tool);
        self::assertSame(['Refunded 1001.'], $this->texts($response, '//div[contains(@class,"sui-success")]'));
        self::assertSame(2, $this->hits($response, '//tbody/tr'));
    }

    public function testATableWhoseRowsComeFromAFunctionPressesARowOfThePage(): void
    {
        $people = [];
        for ($id = 1; $id <= 30; $id++) {
            $people[] = ['id' => $id, 'name' => 'Customer ' . $id];
        }
        $tool = function () use ($people): void {
            table(
                fn (TableQuery $query): array => array_slice($people, $query->offset, $query->limit),
                pageSize: 10,
                rowButtons: ['Open' => function (array $row): void {
                    $this->pressed[] = $row;
                }],
            );
        };

        $first = $this->get($tool);
        $response = $this->post($tool, ['_click' => (string) $this->attr($first, '//button[@id="p-table:next"]', 'value')] + $this->form($first));
        $this->post($tool, ['_click' => $this->rowButton($response, '14', 'Open')] + $this->form($response));

        self::assertSame([$people[13]], $this->pressed);
    }

    public function testARowIsStillKnownWhenTheColumnsOfThePageChange(): void
    {
        // Without columns: a table shows the columns of its rows. A row that
        // brings one more column must not make the row of the button "gone".
        $rows = [['id' => 1, 'name' => 'Ava'], ['id' => 2, 'name' => 'Ben']];
        $tool = function () use (&$rows): void {
            table(fn (TableQuery $query): array => $rows, rowButtons: ['Open' => function (array $row): void {
                $this->pressed[] = $row;
            }]);
        };
        $response = $this->get($tool);
        $button = $this->rowButton($response, '2', 'Open');

        $rows[0]['note'] = 'new';
        $this->post($tool, ['_click' => $button] + $this->form($response));

        self::assertSame([['id' => 2, 'name' => 'Ben']], $this->pressed);
    }

    public function testAButtonIsNamedAfterItsRowForScreenReaders(): void
    {
        $response = $this->get($this->refunds());
        self::assertSame('Refund, row 1002', $this->attr($response, '//tbody/tr[2]//button', 'aria-label'));

        // Without the id on the screen the row is called by its number in the list.
        $response = $this->get(function (): void {
            table(self::ORDERS, columns: ['customer'], rowButtons: ['Refund' => fn () => null]);
        });
        self::assertSame('Refund, row 2', $this->attr($response, '//tbody/tr[2]//button', 'aria-label'));
    }

    public function testTheFocusHasSomewhereToGoWhenTheRowIsGone(): void
    {
        $response = $this->get($this->refunds());

        self::assertSame('w-table', $this->attr($response, '//tbody/tr[1]//button', 'data-sui-return'));
        self::assertSame('-1', $this->attr($response, '//div[@id="w-table"]', 'tabindex'));
    }

    public function testTheLabelsAreEscaped(): void
    {
        $response = $this->get(function (): void {
            table(self::ORDERS, rowButtons: ['<b>Go</b>' => fn () => null]);
        });

        self::assertSame(3, $this->hits($response, '//tbody//button[normalize-space()="<b>Go</b>"]'));
        self::assertSame(0, $this->hits($response, '//tbody//button/b'));
    }

    public function testTwoTablesKeepTheirButtonsApart(): void
    {
        $calls = [];
        $tool = function () use (&$calls): void {
            table(self::ORDERS, key: 'open', rowButtons: ['Refund' => function (array $row) use (&$calls): void {
                $calls[] = 'open ' . $row['id'];
            }]);
            table(self::ORDERS, key: 'done', rowButtons: ['Refund' => function (array $row) use (&$calls): void {
                $calls[] = 'done ' . $row['id'];
            }]);
        };

        $this->post($tool, ['_click' => $this->rowButton($this->get($tool), '1001', 'Refund', 'done')]);

        self::assertSame(['done 1001'], $calls);
    }

    public function testThePressOfAnotherButtonCallsNoFunctionOfARow(): void
    {
        // Every run of a page with a table and another input or button runs table().
        // Only a click on a button in a row calls the function of that button.
        $tool = function (): void {
            text('Note');
            button('Save');
            table(self::ORDERS, rowButtons: ['Refund' => function (array $row): void {
                $this->pressed[] = $row;
            }]);
        };
        $this->post($tool, ['_click' => 'note']);
        $this->post($tool, ['_click' => 'save']);

        self::assertSame([], $this->pressed);
    }

    /** @return iterable<string,array{mixed,string}> */
    public static function wrongButtons(): iterable
    {
        yield 'a list without labels' => [[fn () => null], "rowButtons: takes a label and a function for every button: ['Refund' => fn (\$row) => ...]. These buttons have no labels."];
        yield 'a label without a function' => [['Refund' => 'yes'], 'The button "Refund" has no function.'];
        yield 'the name of a function' => [['Refund' => 'strtoupper'], 'A name in quotes is not run.'];
        yield 'an empty label' => [['' => fn () => null], 'A button needs a label.'];
        yield 'two labels with the same key' => [['Refund' => fn () => null, 'refund!' => fn () => null], 'the buttons "Refund" and "refund!" would get the same key "refund".'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wrongButtons')]
    public function testWrongButtonsAreRefusedWithAMessage(mixed $buttons, string $message): void
    {
        $response = $this->get(function () use ($buttons): void {
            table(self::ORDERS, rowButtons: $buttons);
        });

        self::assertStringContainsString($message, html_entity_decode($response->body, ENT_QUOTES | ENT_HTML5));
    }
}
