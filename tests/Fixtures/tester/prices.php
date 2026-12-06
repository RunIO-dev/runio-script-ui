<?php
// Prices
// Reads an uploaded file.

use function Runio\ScriptUi\{file_input, info};

$file = file_input('Price list', types: ['csv']);
if ($file !== null) {
    info($file->name . ': ' . count(file($file->path, FILE_SKIP_EMPTY_LINES | FILE_IGNORE_NEW_LINES)) . ' lines');
}

foreach (file_input('Pictures', multiple: true) as $picture) {
    info('Picture ' . $picture->name . ', ' . $picture->size . ' bytes');
}
