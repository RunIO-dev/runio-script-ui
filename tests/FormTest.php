<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use Runio\ScriptUi\Http\Response;
use Runio\ScriptUi\Tests\Support\ToolTestCase;

use function Runio\ScriptUi\button;
use function Runio\ScriptUi\checkbox;
use function Runio\ScriptUi\columns;
use function Runio\ScriptUi\date_input;
use function Runio\ScriptUi\download;
use function Runio\ScriptUi\expander;
use function Runio\ScriptUi\field_error;
use function Runio\ScriptUi\file_input;
use function Runio\ScriptUi\form;
use function Runio\ScriptUi\multiselect;
use function Runio\ScriptUi\note;
use function Runio\ScriptUi\number;
use function Runio\ScriptUi\radio;
use function Runio\ScriptUi\refresh;
use function Runio\ScriptUi\rerun;
use function Runio\ScriptUi\select;
use function Runio\ScriptUi\stop;
use function Runio\ScriptUi\success;
use function Runio\ScriptUi\table;
use function Runio\ScriptUi\tabs;
use function Runio\ScriptUi\text;
use function Runio\ScriptUi\textarea;
use function Runio\ScriptUi\valid;

/**
 * form() holds several inputs that are sent together. A change inside it
 * starts no run, and the script goes on with what the form sent when its
 * button was last pressed.
 */
final class FormTest extends ToolTestCase
{
    private const BOX = '//div[contains(@class,"sui-form")]';

    /** @var array<string,mixed> what the inputs of the tool returned in the last run */
    private array $got = [];

    private ?bool $pressed = null;

    /** A tool with one input outside a form, and three inside it. */
    private function tool(): \Closure
    {
        return function (): void {
            $this->got = ['outside' => text('Outside')];
            $this->pressed = form(function (): void {
                $this->got['customer'] = text('Customer');
                $this->got['status'] = select('Status', ['any', 'paid', 'shipped']);
                $this->got['urgent'] = checkbox('Urgent');
            }, 'Show orders');
        };
    }

    /** The value that the page shows in a text field. */
    private function shown(Response $response, string $key): ?string
    {
        return $this->attr($response, '//input[@name="' . $key . '"]', 'value');
    }

    public function testAFormDrawsItsInputsAndOneButton(): void
    {
        $response = $this->get($this->tool());

        self::assertSame(200, $response->status);
        self::assertFalse($this->pressed, 'a page view presses nothing');
        self::assertSame(['outside' => '', 'customer' => '', 'status' => 'any', 'urgent' => false], $this->got);

        self::assertSame(1, $this->hits($response, self::BOX . '[@data-sui-form="show-orders"]//input[@name="customer"]'));
        self::assertSame(0, $this->hits($response, self::BOX . '//input[@name="outside"]'), 'only what the content draws is inside');
        self::assertSame(['Show orders'], $this->texts($response, self::BOX . '//button[@name="_click"][@value="show-orders"]'));
        self::assertSame('b-show-orders', $this->attr($response, self::BOX, 'aria-labelledby'), 'the box is named by its button');
    }

    public function testThePressSendsEveryInputTogether(): void
    {
        $tool = $this->tool();
        $form = $this->form($this->get($tool));

        $this->post($tool, ['customer' => 'Ava', 'status' => 'paid', 'urgent' => '1', '_click' => 'show-orders'] + $form);

        self::assertTrue($this->pressed);
        self::assertSame(['outside' => '', 'customer' => 'Ava', 'status' => 'paid', 'urgent' => true], $this->got);
    }

