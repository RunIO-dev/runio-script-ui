<?php
// Row buttons
// A button in every row of a table.

use function Runio\ScriptUi\{info, table};

table(
    [['id' => 7, 'customer' => 'Ava'], ['id' => 8, 'customer' => 'Ben']],
    rowButtons: ['Ship' => fn (array $order) => info('Shipped ' . $order['id'] . ' to ' . $order['customer'] . '.')],
);
