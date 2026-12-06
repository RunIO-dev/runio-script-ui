<?php
// Twins
// Two fields and two buttons with one label, told apart by their keys.

use function Runio\ScriptUi\{button, info, text};

$from = text('City', key: 'from');
$to = text('City', key: 'to');

if (button('Go', key: 'go-there')) {
    info('From ' . $from . ' to ' . $to . '.');
}
if (button('Go', key: 'go-back')) {
    info('From ' . $to . ' to ' . $from . '.');
}
