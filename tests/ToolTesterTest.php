<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use PHPUnit\Framework\TestCase;
use Runio\ScriptUi\Testing\ToolTester;

final class ToolTesterTest extends TestCase
{
    private const TOOLS = __DIR__ . '/Fixtures/tester';

    public function testOpensATool(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        self::assertStringContainsString('<h1', $tool->html());
        self::assertSame('', $tool->value('Name'));
        self::assertSame([], $tool->messages());
    }

    public function testFillsAFieldAndTheToolRunsAgain(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')->fill('Name', 'Ava');

        self::assertSame('Ava', $tool->value('Name'));
        self::assertSame(['Ready to greet Ava.'], $tool->messages('info'));
    }

    public function testPressesAButton(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')
            ->fill('Name', 'Ava')
            ->fill('Greeting', 'Good morning')
            ->press('Greet');

        self::assertSame(['Good morning, Ava! (s, Card, 2026-12-24)'], $tool->messages('success'));
    }

    public function testFillsEveryKindOfInput(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')
            ->fill('Name', 'Omar')
            ->fill('Size', 'Large')
            ->fill('Extras', ['Flowers', 'Cake'])
            ->fill('Shout', true)
            ->fill('Times', 2)
            ->fill('Day', new \DateTimeImmutable('2027-01-02'))
            ->fill('Note', "Two\nlines")
            ->press('Greet');

        self::assertSame(
            ['HELLO, OMAR! HELLO, OMAR! (l, Flowers + Cake, 2027-01-02)'],
            $tool->messages('success'),
        );
        self::assertSame(['Ready to greet Omar.', "Note:\nTwo\nlines"], $tool->messages('info'));
    }

    public function testReadsWhatEveryKindOfInputShows(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        self::assertSame('Hello', $tool->value('Greeting'));
        self::assertSame('Small', $tool->value('Size'));
        self::assertSame(['Card'], $tool->value('Extras'));
        self::assertFalse($tool->value('Shout'));
        self::assertSame('1', $tool->value('Times'));
        self::assertSame('2026-12-24', $tool->value('Day'));
        self::assertSame('', $tool->value('Note'));

        $tool->fill('Shout', true)->fill('Extras', 'Cake')->fill('Note', "a\nb");

        self::assertTrue($tool->value('Shout'));
        self::assertSame(['Cake'], $tool->value('Extras'));
        self::assertSame("a\nb", $tool->value('Note'));
    }

    public function testFindsAFieldByItsKey(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')->fill('name', 'Ava');

        self::assertSame('Ava', $tool->value('name'));
    }

    public function testInputsStayFromOneRunToTheNext(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')
            ->fill('Name', 'Ava')
            ->press('Greet')
            ->press('Greet');

        self::assertSame('Ava', $tool->value('Name'));
        self::assertCount(1, $tool->messages('success'));
    }

    public function testMessagesOfEveryKind(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')->press('Refund')->press('Yes');

        self::assertSame(['Tick an order first.'], $tool->messages('error'));
        self::assertSame(['Refunds cannot be undone.'], $tool->messages('warning'));
        self::assertSame(['Tick an order first.', 'Refunds cannot be undone.'], $tool->messages());
    }

    public function testAnUnknownKindOfMessage(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"success", "info", "warning" or "error"');

        $tool->messages('notice');
    }

    public function testReadsTheRowsOfATable(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php');

        self::assertSame([
            ['Order' => '1041', 'Customer' => 'Ava', 'Status' => 'paid', 'Total' => '20'],
            ['Order' => '1042', 'Customer' => 'Omar', 'Status' => 'paid', 'Total' => '35'],
        ], $tool->rows());
        self::assertSame([], $tool->rows('other'));
    }

    public function testTurnsThePageOfATable(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')->press('Next');

        self::assertSame([['Order' => '1043', 'Customer' => 'Ava', 'Status' => 'shipped', 'Total' => '12']], $tool->rows('table'));
    }

