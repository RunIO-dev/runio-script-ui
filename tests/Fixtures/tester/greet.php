<?php
// Greet
// Every kind of input, for the tests of ToolTester.

use function Runio\ScriptUi\{button, checkbox, date_input, info, multiselect, number, radio, select, success, text, textarea, title, user};

title('Greet');

$name = text('Name');
$greeting = select('Greeting', ['Hello', 'Good morning']);
$size = radio('Size', ['s' => 'Small', 'l' => 'Large']);
$extras = multiselect('Extras', ['Flowers', 'Cake', 'Card'], default: ['Card']);
$loud = checkbox('Shout');
$times = number('Times', 1, min: 1, max: 5);
$day = date_input('Day', '2026-12-24');
$note = textarea('Note');

if ($name !== '') {
    info('Ready to greet ' . $name . '.');
}

if (button('Greet', style: 'primary')) {
    $line = $greeting . ', ' . $name . '!';
    success(str_repeat($loud ? strtoupper($line) . ' ' : $line . ' ', (int) $times) . '(' . $size . ', ' . implode(' + ', $extras) . ', ' . $day . ')');
    if ($note !== '') {
        info("Note:\n" . $note);
    }
}

if (user() !== null) {
    info('Signed in as ' . user() . '.');
}