    public function testAChangeThatWasNotSentDoesNotReachTheScript(): void
    {
        $tool = $this->tool();
        $form = $this->form($this->get($tool));

        // The user typed into the form, then changed the field outside it: that runs the tool.
        $response = $this->post($tool, ['customer' => 'Ava', 'status' => 'paid', 'urgent' => '1', 'outside' => 'x'] + $form);

        self::assertFalse($this->pressed);
        self::assertSame(['outside' => 'x', 'customer' => '', 'status' => 'any', 'urgent' => false], $this->got, 'the script still has what the form sent last: here nothing yet');

        // What the user typed is not lost: the page shows it, and the next press sends it.
        self::assertSame('Ava', $this->shown($response, 'customer'));
        self::assertSame('paid', $this->attr($response, '//select[@name="status"]/option[@selected]', 'value'));
        self::assertSame(1, $this->hits($response, '//input[@name="urgent"][@checked]'));

        $this->post($tool, ['_click' => 'show-orders'] + $this->form($response));
        self::assertTrue($this->pressed);
        self::assertSame(['outside' => 'x', 'customer' => 'Ava', 'status' => 'paid', 'urgent' => true], $this->got);
    }

    public function testWhatWasSentStaysUntilTheNextPress(): void
    {
        $tool = $this->tool();
        $form = $this->form($this->get($tool));
        $sent = $this->post($tool, ['customer' => 'Ava', 'status' => 'paid', 'urgent' => '1', '_click' => 'show-orders'] + $form);

        // A box that is unticked and not sent: the tick that was sent counts.
        $draft = $this->form($sent);
        unset($draft['urgent']);
        $response = $this->post($tool, ['customer' => 'Ben', 'status' => 'shipped', 'outside' => 'y'] + $draft);

        self::assertFalse($this->pressed);
        self::assertSame(['outside' => 'y', 'customer' => 'Ava', 'status' => 'paid', 'urgent' => true], $this->got);
        self::assertSame('Ben', $this->shown($response, 'customer'), 'the page shows what the user changed');
        self::assertSame(0, $this->hits($response, '//input[@name="urgent"][@checked]'));

        // A page view starts from what was sent. What was only typed is gone with a reload.
        $again = $this->get($tool);
        self::assertSame(['outside' => 'y', 'customer' => 'Ava', 'status' => 'paid', 'urgent' => true], $this->got);
        self::assertSame('Ava', $this->shown($again, 'customer'));
    }