    public function testTicksRowsAndConfirms(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')
            ->tick(['1041', 'Omar'])
            ->press('Refund');

        // The question comes first. Nothing happened yet.
        self::assertSame([], $tool->messages('success'));
        self::assertStringContainsString('Refund 2 orders?', $tool->html());

        $tool->press('Yes');

        // rerun() reloads the page, and the message comes with it.
        self::assertSame(['Refunded 1041, 1042.'], $tool->messages('success'));
    }

    public function testTicksOneRowByAText(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')->tick('1042')->press('Refund')->press('Yes');

        self::assertSame(['Refunded 1042.'], $tool->messages('success'));
    }

    public function testATextThatSeveralRowsHold(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('2 rows of the table "table" hold "paid"');

        $tool->tick('paid');
    }

    public function testATextThatNoRowHolds(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No row on this page of the table "table" holds "1043"');

        $tool->tick('1043');
    }

    public function testDownloadsAFile(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php');
        self::assertNull($tool->download());

        $tool->press('Export');
        $file = $tool->download();

        self::assertNotNull($file);
        self::assertSame('orders.csv', $file['name']);
        self::assertStringStartsWith('text/csv', $file['type']);
        self::assertStringContainsString("1042,Omar,paid,35", $file['content']);
        // The page stays as it was, as it does in a browser.
        self::assertCount(2, $tool->rows());

        // The next action brings no file, and the one before is gone.
        $tool->tick('1041');
        self::assertNull($tool->download());
    }

    public function testUploadsAFile(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/prices.php')->upload('Price list', self::TOOLS . '/prices.csv');

        self::assertSame(['prices.csv: 3 lines'], $tool->messages('info'));
        self::assertSame(['prices.csv'], $tool->value('Price list'));
        // The file of the test is copied, not moved.
        self::assertFileExists(self::TOOLS . '/prices.csv');

        // The file stays while the user does other things.
        $tool->upload('Pictures', [self::TOOLS . '/dot.gif', self::TOOLS . '/prices.csv']);
        self::assertSame(['prices.csv: 3 lines', 'Picture dot.gif, 6 bytes', 'Picture prices.csv, 22 bytes'], $tool->messages('info'));
    }

    public function testAFileThatTheFieldTurnsDown(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/prices.php')->upload('Price list', self::TOOLS . '/dot.gif');

        self::assertSame([], $tool->messages('info'));
        self::assertSame([], $tool->value('Price list'));
        self::assertStringContainsString('dot.gif', $tool->html());
    }

    public function testSeveralFilesForAFieldThatTakesOne(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/prices.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('takes one file');

        $tool->upload('Price list', [self::TOOLS . '/prices.csv', self::TOOLS . '/prices.csv']);
    }

    public function testAFileThatIsNotThere(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/prices.php');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no file');

