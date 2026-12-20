<?php
// Search
// A form: the query runs when "Search" is pressed.

use function Runio\ScriptUi\{form, info, text};

$customer = '';
form(function () use (&$customer): void {
    $customer = text('Customer');
}, 'Search');

info('Searching for "' . $customer . '".');

// For the test only: how often the tool ran in this test process.
$GLOBALS['search_runs'] = ($GLOBALS['search_runs'] ?? 0) + 1;
