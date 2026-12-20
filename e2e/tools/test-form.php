<?php
// Test: form
// Inputs sent together with one button, for the browser tests.

use function Runio\ScriptUi\{title, select, text, textarea, number, checkbox, multiselect, form, button, note, success};

title('Test: form');

$region = select('Region', ['North', 'South']);

$customer = $notes = '';
$status = 'any';
$amount = null;
$urgent = false;
$tags = [];
$sent = form(function () use (&$customer, &$status, &$amount, &$urgent, &$tags, &$notes): void {
    $customer = text('Customer');
    $status = select('Status', ['any', 'paid', 'shipped']);
    $amount = number('Amount', min: 0);
    $urgent = checkbox('Urgent');
    $tags = multiselect('Tags', ['red', 'green', 'blue'], horizontal: true);
    $notes = textarea('Notes', rows: 2);
}, 'Show orders');

if ($sent) {
    success('Sent.');
}
if (button('Elsewhere')) {
    success('Pressed elsewhere.');
}

note('Got: ' . $region . ' | ' . ($customer === '' ? '-' : $customer) . ' | ' . $status . ' | ' . ($amount ?? '-')
    . ' | ' . ($urgent ? 'urgent' : 'not urgent') . ' | ' . ($tags === [] ? '-' : implode(',', $tags)) . ' | ' . ($notes === '' ? '-' : str_replace("\n", '/', $notes)));