        $tool->upload('Price list', self::TOOLS . '/missing.csv');
    }

    public function testTheUserOfTheTool(): void
    {
        self::assertSame(['Signed in as ava@example.com.'], ToolTester::open(self::TOOLS . '/greet.php', 'ava@example.com')->messages('info'));
        self::assertSame([], ToolTester::open(self::TOOLS . '/greet.php')->messages('info'));
    }

    public function testEachTesterHasASessionOfItsOwn(): void
    {
        ToolTester::open(self::TOOLS . '/greet.php')->fill('Name', 'Ava');

        self::assertSame('', ToolTester::open(self::TOOLS . '/greet.php')->value('Name'));
    }

    public function testAToolThatFails(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/broken.php');

        try {
            $tool->press('Break');
            self::fail('A failure of the tool has to end the test.');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('The tool "broken" failed', $failure->getMessage());
            self::assertStringContainsString('RuntimeException', $failure->getMessage());
            self::assertStringContainsString('The database is down.', $failure->getMessage());
            self::assertStringContainsString('broken.php:9', $failure->getMessage());
        }
    }

    public function testAFieldThatIsNotThere(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No field on the page is called "Email". The fields are: "Name", "Greeting"');

        $tool->fill('Email', 'x');
    }

    public function testAButtonThatIsNotThere(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No button on the page is called "Send". The buttons are: "Greet"');

        $tool->press('Send');
    }

    public function testAnOptionThatIsNotThere(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"Greeting" has no option "Hi". It has: "Hello", "Good morning"');

        $tool->fill('Greeting', 'Hi');
    }

    public function testAValueOfTheWrongKind(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"Shout" is a tick box: fill it with true or false');

        $tool->fill('Shout', 'yes');
    }

    public function testAFileFieldIsNotFilled(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/prices.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('upload()');

        $tool->fill('Price list', 'prices.csv');
    }

    public function testAFileThatIsNoTool(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"_helper.php" is not the name of a tool');

        ToolTester::open(self::TOOLS . '/_helper.php');
    }

    public function testAToolThatIsNotThere(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('There is no tool file');

        ToolTester::open(self::TOOLS . '/nothing.php');
    }

    public function testATableThatCannotBeTicked(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The page has no table "table" with tick boxes');

        $tool->tick('Ava');
    }

    public function testAButtonThatIsSwitchedOff(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"Previous" cannot be pressed now');

        $tool->press('Previous');
    }

    public function testTheServerHasTheLastWordOnAValue(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')->fill('Times', 9);

        self::assertSame('5', $tool->value('Times'));
    }

    public function testSearchesATable(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')->fill('table:find', 'Omar');

        self::assertSame([['Order' => '1042', 'Customer' => 'Omar', 'Status' => 'paid', 'Total' => '35']], $tool->rows());
        self::assertSame('Omar', $tool->value('table:find'));
    }

    public function testTicksStayWhenThePageOfTheTableTurns(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')
            ->tick(1041)
            ->press('Next')
            ->tick(1043)
            ->press('Refund')
            ->press('Yes');

        self::assertSame(['Refunded 1041, 1043.'], $tool->messages('success'));
    }

    public function testAQuestionThatIsAnsweredNo(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/orders.php')->tick('1041')->press('Refund')->press('Cancel');

        self::assertSame([], $tool->messages('success'));
        self::assertStringNotContainsString('Refund 1 orders?', $tool->html());
    }

    public function testATextWithALineBreakFirst(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php')->fill('Name', 'Ava')->fill('Note', "\nfirst line empty")->press('Greet');

        self::assertSame("\nfirst line empty", $tool->value('Note'));
        self::assertContains("Note:\n\nfirst line empty", $tool->messages('info'));
    }

    public function testFieldsAndButtonsThatShareALabel(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/twins.php')->fill('from', 'Amman')->fill('to', 'Berlin')->press('go-back');

        self::assertSame(['From Berlin to Amman.'], $tool->messages('info'));

        try {
            $tool->fill('City', 'Cairo');
            self::fail('A label of two fields has to be refused.');
        } catch (\LogicException $refused) {
            self::assertStringContainsString('2 fields on the page are called "City"', $refused->getMessage());
        }

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('2 buttons on the page are called "Go"');

        $tool->press('Go');
    }

    public function testADateOfTheWrongKind(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/greet.php');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"Day" is a date');

        $tool->fill('Day', 20261224);
    }

    public function testPressesAButtonInARowByWhatItIsCalledForItsRow(): void
    {
        $tool = ToolTester::open(self::TOOLS . '/row-buttons.php')->press('Ship, row 8');

        self::assertSame(['Shipped 8 to Ben.'], $tool->messages('info'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('2 buttons on the page are called "Ship", one in each row of a table. Press one by what it is called for its row: "Ship, row 7", "Ship, row 8".');

        $tool->press('Ship');
    }

    public function testAFieldInAFormIsSentWithItsButton(): void
    {
        $GLOBALS['search_runs'] = 0;
        $tool = ToolTester::open(self::TOOLS . '/search.php');
        $tool->fill('Customer', 'Ava');

        // As in the browser: the page shows what was typed, nothing ran, and the tool does not have it yet.
        self::assertSame(1, $GLOBALS['search_runs'], 'only the page view ran');
        self::assertSame('Ava', $tool->value('Customer'));
        self::assertSame(['Searching for "".'], $tool->messages('info'));

        $tool->press('Search');
        self::assertSame(2, $GLOBALS['search_runs']);
        self::assertSame(['Searching for "Ava".'], $tool->messages('info'));
        unset($GLOBALS['search_runs']);
    }
}
