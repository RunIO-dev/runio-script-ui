<?php
// Order report
// Filters that are sent together, with one button.

require_once __DIR__ . '/_shop.php';

use function Runio\ScriptUi\{title, note, form, columns, date_input, multiselect, number, metric, table};

$shop = Shop::open();

title('Order report');
note('Change the filters as you like. The report is made once, when "Show report" is pressed.');

$from = $to = null;
$statuses = [];
$least = null;

// In a form a changed filter runs nothing. On a large shop each run would be a slow query.
form(function () use (&$from, &$to, &$statuses, &$least): void {
    columns(
        function () use (&$from): void {
            $from = date_input('Placed from', default: date('Y-m-d', strtotime('-29 days')));
        },
        function () use (&$to): void {
            $to = date_input('Placed until');
        },
        function () use (&$least): void {
            $least = number('Total at least', default: 0, min: 0, step: 10);
        },
    );
    $statuses = multiselect('Status', ['paid', 'shipped', 'refunded'], default: ['paid', 'shipped'], horizontal: true, help: 'Tick none to see every status.');
}, 'Show report');

$orders = array_values(array_filter($shop->orders(), static fn (array $order): bool
    => ($from === null || $order['created_at'] >= $from)
    && ($to === null || $order['created_at'] <= $to)
    && ($statuses === [] || in_array($order['status'], $statuses, true))
    && $order['total'] >= ($least ?? 0)));

$revenue = array_sum(array_column($orders, 'total'));
columns(
    fn () => metric('Orders', count($orders)),
    fn () => metric('Revenue', '$' . number_format($revenue, 2)),
    fn () => metric('Average order', '$' . number_format($orders === [] ? 0 : $revenue / count($orders), 2)),
);

table($orders, columns: ['id' => 'Order', 'created_at' => 'Placed on', 'customer' => 'Customer', 'status' => 'Status', 'total' => 'Total'], pageSize: 10, empty: 'No order matches these filters.');
