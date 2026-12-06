<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use PHPUnit\Framework\TestCase;
use Runio\ScriptUi\Testing\ToolTester;

/**
 * The example of the README, on a copy of the demo: the tools write their data
 * next to them, and the demo that may be running keeps its own.
 *
 * One copy for the whole class: the helper of the demo declares a class, and
 * PHP takes the same class only once, from one file.
 */
final class ToolTesterOnTheDemoTest extends TestCase
{
    private static string $copy = '';

    public static function setUpBeforeClass(): void
    {
        self::$copy = sys_get_temp_dir() . '/script-ui-demo-' . bin2hex(random_bytes(6));
        mkdir(self::$copy . '/tools', 0700, true);
        mkdir(self::$copy . '/var', 0700);
        foreach (['_shop.php', 'refund.php', 'coupon.php'] as $file) {
            copy(dirname(__DIR__) . '/examples/tools/' . $file, self::$copy . '/tools/' . $file);
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (['tools', 'var'] as $folder) {
            foreach (glob(self::$copy . '/' . $folder . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir(self::$copy . '/' . $folder);
        }
        rmdir(self::$copy);
    }

    public function testRefundsTheTickedOrder(): void
    {
        $tool = ToolTester::open(self::$copy . '/tools/refund.php', 'ava@example.com')
            ->fill('Customer email', 'ava@example.com');

        $orders = $tool->rows();
        self::assertNotSame([], $orders);
        $first = $orders[0]['Order'];

        $tool->tick($first)->press('Refund selected');
        self::assertStringContainsString('Refund 1 order?', $tool->html());

        $tool->press('Yes');

        self::assertSame(['Refunded 1 order.'], $tool->messages('success'));
        self::assertNotContains($first, array_column($tool->rows(), 'Order'));
        self::assertSame('ava@example.com', $tool->value('Customer email'));
    }

    public function testTheCouponFormSaysWhatIsWrong(): void
    {
        $tool = ToolTester::open(self::$copy . '/tools/coupon.php')
            ->fill('Customer email', 'nobody@example.com');

        self::assertSame('nobody@example.com', $tool->value('Customer email'));
        self::assertSame('10', $tool->value('Discount in percent'));
        self::assertStringContainsString('No customer has this email.', $tool->html());
    }
}
