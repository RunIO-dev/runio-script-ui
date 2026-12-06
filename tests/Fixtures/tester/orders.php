<?php
// Orders
// A table to tick, a button that asks first, and a download.

use function Runio\ScriptUi\{button, download, error, rerun, success, table, warning};

$orders = [
    ['id' => 1041, 'customer' => 'Ava', 'status' => 'paid', 'total' => 20],
    ['id' => 1042, 'customer' => 'Omar', 'status' => 'paid', 'total' => 35],
    ['id' => 1043, 'customer' => 'Ava', 'status' => 'shipped', 'total' => 12],
];

$picked = table($orders, selectable: true, columns: ['id' => 'Order', 'customer' => 'Customer', 'status' => 'Status', 'total' => 'Total'], pageSize: 2, search: true);

download('Export', $orders, 'orders.csv');

if (button('Refund', style: 'danger', confirm: 'Refund ' . count($picked) . ' orders?')) {
    if ($picked === []) {
        error('Tick an order first.');
    } else {
        success('Refunded ' . implode(', ', array_column($picked, 'id')) . '.');
        rerun();
    }
}

warning('Refunds cannot be undone.');
