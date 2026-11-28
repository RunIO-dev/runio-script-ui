<?php
// Cancel bookings
// Find the bookings of a guest and cancel the ticked ones.

use function Runio\ScriptUi\{title, text, info, table, button, success, rerun};

/** @var Hotel $hotel */

title('Cancel bookings');
$email = text('Guest email');

if ($email === '') {
    info('Type a guest email.');

    return;
}

$ticked = table(
    $hotel->bookingsOf($email, 'booked'),
    selectable: true,
    columns: ['id' => 'Booking', 'room' => 'Room', 'arrival' => 'Arrival'],
    empty: 'No bookings.',
);

if ($ticked && button(
    'Cancel ticked bookings',
    style: 'danger',
    confirm: 'Cancel ' . count($ticked) . ' bookings?',
    yes: 'Yes, cancel',
    no: 'Keep them',
)) {
    foreach ($ticked as $booking) {
        $hotel->cancel($booking['id']);
    }
    success('Cancelled ' . count($ticked) . ' bookings.');
    rerun();    // the table above now shows what is left
}
