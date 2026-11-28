<?php
// Post a notice
// Writes a notice for the staff of some floors.

use function Runio\ScriptUi\{title, radio, multiselect, textarea, button, field_error, valid, success, heading, table};

/** @var Hotel $hotel */

title('Post a notice');
$urgency = radio('Urgency', ['normal' => 'Normal', 'urgent' => 'Urgent']);
$floors = multiselect('Floors', ['Ground floor', 'First floor', 'Second floor']);
$message = textarea('Message');

if (button('Post notice', style: 'primary')) {
    if ($floors === []) {
        field_error('Floors', 'Tick at least one floor.');
    }
    if ($message === '') {
        field_error('Message', 'Write a message.');
    }

    if (valid()) {
        $hotel->addNotice($urgency, $floors, $message);
        success('Notice posted for ' . count($floors) . ' floors.');
    }
}

// The table stands under the button, so it shows a notice that was just posted.
heading('Notices');
table(
    $hotel->notices(),
    columns: ['posted_at' => 'Posted', 'urgency' => 'Urgency', 'floors' => 'Floors', 'message' => 'Message'],
    empty: 'No notices.',
);
