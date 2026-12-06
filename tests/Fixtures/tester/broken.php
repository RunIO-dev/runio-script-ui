<?php
// Broken
// Fails on purpose.

use function Runio\ScriptUi\{button, text};

text('Name');
if (button('Break')) {
    throw new \RuntimeException('The database is down.');
}