    public function testEveryKindOfInputWaitsForThePress(): void
    {
        $tool = function (): void {
            text('Outside');
            $this->pressed = form(function (): void {
                $this->got = [
                    'note' => textarea('Note'),
                    'amount' => number('Amount', default: 5, min: 0),
                    'from' => date_input('From'),
                    'size' => radio('Size', ['S', 'M', 'L']),
                    'tags' => multiselect('Tags', ['red', 'green', 'blue'], default: ['red']),
                ];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));
        $unsent = ['note' => "one\r\ntwo", 'amount' => '-3', 'from' => '2026-12-24', 'size' => 'L', 'tags' => ['blue'], 'outside' => 'x'];

        $response = $this->post($tool, $unsent + $form);

        self::assertSame(['note' => '', 'amount' => 5, 'from' => null, 'size' => 'S', 'tags' => ['red']], $this->got);
        self::assertSame("one\ntwo", trim($this->texts($response, '//textarea[@name="note"]')[0] ?? ''));
        // What is shown has passed the checks of its input: the number is kept at its least.
        self::assertSame('0', $this->shown($response, 'amount'));
        self::assertSame('2026-12-24', $this->shown($response, 'from'));
        self::assertSame(1, $this->hits($response, '//input[@name="size"][@value="L"][@checked]'));
        self::assertSame('blue', $this->attr($response, '//input[@name="tags[]"][@checked]', 'value'));
        self::assertSame(1, $this->hits($response, '//input[@name="tags[]"][@checked]'));

        $this->post($tool, ['_click' => 'apply'] + $this->form($response));
        self::assertTrue($this->pressed);
        self::assertSame(['note' => "one\ntwo", 'amount' => 0, 'from' => '2026-12-24', 'size' => 'L', 'tags' => ['blue']], $this->got);
    }

    public function testNothingTickedIsSentAsNothingTicked(): void
    {
        $tool = function (): void {
            form(function (): void {
                $this->got = ['tags' => multiselect('Tags', ['red', 'green'], default: ['red']), 'urgent' => checkbox('Urgent', default: true)];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));
        unset($form['tags'], $form['urgent']);

        $this->post($tool, ['_click' => 'apply'] + $form);
        self::assertSame(['tags' => [], 'urgent' => false], $this->got);

        // And it stays so on the next page view.
        $this->get($tool);
        self::assertSame(['tags' => [], 'urgent' => false], $this->got);
    }

    public function testAChangeInsideAFormDoesNotSendATableBackToItsFirstPage(): void
    {
        $rows = array_map(static fn (int $id): array => ['id' => $id], range(1, 30));
        $tool = function () use ($rows): void {
            form(function (): void {
                $this->got = ['customer' => text('Customer')];
            }, 'Apply');
            // What the form sent decides which rows there are.
            table($this->got['customer'] === '' ? $rows : array_reverse($rows), pageSize: 10);
        };
        $first = $this->get($tool);
        $second = $this->post($tool, ['_click' => 'table:page:2'] + $this->form($first));
        self::assertSame(['11'], array_slice($this->texts($second, '//table//tbody//td'), 0, 1));

        // Typed into the form, and the page of the table turned: still the next page, not the first.
        $third = $this->post($tool, ['customer' => 'Ava', '_click' => 'table:page:3'] + $this->form($second));
        self::assertSame(['21'], array_slice($this->texts($third, '//table//tbody//td'), 0, 1));

        // A press that changes what the form holds is a change: the table starts again.
        $pressed = $this->post($tool, ['_click' => 'apply'] + $this->form($third));
        self::assertSame(['customer' => 'Ava'], $this->got);
        self::assertSame(['30'], array_slice($this->texts($pressed, '//table//tbody//td'), 0, 1));
    }

    public function testAPressIsLoggedLikeAButton(): void
    {
        $tool = $this->tool();
        $form = $this->form($this->get($tool));
        $this->post($tool, ['customer' => 'Ava', 'outside' => 'x'] + $form);
        self::assertSame([], $this->logged, 'a change is no action');

        $this->post($tool, ['customer' => 'Ava', '_click' => 'show-orders'] + $form);

        self::assertCount(1, $this->logged);
        self::assertSame('Show orders', $this->logged[0]['action']);
        self::assertSame('show-orders', $this->logged[0]['key']);
        self::assertSame(['outside' => '', 'customer' => 'Ava', 'status' => 'any', 'urgent' => false], $this->logged[0]['inputs']);
    }

    public function testARunThatThePageStartsByItselfPressesNothing(): void
    {
        $tool = $this->tool();
        $form = $this->form($this->get($tool));

        $response = $this->post($tool, ['customer' => 'Ava', '_click' => 'show-orders'] + $form, ['X-Script-Ui' => 'refresh']);

        self::assertFalse($this->pressed);
        self::assertSame('', $this->got['customer']);
        self::assertSame('Ava', $this->shown($response, 'customer'), 'what the user typed stays in sight');
    }

    public function testALinkFillsInAFieldOfAForm(): void
    {
        $this->get($this->tool(), [], ['customer' => 'Ava']);

        self::assertFalse($this->pressed);
        self::assertSame('Ava', $this->got['customer']);
    }

    public function testWhatIsWrongAfterThePressIsMarked(): void
    {
        $tool = function (): void {
            if (form(function (): void {
                $this->got = ['email' => text('Email')];
            }, 'Save') && !str_contains($this->got['email'], '@')) {
                field_error('Email', 'Enter an email address.');
            }
            $this->got['valid'] = valid();
        };
        $form = $this->form($this->get($tool));

        $response = $this->post($tool, ['email' => 'ava', '_click' => 'save'] + $form);

        self::assertFalse($this->got['valid']);
        self::assertSame(['Enter an email address.'], array_map(static fn (string $text): string => trim(substr($text, strpos($text, ' ') ?: 0)), $this->texts($response, '//p[@id="e-email"]')));
        self::assertNotNull($this->attr($response, '//input[@name="email"]', 'data-sui-focus'));
    }

    public function testTwoFormsWithTheSameButtonNeedKeys(): void
    {
        $response = $this->get(static function (): void {
            form(static fn () => text('A'), 'Save');
            form(static fn () => text('B'), 'Save');
        });

        self::assertSame(500, $response->status);
        self::assertStringContainsString('called "Save"', html_entity_decode($response->body, ENT_QUOTES));

        $this->got = [];
        $tool = function (): void {
            $this->got['a'] = form(static fn () => text('A'), 'Save', key: 'first');
            $this->got['b'] = form(static fn () => text('B'), 'Save', key: 'second');
        };
        $form = $this->form($this->get($tool));
        $this->post($tool, ['_click' => 'second'] + $form);
        self::assertSame(['a' => false, 'b' => true], $this->got);
    }

    public function testAFormInAPartAndPartsInAForm(): void
    {
        $tool = function (): void {
            expander('Filters', function (): void {
                $this->pressed = form(function (): void {
                    columns(
                        function (): void {
                            $this->got['from'] = text('From');
                        },
                        function (): void {
                            $this->got['to'] = text('To');
                        },
                    );
                    tabs(['More' => function (): void {
                        $this->got['more'] = text('More');
                    }]);
                }, 'Apply');
            });
        };
        $form = $this->form($this->get($tool));

        $this->post($tool, ['from' => '1', 'to' => '2', 'more' => '3'] + $form);
        self::assertSame(['from' => '', 'to' => '', 'more' => ''], $this->got);

        $this->post($tool, ['from' => '1', 'to' => '2', 'more' => '3', '_click' => 'apply'] + $form);
        self::assertTrue($this->pressed);
        self::assertSame(['from' => '1', 'to' => '2', 'more' => '3'], $this->got);
    }

    public function testStopEndsTheContentAndTheButtonIsStillThere(): void
    {
        $response = $this->get(static function (): void {
            form(static function (): void {
                text('First');
                stop();
            }, 'Apply');
            note('after');
        });

        self::assertSame(200, $response->status);
        self::assertSame(1, $this->hits($response, self::BOX . '//button[@value="apply"]'));
        self::assertSame(['after'], $this->texts($response, '//p[contains(@class,"sui-note")]'));
    }

    public function testRerunAfterAPressKeepsWhatWasSent(): void
    {
        $tool = function (): void {
            if (form(function (): void {
                $this->got = ['customer' => text('Customer')];
            }, 'Save')) {
                success('Saved.');
                rerun();
            }
        };
        $form = $this->form($this->get($tool));

        $this->post($tool, ['customer' => 'Ava', '_click' => 'save'] + $form);
        $this->get($tool);

        self::assertSame(['customer' => 'Ava'], $this->got);
    }

    public function testRerunFromElsewhereKeepsNoUnsentChange(): void
    {
        $tool = function (): void {
            if (button('Elsewhere')) {
                rerun();
            }
            form(function (): void {
                $this->got = ['customer' => text('Customer'), 'urgent' => checkbox('Urgent')];
            }, 'Save');
        };
        $form = $this->form($this->get($tool));
        $this->post($tool, ['customer' => 'Ava', 'urgent' => '1', '_click' => 'save'] + $form);

        // Changed in the form, not sent, and another button calls rerun() above the form.
        $draft = $this->form($this->get($tool));
        unset($draft['urgent']);
        $this->post($tool, ['customer' => 'Ben', '_click' => 'elsewhere'] + $draft);
        $this->get($tool);

        self::assertSame(['customer' => 'Ava', 'urgent' => true], $this->got);
    }

    /**
     * @return iterable<string,array{\Closure():mixed, string}>
     */
    public static function notInAForm(): iterable
    {
        yield 'a button' => [static fn () => button('Go'), 'button()'];
        yield 'a download' => [static fn () => download('Get', 'text', 'a.txt'), 'download()'];
        yield 'a table' => [static fn () => table([['id' => 1]]), 'table()'];
        yield 'a file field' => [static fn () => file_input('File'), 'file_input()'];
        yield 'a refresh' => [static fn () => refresh(5), 'refresh()'];
        yield 'a form' => [static fn () => form(static fn () => text('Inner'), 'Inner'), 'form()'];
    }

    /**
     * @param \Closure():mixed $inside
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('notInAForm')]
    public function testWhatAFormCannotHold(\Closure $inside, string $function): void
    {
        $response = $this->get(static function () use ($inside): void {
            form($inside, 'Apply');
        });

        self::assertSame(500, $response->status);
        self::assertStringContainsString($function . ' cannot stand inside form()', html_entity_decode($response->body, ENT_QUOTES));
    }

    public function testTheContentIsAFunctionAndTheButtonHasALabel(): void
    {
        $byName = $this->get(static function (): void {
            form('phpinfo', 'Apply');
        });
        self::assertSame(500, $byName->status);
        self::assertStringContainsString('A name in quotes is not run', html_entity_decode($byName->body, ENT_QUOTES));

        $noLabel = $this->get(static function (): void {
            form(static fn () => text('A'), ' ');
        });
        self::assertSame(500, $noLabel->status);
        self::assertStringContainsString('form() needs the label of its button', html_entity_decode($noLabel->body, ENT_QUOTES));
    }

    public function testAButtonAfterTheFormWorksAsBefore(): void
    {
        $tool = function (): void {
            form(function (): void {
                $this->got = ['customer' => text('Customer')];
            }, 'Apply');
            $this->pressed = button('Export');
        };
        $form = $this->form($this->get($tool));

        $this->post($tool, ['customer' => 'Ava', '_click' => 'export'] + $form);

        self::assertTrue($this->pressed);
        self::assertSame(['customer' => ''], $this->got, 'another button sends nothing of the form');
    }

    public function testAClearedNumberIsSentAsEmpty(): void
    {
        $tool = function (): void {
            form(function (): void {
                $this->got = ['amount' => number('Amount', default: 5)];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));

        $this->post($tool, ['amount' => '', '_click' => 'apply'] + $form);
        self::assertSame(['amount' => null], $this->got);
    }

    public function testOneFormIsSentAndTheOtherKeepsWhatItSentLast(): void
    {
        $tool = function (): void {
            $this->got['a'] = null;
            form(function (): void {
                $this->got['a'] = text('A');
            }, 'Send A');
            form(function (): void {
                $this->got['b'] = text('B');
            }, 'Send B');
        };
        $form = $this->form($this->get($tool));

        $response = $this->post($tool, ['a' => 'typed', 'b' => 'sent', '_click' => 'send-b'] + $form);

        self::assertSame(['a' => '', 'b' => 'sent'], $this->got);
        self::assertSame('typed', $this->shown($response, 'a'));
    }

    public function testAFieldThatLeftTheFormTakesWhatTheBrowserSent(): void
    {
        $inside = true;
        $tool = function () use (&$inside): void {
            if ($inside) {
                form(function (): void {
                    $this->got = ['customer' => text('Customer')];
                }, 'Apply');
            } else {
                $this->got = ['customer' => text('Customer')];
            }
        };
        $form = $this->form($this->get($tool));

        // The page the browser shows still has the form. The tool draws the field without it now.
        $inside = false;
        $this->post($tool, ['customer' => 'Ava'] + $form);

        self::assertSame(['customer' => 'Ava'], $this->got);
    }

    public function testAFieldThatMovedIntoTheFormThatWasSentTakesWhatWasSent(): void
    {
        $first = true;
        $tool = function () use (&$first): void {
            form(function () use ($first): void {
                if ($first) {
                    $this->got = ['customer' => text('Customer')];
                }
            }, 'Old');
            form(function () use ($first): void {
                if (!$first) {
                    $this->got = ['customer' => text('Customer')];
                }
            }, 'New');
        };
        $form = $this->form($this->get($tool));

        $first = false;
        $this->post($tool, ['customer' => 'Ava', '_click' => 'new'] + $form);

        self::assertSame(['customer' => 'Ava'], $this->got);
    }

    public function testAPressWhoseContentCallsRerunIsLogged(): void
    {
        $again = false;
        $tool = static function () use (&$again): void {
            form(static function () use (&$again): void {
                text('Customer');
                if ($again) {
                    rerun();
                }
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));

        $again = true;
        $response = $this->post($tool, ['_click' => 'apply'] + $form);

        self::assertSame(303, $response->status);
        self::assertCount(1, $this->logged);
        self::assertSame('Apply', $this->logged[0]['action']);
    }

    /**
     * @return iterable<string,array{string}>
     */
    public static function madeUpSent(): iterable
    {
        yield 'no JSON' => ['{"v":'];
        yield 'a name of the library' => ['{"v":{"_click":"elsewhere","_sel":"1"},"s":[]}'];
        yield 'a value that is no text' => ['{"v":{"customer":{"a":"b"}},"s":[]}'];
        yield 'too deep' => ['{"v":{"customer":[["x"]]},"s":[]}'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('madeUpSent')]
    public function testWhatAFormCarriesCannotPressAButtonOrBreakAnInput(string $json): void
    {
        $tool = function (): void {
            $this->pressed = button('Elsewhere');
            form(function (): void {
                $this->got = ['customer' => text('Customer')];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));

        $response = $this->post($tool, ['customer' => 'Ava', '_sent' => ['apply' => $json]] + $form);

        self::assertSame(200, $response->status);
        self::assertFalse($this->pressed);
        // A hidden field that says nothing useful puts nothing back: the field is what the browser sent.
        self::assertSame(['customer' => 'Ava'], $this->got);
    }

    public function testAFormCarriesEveryValueWhole(): void
    {
        $long = str_repeat('x', 20000);
        $tool = function (): void {
            text('Outside');
            form(function (): void {
                $this->got = ['note' => textarea('Note')];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));
        $sent = $this->post($tool, ['note' => $long, '_click' => 'apply'] + $form);

        // Longer than the session keeps: the form carries it all the same.
        $this->post($tool, ['note' => 'draft', 'outside' => 'x'] + $this->form($sent));
        self::assertSame(['note' => $long], $this->got);
    }

    public function testAFormThatCouldNotBePutBackIsAnError(): void
    {
        $response = $this->get(static function (): void {
            form(static function (): void {
                foreach (range(1, 501) as $n) {
                    text('Field ' . $n);
                }
            }, 'Apply');
        });

        self::assertSame(500, $response->status);
        self::assertStringContainsString('holds more than it can carry to the next run', html_entity_decode($response->body, ENT_QUOTES));
    }

    public function testAFieldWhoseKeyIsANumberIsPutBack(): void
    {
        $tool = function (): void {
            text('Outside');
            form(function (): void {
                $this->got = ['zero' => text('Zero', key: '0')];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));
        $sent = $this->post($tool, ['0' => 'sent', '_click' => 'apply'] + $form);

        $this->post($tool, ['0' => 'draft', 'outside' => 'x'] + $this->form($sent));
        self::assertSame(['zero' => 'sent'], $this->got);
    }

    public function testAPageHoldsUpTo50Forms(): void
    {
        $forms = static function (int $count): \Closure {
            return static function () use ($count): void {
                foreach (range(1, $count) as $n) {
                    form(static fn () => text('Field ' . $n), 'Send ' . $n);
                }
            };
        };

        self::assertSame(200, $this->get($forms(50))->status);

        $response = $this->get($forms(51));
        self::assertSame(500, $response->status);
        self::assertStringContainsString('A page holds up to 50 forms.', html_entity_decode($response->body, ENT_QUOTES));
    }

    public function testAMultiselectInAFormTakesUpTo500Options(): void
    {
        $options = static fn (int $count): array => array_map(static fn (int $n): string => 'Store ' . $n, range(1, $count));

        $fits = $this->get(static function () use ($options): void {
            form(static fn () => multiselect('Stores', $options(500)), 'Apply');
        });
        self::assertSame(200, $fits->status);

        // Refused on the first page view, whatever a user would tick.
        $response = $this->get(static function () use ($options): void {
            form(static fn () => multiselect('Stores', $options(501)), 'Apply');
        });
        self::assertSame(500, $response->status);
        self::assertStringContainsString('"Stores" has 501 options, and inside form() it takes up to 500', html_entity_decode($response->body, ENT_QUOTES));
    }

    public function testAFormLargerThan16MiBIsAnError(): void
    {
        // The value passes through the checks of its input and is written into the page: a few copies of 16 MiB.
        self::roomFor16MiB();
        $tool = static function (): void {
            form(static fn () => textarea('Note'), 'Apply');
        };
        $form = $this->form($this->get($tool));

        $response = $this->post($tool, ['note' => str_repeat('x', 16 * 1048576 + 1), '_click' => 'apply'] + $form);

        self::assertSame(500, $response->status);
        self::assertStringContainsString('up to 500 fields and 16 MiB', html_entity_decode($response->body, ENT_QUOTES));
    }

    /**
     * @return iterable<string,array{\Closure(array<string,mixed>):array<string,mixed>}>
     */
    public static function beyondTheLimits(): iterable
    {
        yield 'more than 500 fields' => [static function (array $form): array {
            $values = array_fill_keys(array_map(static fn (int $n): string => 'f' . $n, range(1, 501)), '');

            return ['_sent' => ['apply' => json_encode(['v' => ['customer' => ''] + $values, 's' => []])]] + $form;
        }];
        yield 'more than 500 items in one value' => [static function (array $form): array {
            return ['_sent' => ['apply' => json_encode(['v' => ['customer' => array_fill(0, 501, 'x')], 's' => []])]] + $form;
        }];
        yield 'more than 16 MiB' => [static function (array $form): array {
            return ['_sent' => ['apply' => json_encode(['v' => ['customer' => '', 'pad' => str_repeat('x', 16 * 1048576)], 's' => []])]] + $form;
        }];
        yield 'a 51st form' => [static function (array $form): array {
            $sent = [];
            foreach (range(1, 50) as $n) {
                $sent['other-' . $n] = '{"v":{},"s":[]}';
            }

            return ['_sent' => $sent + ['apply' => json_encode(['v' => ['customer' => ''], 's' => []])]] + $form;
        }];
    }

    /**
     * @param \Closure(array<string,mixed>):array<string,mixed> $made
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('beyondTheLimits')]
    public function testTheServerPutsNothingBackBeyondTheLimits(\Closure $made): void
    {
        self::roomFor16MiB();
        $tool = function (): void {
            form(function (): void {
                $this->got = ['customer' => text('Customer')];
            }, 'Apply');
        };
        $form = $this->form($this->get($tool));
        unset($form['_sent']);

        $this->post($tool, $made(['customer' => 'Ava'] + $form));

        // Only a made-up form goes beyond them: form() draws none. What the browser sent counts.
        self::assertSame(['customer' => 'Ava'], $this->got);
    }

    public function testAFieldThatMovedIntoAnotherFormKeepsWhatItsOldFormSent(): void
    {
        $first = true;
        $tool = function () use (&$first): void {
            form(function () use ($first): void {
                if ($first) {
                    $this->got = ['customer' => text('Customer')];
                }
            }, 'Old');
            form(function () use ($first): void {
                if (!$first) {
                    $this->got = ['customer' => text('Customer')];
                }
            }, 'New');
            button('Elsewhere');
        };
        $form = $this->form($this->get($tool));
        $sent = $this->post($tool, ['customer' => 'sent', '_click' => 'old'] + $form);

        $first = false;
        $this->post($tool, ['customer' => 'typed', '_click' => 'elsewhere'] + $this->form($sent));

        self::assertSame(['customer' => 'sent'], $this->got);
    }

    /** A test that sends 16 MiB needs more than the 128 MiB that PHP takes by default, after the rest of the suite. */
    private static function roomFor16MiB(): void
    {
        $limit = ini_get('memory_limit');
        $bytes = $limit === false ? -1 : (int) ini_parse_quantity($limit);
        if ($bytes !== -1 && $bytes < 512 * 1048576) {
            ini_set('memory_limit', '512M');
        }
    }
}
