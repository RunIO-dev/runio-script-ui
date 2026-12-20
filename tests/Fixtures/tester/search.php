<?php
// Search
// A form: the query runs when "Search" is pressed.

use function Runio\ScriptUi\{form, info, text};

$customer = '';
form(function () use (&$customer): void {
    $customer = text('Customer');
}, 'Search');

info('Searching for "' . $customer . '".');
