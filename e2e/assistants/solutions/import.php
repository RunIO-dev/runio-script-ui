<?php
// Import guests
// Adds the guests of a CSV file.

use function Runio\ScriptUi\{title, file_input, table, button, success, rerun};

/** @var Hotel $hotel */

title('Import guests');
$file = file_input('Guests as CSV', types: ['csv']);

if ($file === null) {
    return;
}

$rows = $file->rows();
table($rows);

if (button('Import ' . count($rows) . ' guests', style: 'primary')) {
    $hotel->importGuests($rows);
    $file->forget();    // done with it: the field is empty again
    success('Imported ' . count($rows) . ' guests.');
    rerun();
}
