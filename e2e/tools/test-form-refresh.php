<?php
// Test: form that refreshes
// A form on a page that runs again by itself, for the browser tests.

use function Runio\ScriptUi\{title, refresh, form, text, note};

title('Test: form that refreshes');
refresh(2, stopAfter: null);

$customer = '';
form(function () use (&$customer): void {
    $customer = text('Customer');
}, 'Search');

note('Got: ' . ($customer === '' ? '-' : $customer));
