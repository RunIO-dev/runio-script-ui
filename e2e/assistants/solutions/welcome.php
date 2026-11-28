<?php
// Welcome card
// Greets a guest by name.

use function Runio\ScriptUi\{title, text, button, success, warning};

title('Welcome card');
$name = text('Guest name');

// The button is asked first, so it is drawn while the name is still empty.
if (button('Make card')) {
    if ($name === '') {
        warning('Type a name first.');
    } else {
        success('Welcome, ' . $name . '!');
    }
}
